<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Services\Payments\PaymentGateway;
use App\Services\PaymentService;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BachsWebhookController extends Controller
{
    /**
     * Receive a signed Bachs event and fulfil the matching payment or payout.
     */
    public function __invoke(
        Request $request,
        PaymentGateway $gateway,
        PaymentService $payments,
        WithdrawalService $withdrawals,
    ): JsonResponse {
        try {
            $event = $gateway->parseWebhook($request);
        } catch (InvalidWebhookSignatureException $exception) {
            return response()->json([
                'error' => $exception->getMessage(),
            ], 400);
        }

        $payments->handleWebhook($event);
        $withdrawals->handleWebhook($event);

        return response()->json(['received' => true]);
    }
}
