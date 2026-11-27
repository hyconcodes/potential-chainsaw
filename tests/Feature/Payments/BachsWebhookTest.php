<?php

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\Payments\BachsGateway;
use App\Services\Payments\PaymentGateway;

function signedBachsEvent(array $payload, string $secret = 'whsec_test', ?int $timestamp = null): array
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $timestamp ??= time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

    return [$body, $timestamp, $signature];
}

function deliverBachsEvent($test, array $payload, string $secret = 'whsec_test', ?int $timestamp = null)
{
    [$body, $timestamp, $signature] = signedBachsEvent($payload, $secret, $timestamp);

    return $test->call('POST', '/payments/bachs/webhook', [], [], [], [
        'HTTP_X_BACHS_SIGNATURE_V2' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $body);
}

function makePendingPayment(array $overrides = []): Payment
{
    $user = User::factory()->create();
    $plan = Plan::factory()->create(['coins' => 300, 'price_kobo' => 25000]);

    $payment = Payment::factory()->for($user)->for($plan)->create(array_merge([
        'reference' => 'barnee_ref_1',
        'amount_kobo' => 25000,
        'coins' => 300,
        'status' => PaymentStatus::Pending,
    ], $overrides));

    return $payment;
}

beforeEach(function () {
    $this->app->instance(PaymentGateway::class, new BachsGateway(
        baseUrl: 'https://sandbox-api.bachs.io',
        apiKey: 'sk_sandbox_test',
        webhookSecret: 'whsec_test',
        currency: 'NGN',
        webhookTolerance: 300,
        timeout: 15,
    ));
});

it('rejects a webhook with an invalid signature without crediting', function () {
    $payment = makePendingPayment();

    $response = deliverBachsEvent($this, [
        'id' => 'evt_bad',
        'type' => 'checkout.completed',
        'data' => [
            'reference' => $payment->reference,
            'amount' => '250.00',
            'payment_status' => 'paid',
        ],
    ], secret: 'the_wrong_secret');

    $response->assertStatus(400);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(WalletEntry::query()->count())->toBe(0)
        ->and($payment->user->wallet()->first())->toBeNull();
});

it('credits purchased coins from a completed checkout webhook once', function () {
    $payment = makePendingPayment();

    $payload = [
        'id' => 'evt_ok',
        'type' => 'checkout.completed',
        'data' => [
            'reference' => $payment->reference,
            'amount' => '250.00',
            'payment_status' => 'paid',
            'charge_id' => 'chg_123',
        ],
    ];

    deliverBachsEvent($this, $payload)->assertOk()->assertJson(['received' => true]);
    deliverBachsEvent($this, $payload)->assertOk();

    $payment->refresh();
    $user = $payment->user;

    expect($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->paid_at)->not->toBeNull()
        ->and($payment->gateway_reference)->toBe('chg_123')
        ->and($user->has_subscribed_at)->not->toBeNull()
        ->and($user->wallet()->first()?->purchased_balance)->toBe(300)
        ->and(WalletEntry::query()->count())->toBe(1);
});

it('credits a collection succeeded webhook', function () {
    $payment = makePendingPayment(['reference' => 'barnee_collection']);

    deliverBachsEvent($this, [
        'id' => 'evt_collection',
        'type' => 'collection.succeeded',
        'data' => [
            'reference' => 'barnee_collection',
            'amount' => '250.00',
            'charge_id' => 'chg_collection',
        ],
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->user->wallet()->first()?->purchased_balance)->toBe(300);
});

it('ignores a completed checkout that was not paid', function () {
    $payment = makePendingPayment();

    deliverBachsEvent($this, [
        'id' => 'evt_unpaid',
        'type' => 'checkout.completed',
        'data' => [
            'reference' => $payment->reference,
            'amount' => '250.00',
            'payment_status' => 'unpaid',
        ],
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(WalletEntry::query()->count())->toBe(0);
});

it('fails a payment whose paid amount does not match the plan price', function () {
    $payment = makePendingPayment();

    deliverBachsEvent($this, [
        'id' => 'evt_mismatch',
        'type' => 'checkout.completed',
        'data' => [
            'reference' => $payment->reference,
            'amount' => '200.00',
            'payment_status' => 'paid',
        ],
    ])->assertOk();

    $payment->refresh();

    expect($payment->status)->toBe(PaymentStatus::Failed)
        ->and($payment->gateway_payload['failure_reason'])->toContain('does not match')
        ->and(WalletEntry::query()->count())->toBe(0)
        ->and($payment->user->wallet()->first())->toBeNull();
});

it('marks a payment failed for a collection failed webhook', function () {
    $payment = makePendingPayment();

    deliverBachsEvent($this, [
        'id' => 'evt_failed',
        'type' => 'collection.failed',
        'data' => ['reference' => $payment->reference],
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($payment->fresh()->gateway_payload['failure_reason'])->toBe('The payment failed.');
});

it('expires a payment for a checkout expired webhook', function () {
    $payment = makePendingPayment();

    deliverBachsEvent($this, [
        'id' => 'evt_expired',
        'type' => 'checkout.expired',
        'data' => ['reference' => $payment->reference],
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Expired);
});

it('credits a success that arrives after an earlier failure event', function () {
    $payment = makePendingPayment();

    deliverBachsEvent($this, [
        'id' => 'evt_failed_first',
        'type' => 'collection.failed',
        'data' => ['reference' => $payment->reference],
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed);

    deliverBachsEvent($this, [
        'id' => 'evt_success_later',
        'type' => 'checkout.completed',
        'data' => [
            'reference' => $payment->reference,
            'amount' => '250.00',
            'payment_status' => 'paid',
        ],
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->user->wallet()->first()?->purchased_balance)->toBe(300)
        ->and(WalletEntry::query()->count())->toBe(1);
});

it('does not downgrade a successful payment when a failure arrives later', function () {
    $payment = makePendingPayment();

    deliverBachsEvent($this, [
        'id' => 'evt_success_first',
        'type' => 'collection.succeeded',
        'data' => [
            'reference' => $payment->reference,
            'amount' => '250.00',
        ],
    ])->assertOk();

    deliverBachsEvent($this, [
        'id' => 'evt_failure_later',
        'type' => 'collection.failed',
        'data' => ['reference' => $payment->reference],
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->user->wallet()->first()?->purchased_balance)->toBe(300)
        ->and(WalletEntry::query()->count())->toBe(1);
});

it('ignores an event for an unknown reference', function () {
    makePendingPayment();

    deliverBachsEvent($this, [
        'id' => 'evt_unknown',
        'type' => 'checkout.completed',
        'data' => [
            'reference' => 'barnee_does_not_exist',
            'amount' => '250.00',
            'payment_status' => 'paid',
        ],
    ])->assertOk();

    expect(WalletEntry::query()->count())->toBe(0);
});
