<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Services\Payments\PaymentGateway;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BachsWebhookController extends Controller
{
    /**
     * Receive a signed Bachs event and fulfil the matching payment.
     */
    public function __invoke(
        Request $request,
        PaymentGateway $gateway,
        PaymentService $payments,
    ): JsonResponse {
        try {
            $event = $gateway->parseWebhook($request);
        } catch (InvalidWebhookSignatureException $exception) {
            return response()->json([
                'error' => $exception->getMessage(),
            ], 400);
        }

        $payments->handleWebhook($event);

        return response()->json(['received' => true]);
    }
}
