<?php

namespace App\Services\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\BankAccount;
use App\Models\Payment;
use App\Models\Withdrawal;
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

    /**
     * @return array<int, array{name: string, code: string}>
     */
    public function banks(string $country = 'NG'): array
    {
        $response = $this->client()->get('/v1/reference/banks', ['country' => $country]);

        if ($response->failed()) {
            throw new RuntimeException('Bachs could not list banks: '.$response->body());
        }

        $banks = $response->json('banks');

        if (! is_array($banks)) {
            throw new RuntimeException('Bachs returned an unreadable bank list.');
        }

        $options = [];

        foreach ($banks as $bank) {
            $name = data_get($bank, 'name');
            $code = data_get($bank, 'code');

            if (is_string($name) && is_string($code) && $name !== '' && $code !== '') {
                $options[] = ['name' => $name, 'code' => $code];
            }
        }

        return $options;
    }

    public function resolveBankAccount(string $bankCode, string $accountNumber, string $country = 'NG'): BankAccountResolution
    {
        $response = $this->client()->post('/v1/misc/bank-accounts/resolve', [
            'account_number' => $accountNumber,
            'bank_code' => $bankCode,
            'country' => $country,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Bachs could not resolve the account: '.$response->body());
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('Bachs returned an unreadable account resolution.');
        }

        $resolved = filter_var($data['resolved'] ?? false, FILTER_VALIDATE_BOOL);
        $name = $data['account_name'] ?? null;
        $message = $data['message'] ?? null;

        if (! $resolved || ! is_string($name) || $name === '') {
            return BankAccountResolution::failed(
                is_string($message) && $message !== '' ? $message : 'We could not resolve that account number.',
                $data,
            );
        }

        return BankAccountResolution::resolved($name, $data);
    }

    public function createPayoutDestination(BankAccount $account): PayoutDestination
    {
        $account->loadMissing('user');

        $response = $this->client()->post('/v1/payouts/destinations', [
            'name' => $account->account_name,
            'currency' => $account->currency,
            'label' => 'Barnee member '.$account->user_id,
            'account_number' => $account->account_number,
            'bank_code' => $account->bank_code,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Bachs could not save the payout destination: '.$response->body());
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['id'])) {
            throw new RuntimeException('Bachs returned an incomplete payout destination.');
        }

        return new PayoutDestination(
            id: (string) $data['id'],
            status: (string) ($data['status'] ?? 'pending_review'),
            isUsable: filter_var($data['is_usable'] ?? false, FILTER_VALIDATE_BOOL),
            payload: $data,
        );
    }

    public function createPayout(Withdrawal $withdrawal): PayoutResult
    {
        $withdrawal->loadMissing('bankAccount');

        $destination = $withdrawal->bankAccount?->destination_id;

        if (blank($destination)) {
            throw new RuntimeException('The withdrawal has no payout destination.');
        }

        $response = $this->client()
            ->withHeaders(['Idempotency-Key' => 'payout-'.$withdrawal->payoutReference()])
            ->post('/v1/payouts', [
                'destination' => $destination,
                'amount' => Money::toDecimal($withdrawal->amount_kobo),
                'reference' => $withdrawal->payoutReference(),
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Bachs could not create the payout: '.$response->body());
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('Bachs returned an unreadable payout response.');
        }

        return $this->payoutResult($data);
    }

    public function verifyPayout(Withdrawal $withdrawal): PayoutResult
    {
        if (blank($withdrawal->gateway_reference)) {
            return PayoutResult::failed('No Bachs payout is attached to this withdrawal.');
        }

        $response = $this->client()->get('/v1/payouts/'.$withdrawal->gateway_reference);

        if ($response->failed()) {
            throw new RuntimeException('Bachs could not read the payout: '.$response->body());
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('Bachs returned an unreadable payout response.');
        }

        return $this->payoutResult($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function payoutResult(array $data): PayoutResult
    {
        $status = strtolower((string) ($data['status'] ?? ''));
        $gatewayId = isset($data['id']) ? (string) $data['id'] : null;
        $reason = $data['failure_reason'] ?? null;

        if (in_array($status, ['paid', 'succeeded', 'completed', 'successful'], true)) {
            return PayoutResult::paid($gatewayId, $data);
        }

        if (in_array($status, ['failed', 'reversed', 'cancelled', 'canceled', 'declined'], true)) {
            return PayoutResult::failed(
                is_string($reason) && $reason !== '' ? $reason : 'The payout did not complete.',
                $gatewayId,
                $data,
            );
        }

        return PayoutResult::pending($gatewayId, $data);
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
