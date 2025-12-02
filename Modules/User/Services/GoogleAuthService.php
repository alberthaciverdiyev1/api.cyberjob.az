<?php

namespace Modules\User\Services;

use Google_Client;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Modules\User\Http\Entities\User;
use Symfony\Component\HttpFoundation\Response as StatusCode;

class GoogleAuthService
{
    public function redirectToGoogle()
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    public function handleGoogleCallback()
    {
        $googleUser = Socialite::driver('google')->stateless()->user();
        $password = bcrypt(\Str::random(16));

        $user = User::firstOrCreate(
            ['email' => $googleUser->getEmail()],
            [
                'name' => $googleUser->getName(),
                'password' => $password
            ]
        );
        $user->assignRole('user');

        $token = $user->createToken('google-token')->plainTextToken;

        return [
            'text'=>'Teymur/cd.app',
            'token' => $token,
        ];
        return response()->json([
            'user' => $user,
            'token' => $token
        ]);
    }

    public function loginWithToken($request)
    {
        $request->validate([
            'token' => 'required|string',
        ]);

        $idToken = $request->token;

        $client = new Google_Client(['client_id' => env('GOOGLE_CLIENT_ID')]);
        $payload = $client->verifyIdToken($idToken);

        if (!$payload) {
            return response()->json(['error' => __('Invalid Google ID Token')], 403);
        }

        //$password = bcrypt(Str::random(16));
        $password = 123456;

        $userData = [
            'name' => !empty($payload['name'])
                ? Str::lower($payload['name'])
                : 'Google User',
            'email_verified_at' => now(),
            'email' => $payload['email'],
            'password' => $password,
            'phone' => $payload['phone_number'] ?? null,
        ];


        $user = User::firstOrCreate(
            ['email' => $payload['email']],
            $userData
        );

        $user->assignRole('user');
        $user->tokens()->delete();

        $apiToken = $user->createToken('google-token')->plainTextToken;

        return response()->json([
            'status' => StatusCode::HTTP_OK,
            'message' => __(StatusCode::$statusTexts[StatusCode::HTTP_OK]),
            'data' => [
                'token' => $apiToken,
                'user' => $user->only(['id', 'name', 'email']),
            ],
            'html' => '<div role="alert" aria-live="polite" style="box-sizing:border-box;max-width:600px;margin:16px auto;padding:14px 20px;background:#fff7ed;border:1px solid #fdba74;border-radius:12px;color:#92400e;font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Cantarell,Noto Sans,sans-serif">
                          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                            <span style="display:inline-flex;width:34px;height:34px;border-radius:9999px;background:#fdba74;align-items:center;justify-content:center;flex:0 0 auto">
                              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M12 9v4m0 4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                              </svg>
                            </span>
                            <p style="margin:0;font-size:15px;font-weight:600">' . __('Google login successful') . '</p>
                          </div>
                        </div>'
        ], StatusCode::HTTP_OK);

    }
}
