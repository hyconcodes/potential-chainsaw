<?php

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Payment;
use App\Services\Payments\BachsGateway;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

function makeBachsGateway(): BachsGateway
{
    return new BachsGateway(
        baseUrl: 'https://sandbox-api.bachs.io',
        apiKey: 'sk_sandbox_test',
        webhookSecret: 'whsec_test',
        currency: 'NGN',
        webhookTolerance: 300,
        timeout: 15,
    );
}

/**
 * @param  array<string, string>  $headers
 */
function makeSignedRequest(string $body, array $headers = []): Request
{
    $server = [];

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return Request::create(
        uri: '/payments/bachs/webhook',
        method: 'POST',
        server: $server,
        content: $body,
    );
}

function sampleEventPayload(): string
{
    return json_encode([
        'id' => 'evt_123',
        'type' => 'checkout.completed',
        'data' => ['reference' => 'barnee_ref'],
    ], JSON_THROW_ON_ERROR);
}

it('parses a v2 signed webhook', function () {
    $body = sampleEventPayload();
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test');

    $event = makeBachsGateway()->parseWebhook(makeSignedRequest($body, [
        'X-Bachs-Signature-V2' => "t={$timestamp},v1={$signature}",
    ]));

    expect($event->id)->toBe('evt_123')
        ->and($event->type)->toBe('checkout.completed')
        ->and($event->data)->toBe(['reference' => 'barnee_ref']);
});

it('accepts a v2 header containing several signatures', function () {
    $body = sampleEventPayload();
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test');

    $event = makeBachsGateway()->parseWebhook(makeSignedRequest($body, [
        'X-Bachs-Signature-V2' => "t={$timestamp},v1=deadbeef,v1={$signature}",
    ]));

    expect($event->id)->toBe('evt_123');
});

it('parses a legacy timestamp and signature webhook', function () {
    $body = sampleEventPayload();
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test');

    $event = makeBachsGateway()->parseWebhook(makeSignedRequest($body, [
        'X-Bachs-Timestamp' => (string) $timestamp,
        'X-Bachs-Signature' => $signature,
    ]));

    expect($event->id)->toBe('evt_123');
});

it('rejects a webhook signed with the wrong secret', function () {
    $body = sampleEventPayload();
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'wrong_secret');

    expect(fn () => makeBachsGateway()->parseWebhook(makeSignedRequest($body, [
        'X-Bachs-Signature-V2' => "t={$timestamp},v1={$signature}",
    ])))->toThrow(InvalidWebhookSignatureException::class);
});

it('rejects a stale webhook timestamp', function () {
    $body = sampleEventPayload();
    $timestamp = time() - 301;
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test');

    expect(fn () => makeBachsGateway()->parseWebhook(makeSignedRequest($body, [
        'X-Bachs-Signature-V2' => "t={$timestamp},v1={$signature}",
    ])))->toThrow(InvalidWebhookSignatureException::class);
});

it('rejects a webhook with no signature', function () {
    expect(fn () => makeBachsGateway()->parseWebhook(
        makeSignedRequest(sampleEventPayload()),
    ))->toThrow(InvalidWebhookSignatureException::class);
});

it('rejects a v2 header with no timestamp', function () {
    $body = sampleEventPayload();

    expect(fn () => makeBachsGateway()->parseWebhook(makeSignedRequest($body, [
        'X-Bachs-Signature-V2' => 'v1=deadbeef',
    ])))->toThrow(InvalidWebhookSignatureException::class);
});

it('rejects a signed payload that is not an event', function () {
    $body = json_encode(['hello' => 'world'], JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test');

    expect(fn () => makeBachsGateway()->parseWebhook(makeSignedRequest($body, [
        'X-Bachs-Signature-V2' => "t={$timestamp},v1={$signature}",
    ])))->toThrow(InvalidWebhookSignatureException::class);
});

it('creates a checkout with the decimal plan amount', function () {
    Http::fake([
        'sandbox-api.bachs.io/*' => Http::response([
            'checkout_id' => 'chk_123',
            'checkout_url' => 'https://pay.bachs.io/chk_123',
        ]),
    ]);

    $payment = Payment::factory()->create(['amount_kobo' => 60050]);

    $session = makeBachsGateway()->createCheckout($payment);

    expect($session->id)->toBe('chk_123')
        ->and($session->url)->toBe('https://pay.bachs.io/chk_123');

    Http::assertSent(function (ClientRequest $request) use ($payment): bool {
        return $request->url() === 'https://sandbox-api.bachs.io/v1/checkout-sessions'
            && $request->hasHeader('Idempotency-Key', 'checkout-'.$payment->reference)
            && $request['pricing']['currency'] === 'NGN'
            && $request['pricing']['amount'] === '600.50'
            && $request['reference'] === $payment->reference;
    });
});

it('throws when Bachs rejects a checkout', function () {
    Http::fake([
        'sandbox-api.bachs.io/*' => Http::response(['message' => 'nope'], 422),
    ]);

    $payment = Payment::factory()->create(['amount_kobo' => 25000]);

    expect(fn () => makeBachsGateway()->createCheckout($payment))
        ->toThrow(RuntimeException::class);
});

it('verifies a completed paid checkout server-side', function () {
    Http::fake([
        'sandbox-api.bachs.io/*' => Http::response([
            'status' => 'completed',
            'payment_status' => 'paid',
            'amount' => '250.00',
            'charge' => ['payment_id' => 'pay_123'],
        ]),
    ]);

    $payment = Payment::factory()->create([
        'amount_kobo' => 25000,
        'gateway_reference' => 'chk_123',
    ]);

    $result = makeBachsGateway()->verifyPayment($payment);

    expect($result->succeeded)->toBeTrue()
        ->and($result->amountKobo)->toBe(25000)
        ->and($result->gatewayId)->toBe('pay_123');
});

it('reports an open checkout as pending', function () {
    Http::fake([
        'sandbox-api.bachs.io/*' => Http::response([
            'status' => 'open',
            'payment_status' => null,
            'amount' => '250.00',
        ]),
    ]);

    $payment = Payment::factory()->create(['gateway_reference' => 'chk_123']);

    $result = makeBachsGateway()->verifyPayment($payment);

    expect($result->pending)->toBeTrue()
        ->and($result->succeeded)->toBeFalse();
});

it('reports an expired checkout', function () {
    Http::fake([
        'sandbox-api.bachs.io/*' => Http::response([
            'status' => 'expired',
            'amount' => '250.00',
        ]),
    ]);

    $payment = Payment::factory()->create(['gateway_reference' => 'chk_123']);

    $result = makeBachsGateway()->verifyPayment($payment);

    expect($result->expired)->toBeTrue()
        ->and($result->succeeded)->toBeFalse();
});

it('leaves an unrecognised checkout status pending', function () {
    Http::fake([
        'sandbox-api.bachs.io/*' => Http::response([
            'status' => 'processing',
            'amount' => '250.00',
        ]),
    ]);

    $payment = Payment::factory()->create(['gateway_reference' => 'chk_123']);

    $result = makeBachsGateway()->verifyPayment($payment);

    expect($result->pending)->toBeTrue()
        ->and($result->succeeded)->toBeFalse();
});

it('reports an explicitly failed checkout', function () {
    Http::fake([
        'sandbox-api.bachs.io/*' => Http::response([
            'status' => 'failed',
            'amount' => '250.00',
        ]),
    ]);

    $payment = Payment::factory()->create(['gateway_reference' => 'chk_123']);

    $result = makeBachsGateway()->verifyPayment($payment);

    expect($result->succeeded)->toBeFalse()
        ->and($result->pending)->toBeFalse()
        ->and($result->expired)->toBeFalse();
});

it('fails verification without a gateway reference', function () {
    $payment = Payment::factory()->create(['gateway_reference' => null]);

    $result = makeBachsGateway()->verifyPayment($payment);

    expect($result->succeeded)->toBeFalse()
        ->and($result->failureReason)->toContain('No Bachs checkout');
});
