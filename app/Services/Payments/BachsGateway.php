<?php

namespace App\Services\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BachsGateway implements PaymentGateway
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly ?string $webhookSecret,
        private readonly string $currency = 'NGN',
        private readonly int $webhookTolerance = 300,
        private readonly int $timeout = 15,
    ) {}

    public function createCheckout(Payment $payment): CheckoutSession
    {
        $payment->loadMissing('user');

        $response = $this->client()
            ->withHeaders(['Idempotency-Key' => 'checkout-'.$payment->reference])
            ->post('/v1/checkout-sessions', [
                'pricing' => [
                    'currency' => $this->currency,
                    'amount' => Money::toDecimal($payment->amount_kobo),
                ],
                'customer' => [
                    'email' => $payment->user->email,
                    'name' => $payment->user->name,
                ],
                'reference' => $payment->reference,
                'success_url' => route('payments.return', $payment),
                'cancel_url' => route('plans'),
                'metadata' => [
                    'payment_reference' => $payment->reference,
                    'plan_id' => (string) $payment->plan_id,
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Bachs could not create a checkout: '.$response->body());
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['checkout_id'], $data['checkout_url'])) {
            throw new RuntimeException('Bachs returned an incomplete checkout response.');
        }

        return new CheckoutSession(
            id: (string) $data['checkout_id'],
            url: (string) $data['checkout_url'],
            payload: $data,
        );
    }

    public function verifyPayment(Payment $payment): PaymentResult
    {
        if (blank($payment->gateway_reference)) {
            return PaymentResult::failed('No Bachs checkout is attached to this payment.');
        }

        $response = $this->client()
            ->get('/v1/checkout-sessions/'.$payment->gateway_reference);

        if ($response->failed()) {
            throw new RuntimeException('Bachs could not read the checkout: '.$response->body());
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('Bachs returned an unreadable checkout response.');
        }

        $gatewayId = data_get($data, 'charge.payment_id');
        $status = $data['status'] ?? null;
        $paymentStatus = $data['payment_status'] ?? null;
        $amountKobo = Money::toKobo($data['amount'] ?? null);

        if ($status === 'completed' && in_array($paymentStatus, ['paid', 'succeeded'], true)) {
            return $amountKobo === null
                ? PaymentResult::failed('The gateway did not report the amount paid.', $gatewayId, $data)
                : PaymentResult::succeeded($amountKobo, $gatewayId, $data);
        }

        if ($status === 'expired') {
            return PaymentResult::failed('The checkout expired before payment.', $gatewayId, $data, expired: true);
        }

        if (in_array($status, ['failed', 'cancelled', 'canceled', 'declined'], true)
            || in_array($paymentStatus, ['failed', 'cancelled', 'canceled', 'declined'], true)) {
            return PaymentResult::failed('Payment was not completed.', $gatewayId, $data);
        }

        // Anything else is still in flight, so leave the payment pending for
        // the webhook or a later check to settle.
        return PaymentResult::pending($gatewayId, $data);
    }

    public function parseWebhook(Request $request): WebhookEvent
    {
        $raw = $request->getContent();

        $this->assertSignature($request, $raw);

        $payload = json_decode($raw, true);

        if (! is_array($payload) || ! isset($payload['id'], $payload['type'])) {
            throw new InvalidWebhookSignatureException('The webhook payload is not a Bachs event.');
        }

        return new WebhookEvent(
            id: (string) $payload['id'],
            type: (string) $payload['type'],
            data: is_array($payload['data'] ?? null) ? $payload['data'] : [],
            payload: $payload,
        );
    }

    private function client(): PendingRequest
    {
        if (blank($this->apiKey)) {
            throw new RuntimeException('A Bachs API key is required before checkout can start.');
        }

        return Http::baseUrl($this->baseUrl)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout($this->timeout);
    }

    private function assertSignature(Request $request, string $raw): void
    {
        if (blank($this->webhookSecret)) {
            throw new InvalidWebhookSignatureException('A Bachs webhook secret is required.');
        }

        $v2 = $request->header('X-Bachs-Signature-V2');

        if (is_string($v2) && $v2 !== '') {
            $this->verifyV2($v2, $raw);

            return;
        }

        $timestamp = $request->header('X-Bachs-Timestamp');
        $signature = $request->header('X-Bachs-Signature');

        if (! is_numeric($timestamp) || ! is_string($signature) || $signature === '') {
            throw new InvalidWebhookSignatureException('The webhook signature is missing.');
        }

        $this->assertFresh((int) $timestamp);

        $expected = hash_hmac('sha256', $timestamp.'.'.$raw, $this->webhookSecret);

        if (! hash_equals($expected, $signature)) {
            throw new InvalidWebhookSignatureException('The webhook signature is invalid.');
        }
    }

    private function verifyV2(string $header, string $raw): void
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, null);

            if ($key === 't') {
                $timestamp = $value;
            }

            if ($key === 'v1' && is_string($value) && $value !== '') {
                $signatures[] = $value;
            }
        }

        if (! is_numeric($timestamp)) {
            throw new InvalidWebhookSignatureException('The webhook timestamp is missing.');
        }

        $this->assertFresh((int) $timestamp);

        $expected = hash_hmac('sha256', $timestamp.'.'.$raw, $this->webhookSecret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new InvalidWebhookSignatureException('The webhook signature is invalid.');
    }

    private function assertFresh(int $timestamp): void
    {
        if (abs(time() - $timestamp) > $this->webhookTolerance) {
            throw new InvalidWebhookSignatureException('The webhook timestamp is outside the allowed window.');
        }
    }
}
