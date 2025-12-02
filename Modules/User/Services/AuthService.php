<?php

namespace Modules\User\Services;

use Illuminate\Support\Str;
use Modules\Notification\Http\Entities\NotificationToken;
use Modules\Notification\Services\SendNotificationService;
use Modules\Notification\Services\NotificationTokenService;
use Modules\User\Http\Entities\OtpEmail;
use Modules\User\Http\Entities\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Response;
use Exception;
use Symfony\Component\HttpFoundation\Response as StatusCode;

class AuthService
{
    private User $model;
    private NotificationTokenService $notificationTokenService;

    function __construct(User $model, NotificationTokenService $notificationTokenService)
    {
        $this->model = $model;
        $this->notificationTokenService = $notificationTokenService;
    }

    /**
     * Send OTP
     */
    public function sendOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email'
        ]);

        $email = $validated['email'];

        // Rate limit (3 OTP)
        if (RateLimiter::tooManyAttempts('send-otp:' . $email, 3)) {
            return responseHelper(
                'Too many OTP requests. Please try again later.',
                403
            );
        }

        $otp = random_int(1000, 9999);
        $deactive_date = now()->addMinutes(10);

        try {
            OtpEmail::updateOrCreate(
                ['email' => $email],
                [
                    'otp_code' => $otp,
                    'deactive_date' => $deactive_date
                ]
            );


            Mail::html(otpMailTemplate($otp), static function ($message) use ($email) {
                $message->to($email)
                    ->subject('OTP Verification');
            });

            RateLimiter::hit('send-otp:' . $email);

            return responseHelper(
                'OTP sent successfully.',
                StatusCode::HTTP_CREATED,
                [
                    'deactive_date' => $deactive_date,
                ]
            );

        } catch (Exception $exception) {
            return responseHelper(
                $exception->getMessage(),
                StatusCode::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    public function checkOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:4'
        ]);

        $email = $validated['email'];
        $otp = $validated['otp'];

        try {
            $otpRecord = OtpEmail::where('email', $email)
                ->where('otp_code', $otp)
                ->first();

            if (!$otpRecord) {
                return responseHelper('OTP not found or invalid.', StatusCode::HTTP_NOT_FOUND);
            }

            if (now()->greaterThan($otpRecord->deactive_date)) {
                return responseHelper('OTP has expired.', 403);
            }

            return responseHelper('OTP verified successfully.', StatusCode::HTTP_OK);

        } catch (Exception $exception) {
            return responseHelper($exception->getMessage(), 403);
        }
    }

    /**
     * Register
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'surname' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'otpCode' => 'required|digits:4',
            'phone' => 'nullable|string|max:20',
            //            'device_token' => 'required|string',
            //            'device_type' => 'nullable|string'
        ]);

        $email = $validated['email'];
        $otpCode = $validated['otpCode'];

        $otpCheck = OtpEmail::where([
            'email' => $email,
            'otp_code' => $otpCode
        ])
            ->where('deactive_date', '>', now())
            ->first();

        if (!$otpCheck) {
            return responseHelper('Invalid or expired OTP code.', 403);
        }

        $user = $this->model->create([
            'name' => Str::lower($validated['name'] ?? 'User'),
            'surname' => !empty($validated['surname'])
                ? Str::lower($validated['surname'])
                : null,
            'phone' => $validated['phone'] ?? null,
            'email' => $email,
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
        ]);


        $user->assignRole('user');

        $otpCheck->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        // $notificationTokenResponse = $this->notificationTokenService->updateOrCreate($validated, $user);

        return responseHelper(
            'User registered successfully.',
            200,
            [
                'token' => $token,
                'user' => $user->only(['id', 'name', 'email']),
            ]
        );
    }

    /**
     * Login
     */
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6',
            //  'device_token' => 'required|string',
            // 'device_type' => 'nullable|string'
        ]);

        $user = $this->model->where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return responseHelper('Email or password is incorrect.', 403);
        }

        if (empty($user->email_verified_at)) {
            return responseHelper('Email address not verified.', StatusCode::HTTP_FORBIDDEN);
        }

        $user->tokens()->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        //$notificationTokenResponse = $this->notificationTokenService->updateOrCreate($validated, $user);

        return responseHelper(
            'Login successful.',
            StatusCode::HTTP_OK,
            [
                'token' => $token,
                'user' => $user->only(['id', 'name', 'email']),
            ]
        );
    }

    /**
     * Logout
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        if ($request->device_token) {
            $this->notificationTokenService->deleteToken($request);
        }

        return responseHelper('Logout successful.', StatusCode::HTTP_OK);

    }

    /**
     * Reset Password
     */
    public function resetPassword(Request $request)
    {

        $validated = $request->validate([
            'email' => 'required|email|exists:users,email',
            'otpCode' => 'required|digits:4',
            'password' => 'required|string|min:6|confirmed'
        ]);

        $otpCheck = OtpEmail::where([
            'email' => $validated['email'],
            'otp_code' => $validated['otpCode']
        ])->where('deactive_date', '>', now())->first();

        if (!$otpCheck) {
            return responseHelper('OTP code is invalid or expired.', StatusCode::HTTP_FORBIDDEN);
        }

        $user = $this->model->where('email', $validated['email'])->first();
        $user->password = Hash::make($validated['password']);
        $user->save();

        $otpCheck->delete();
        $user->tokens()->delete();
        $token = $user->createToken('auth_token')->plainTextToken;

        return responseHelper(
            'Password reset successfully.',
            StatusCode::HTTP_OK,
            [
                'token' => $token,
                'user' => $user->only(['id', 'name', 'email']),
            ]
        );
    }

    /**
     * Change Password
     */
    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed'
        ]);

        $user = $request->user();

        if (!Hash::check($validated['current_password'], $user->password)) {
            return responseHelper('Current password is incorrect.', 403);
        }

        $user->password = Hash::make($validated['new_password']);
        $user->save();
        $user->tokens()->delete();
        $token = $user->createToken('auth_token')->plainTextToken;

        return responseHelper(
            'Password changed successfully.',
            StatusCode::HTTP_OK,
            [
                'token' => $token,
                'user' => $user->only(['id', 'name', 'email']),
            ]
        );
    }

}
