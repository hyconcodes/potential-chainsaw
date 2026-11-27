<?php

namespace App\Services\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /**
     * Create a hosted checkout for a pending payment.
     */
    public function createCheckout(Payment $payment): CheckoutSession;

    /**
     * Ask the gateway whether a payment completed, server-side.
     */
    public function verifyPayment(Payment $payment): PaymentResult;

    /**
     * Verify the delivery signature and return the parsed event.
     *
     * @throws InvalidWebhookSignatureException
     */
    public function parseWebhook(Request $request): WebhookEvent;
}
