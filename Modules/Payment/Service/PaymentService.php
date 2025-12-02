<?php

namespace Modules\Payment\Service;

use App\Enums\OrderStatus as OrderStatusEnum;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Balance\Services\BalanceService;
use Modules\Order\Http\Entities\Order;
use Modules\Order\Http\Entities\OrderStatus;
use Modules\Order\Services\OrderService;
use Modules\User\Http\Entities\Basket;

class PaymentService
{
    private BalanceService $balanceService;
    private OrderService $orderService;

    function __construct(BalanceService $balanceService, OrderService $orderService)
    {
        $this->balanceService = $balanceService;
        $this->orderService = $orderService;
    }

//    public function success(Request $request)
//    {
//        $transactionId = $request->query('transaction_id');
//        // $transactionId = 'EAF4DDC6-5326-4EC9-A833-20EB2C87DC5E';
//
//        $order = Order::where('transaction_id', $transactionId)->first();
//        if (!$order) {
//            return responseHelper('Order not found', 403);
//        }
//        $userId = $order->user_id;
//
//        $response = EPointService::checkPayment(
//            env('EPOINT_PRIVATE_KEY'),
//            env('EPOINT_PUBLIC_KEY'),
//            $order->id
//        );
//
//        $success = isset($response->code) && (string)$response->code === '000';
//        $amountPaid = $response->amount ?? 0;
//
//        if ($success) {
//            if (!$order->paid_at) {
//                $order->update([
//                    'paid_at' => now(),
//                ]);
//
//                handleTransaction(fn() => OrderStatus::create([
//                    'order_id' => $order->id,
//                    'status' => OrderStatusEnum::PLACED,
//                ]));
//
//
//                $this->balanceService->callbackDeposit($userId, $amountPaid, "Added amount to balance for order: $order->id");
//                $this->balanceService->withdraw($userId, $amountPaid, "Removed amount to balance for order: $order->id");
//            }
//
//
//            return $this->orderService->getReceipt($order->id, $userId, 'Payment successful');
//        }
//
//        handleTransaction(fn() => OrderStatus::create([
//            'order_id' => $order->id,
//            'status' => OrderStatusEnum::FAILED,
//        ]));
//
//        return responseHelper('Payment failed', 403, [
//            'order_id' => $order->id,
//            'status' => OrderStatusEnum::FAILED,
//            'response' => $response,
//        ]);
//    }
    public function success(Request $request)
    {
        $transactionId = $request->query('transaction_id');
        $lang = app()->getLocale();

        $translations = [
            'payment_success_title'   => __('payment_success_title'),
            'payment_success_text'    => __('payment_success_text'),
            'payment_failed_title'    => __('payment_failed_title'),
            'payment_failed_text'     => __('payment_failed_text'),
            'transaction_code'        => __('transaction_code'),
            'amount'                  => __('amount'),
            'order_not_found_title'   => __('order_not_found_title'),
            'order_not_found_text'    => __('order_not_found_text'),
        ];

        $style = "
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;600&display=swap');
        body {
            font-family: 'Lexend', sans-serif;
            background: linear-gradient(135deg, #fffaf3, #ffe0b2);
            color: #333;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }
        .card {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 22px;
            padding: 70px 90px;
            box-shadow: 0 15px 45px rgba(255, 140, 0, 0.25);
            text-align: center;
            animation: fadeIn 0.8s ease-in-out;
            backdrop-filter: blur(10px);
            max-width: 480px;
            width: 90%;
        }
        .emoji {
            font-size: 70px;
            margin-bottom: 15px;
        }
        h2 {
            font-size: 28px;
            margin-bottom: 15px;
            letter-spacing: 0.3px;
        }
        p {
            font-size: 17px;
            color: #555;
            margin-bottom: 8px;
        }
        .amount {
            color: #ff6f00;
            font-weight: 600;
            font-size: 18px;
        }
        .code {
            margin-top: 12px;
            padding: 10px 16px;
            background: rgba(255, 152, 0, 0.1);
            border-radius: 10px;
            color: #a45a00;
            display: inline-block;
            font-size: 15px;
        }
        @keyframes fadeIn {
            from {opacity: 0; transform: translateY(20px);}
            to {opacity: 1; transform: translateY(0);}
        }
        @media (max-width: 600px) {
            .card { padding: 50px 30px; }
            h2 { font-size: 22px; }
            p { font-size: 15px; }
            .emoji { font-size: 60px; }
        }
    </style>
    ";

        $order = Order::where('transaction_id', $transactionId)->first();

        if (!$order) {
            $title = $translations['order_not_found_title'];
            $text  = $translations['order_not_found_text'];

            return response("
        <html lang='{$lang}'>
            <head><meta charset='UTF-8'><title>{$title}</title>{$style}</head>
            <body>
                <div class='card'>
                    <div class='emoji'>⚠️</div>
                    <h2 style='color:#e65100'>{$title}</h2>
                    <p>{$text}</p>
                </div>
            </body>
        </html>
        ", 404)->header('Content-Type', 'text/html');
        }

        $userId = $order->user_id;

        $response = EPointService::checkPayment(
            env('EPOINT_PRIVATE_KEY'),
            env('EPOINT_PUBLIC_KEY'),
            $order->id
        );

        $success = isset($response->code) && (string)$response->code === '000';
        $amountPaid = $response->amount ?? 0;

        if ($success) {
            if (!$order->paid_at) {
                $order->update([
                    'paid_at' => now(),
                ]);

                handleTransaction(fn() => OrderStatus::create([
                    'order_id' => $order->id,
                    'status' => OrderStatusEnum::PLACED,
                ]));

                Basket::where('transaction_id', $transactionId)->where('selected',true)->update(['is_ordered' => true]);

                $this->balanceService->callbackDeposit($userId, $amountPaid, "Added amount to balance for order: $order->id");
                $this->balanceService->withdraw($userId, $amountPaid, "Removed amount to balance for order: $order->id");
            }

            $title  = $translations['payment_success_title'];
            $text   = $translations['payment_success_text'];
            $code   = $translations['transaction_code'];
            $amount = $translations['amount'];

            return response("
        <html lang='{$lang}'>
            <head><meta charset='UTF-8'><title>{$title}</title>{$style}</head>
            <body>
                <div class='card'>
                    <div class='emoji' style='color:#ff9800'>🎉</div>
                    <h2 style='color:#e65100'>{$title}</h2>
                    <p>{$text}</p>
                    <p class='code'>{$code}: {$transactionId}</p>
                    <p><b>{$amount}:</b> <span class='amount'>{$amountPaid} ₼</span></p>
                </div>
            </body>
        </html>
        ", 200)->header('Content-Type', 'text/html');
        }

        handleTransaction(fn() => OrderStatus::create([
            'order_id' => $order->id,
            'status' => OrderStatusEnum::FAILED,
        ]));

        $title = $translations['payment_failed_title'];
        $text  = $translations['payment_failed_text'];
        $code  = $translations['transaction_code'];

        return response("
    <html lang='{$lang}'>
        <head><meta charset='UTF-8'><title>{$title}</title>{$style}</head>
        <body>
            <div class='card'>
                <div class='emoji' style='color:#ff7043'>❌</div>
                <h2 style='color:#d84315'>{$title}</h2>
                <p>{$text}</p>
                <p class='code'>{$code}: {$transactionId}</p>
            </div>
        </body>
    </html>
    ", 403)->header('Content-Type', 'text/html');
    }

//    public function error(Request $request)
//    {
//        $transactionId = $request->query('transaction_id');
//
//        $order = Order::where('transaction_id', $transactionId)->first();
//
//        if (!$order) {
//            return responseHelper('Order not found', 404);
//        }
//
//        handleTransaction(fn() => OrderStatus::create([
//            'order_id' => $order->id,
//            'status' => OrderStatusEnum::FAILED,
//        ]));
//
//        return responseHelper('Payment failed', 500, [
//            'order_id' => $order->id,
//            'status' => OrderStatusEnum::FAILED->label()
//        ]);
//    }

    public function error(Request $request)
    {
        $transactionId = $request->query('transaction_id');
        $lang = app()->getLocale();

        $translations = [
            'payment_failed_title' => __('payment_failed_title'),
            'payment_failed_text'  => __('payment_failed_text'),
            'order_not_found_title' => __('order_not_found_title'),
            'order_not_found_text'  => __('order_not_found_text'),
            'transaction_code'     => __('transaction_code'),
        ];

        $style = "
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;600&display=swap');
        body {
            font-family: 'Lexend', sans-serif;
            background: linear-gradient(135deg, #fffaf3, #ffe0b2);
            color: #333;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }
        .card {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 22px;
            padding: 70px 90px;
            box-shadow: 0 15px 45px rgba(255, 140, 0, 0.25);
            text-align: center;
            animation: fadeIn 0.8s ease-in-out;
            backdrop-filter: blur(10px);
            max-width: 480px;
            width: 90%;
        }
        .emoji {
            font-size: 70px;
            margin-bottom: 15px;
        }
        h2 {
            font-size: 28px;
            margin-bottom: 15px;
            letter-spacing: 0.3px;
        }
        p {
            font-size: 17px;
            color: #555;
            margin-bottom: 8px;
        }
        .code {
            margin-top: 12px;
            padding: 10px 16px;
            background: rgba(255, 152, 0, 0.1);
            border-radius: 10px;
            color: #a45a00;
            display: inline-block;
            font-size: 15px;
        }
        @keyframes fadeIn {
            from {opacity: 0; transform: translateY(20px);}
            to {opacity: 1; transform: translateY(0);}
        }
        @media (max-width: 600px) {
            .card { padding: 50px 30px; }
            h2 { font-size: 22px; }
            p { font-size: 15px; }
            .emoji { font-size: 60px; }
        }
    </style>
    ";

        $order = Order::where('transaction_id', $transactionId)->first();

        if (!$order) {
            $title = $translations['order_not_found_title'];
            $text  = $translations['order_not_found_text'];

            return response("
        <html lang='{$lang}'>
            <head><meta charset='UTF-8'><title>{$title}</title>{$style}</head>
            <body>
                <div class='card'>
                    <div class='emoji'>⚠️</div>
                    <h2 style='color:#e65100'>{$title}</h2>
                    <p>{$text}</p>
                </div>
            </body>
        </html>
        ", 404)->header('Content-Type', 'text/html');
        }

        handleTransaction(fn() => OrderStatus::create([
            'order_id' => $order->id,
            'status' => OrderStatusEnum::FAILED,
        ]));

        Basket::where('transaction_id', $transactionId)->where('selected',true)->update(['is_ordered' => false]);

        $title = $translations['payment_failed_title'];
        $text  = $translations['payment_failed_text'];
        $code  = $translations['transaction_code'];

        return response("
            <html lang='{$lang}'>
                <head><meta charset='UTF-8'><title>{$title}</title>{$style}</head>
                <body>
                    <div class='card'>
                        <div class='emoji' style='color:#ff7043'>❌</div>
                        <h2 style='color:#d84315'>{$title}</h2>
                        <p>{$text}</p>
                        <p class='code'>{$code}: {$transactionId}</p>
                    </div>
                </body>
            </html>
    ", 500)->header('Content-Type', 'text/html');
    }


    public function result(Request $request)
    {
        Log::error('result');
        $transactionId = $request->query('transaction_id');
        //   $transactionId = 'EAF4DDC6-5326-4EC9-A833-20EB2C87DC5E';

        $order = Order::where('transaction_id', $transactionId)->first();
        if (!$order) {
            return responseHelper('Order not found', 403);
        }

        $response = EPointService::checkPayment(
            env('EPOINT_PRIVATE_KEY'),
            env('EPOINT_PUBLIC_KEY'),
            $order->id
        );

        $success = isset($response->code) && (string)$response->code === '000';
        $amountPaid = $response->amount ?? 0;

        if ($success) {
            if (!$order->paid_at) {
                $order->update([
                    'paid_at' => now(),
                ]);

                handleTransaction(fn() => OrderStatus::create([
                    'order_id' => $order->id,
                    'status' => OrderStatusEnum::PLACED,
                ]));

                $userId = $order->user_id;

                $this->balanceService->callbackDeposit($userId, $amountPaid, "Added amount to balance for order: $order->id");
                $this->balanceService->withdraw($userId, $amountPaid, "Removed amount to balance for order: $order->id");
            }

            return responseHelper('Payment successful', 200, [
                'order_id' => $order->id,
                'status' => OrderStatusEnum::PLACED,
                'amount_paid' => $amountPaid,
            ]);
        }

        handleTransaction(fn() => OrderStatus::create([
            'order_id' => $order->id,
            'status' => OrderStatusEnum::FAILED,
        ]));

        return responseHelper('Payment failed', 403, [
            'order_id' => $order->id,
            'status' => OrderStatusEnum::FAILED->label(),
            'response' => $response,
        ]);
    }
}
