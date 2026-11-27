<?php

use App\Enums\PaymentStatus;
use App\Exceptions\PlanNotPurchasableException;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentResult;
use App\Services\PaymentService;

function pendingPlanPayment(User $user, Plan $plan, array $overrides = []): Payment
{
    return Payment::factory()->for($user)->for($plan)->create(array_merge([
        'amount_kobo' => 25000,
        'coins' => 300,
        'status' => PaymentStatus::Pending,
    ], $overrides));
}

it('rejects an inactive plan', function () {
    $plan = Plan::factory()->inactive()->create();

    expect(fn () => app(PaymentService::class)->startPlanPurchase($plan, User::factory()->create()))
        ->toThrow(PlanNotPurchasableException::class);
});

it('rejects a one-time plan the member already bought', function () {
    $user = User::factory()->create();
    $plan = Plan::factory()->oneTime()->create();

    Payment::factory()->for($user)->for($plan)->succeeded()->create();

    expect(fn () => app(PaymentService::class)->startPlanPurchase($plan, $user))
        ->toThrow(PlanNotPurchasableException::class);
});

it('credits purchased coins for a verified payment', function () {
    $user = User::factory()->create();
    $plan = Plan::factory()->create();
    $payment = pendingPlanPayment($user, $plan);

    $result = app(PaymentService::class)->fulfil(
        $payment,
        PaymentResult::succeeded(25000, 'chg_1'),
    );

    expect($result->status)->toBe(PaymentStatus::Succeeded)
        ->and($result->paid_at)->not->toBeNull()
        ->and($user->fresh()->has_subscribed_at)->not->toBeNull()
        ->and($user->wallet()->first()?->purchased_balance)->toBe(300)
        ->and(WalletEntry::query()->count())->toBe(1);
});

it('refuses a second payment for the same one-time plan', function () {
    $user = User::factory()->create();
    $plan = Plan::factory()->oneTime()->create();
    $service = app(PaymentService::class);

    $first = pendingPlanPayment($user, $plan);
    $service->fulfil($first, PaymentResult::succeeded(25000, 'chg_1'));

    $second = pendingPlanPayment($user, $plan, ['reference' => 'barnee_second']);
    $service->fulfil($second, PaymentResult::succeeded(25000, 'chg_2'));

    expect($first->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($second->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($second->fresh()->gateway_payload['failure_reason'])->toContain('already purchased')
        ->and($user->wallet()->first()?->purchased_balance)->toBe(300)
        ->and(WalletEntry::query()->count())->toBe(1);
});

it('leaves a payment pending when the gateway says it is not paid yet', function () {
    app(FakeGateway::class)->forgetQueuedResult();

    $user = User::factory()->create();
    $payment = pendingPlanPayment($user, Plan::factory()->create(), ['gateway_payload' => null]);

    $result = app(PaymentService::class)->verify($payment);

    expect($result->status)->toBe(PaymentStatus::Pending)
        ->and($user->wallet()->first())->toBeNull()
        ->and(WalletEntry::query()->count())->toBe(0);
});

it('credits coins when the gateway verifies a successful payment', function () {
    $user = User::factory()->create();
    $payment = pendingPlanPayment($user, Plan::factory()->create(), [
        'gateway_payload' => ['fake_status' => 'succeeded'],
    ]);

    app(PaymentService::class)->verify($payment);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($user->wallet()->first()?->purchased_balance)->toBe(300);
});

it('fails a verified payment when the reported amount is wrong', function () {
    $user = User::factory()->create();
    $payment = pendingPlanPayment($user, Plan::factory()->create());

    app(FakeGateway::class)->queueResult(PaymentResult::succeeded(20000, 'chg_wrong'));

    app(PaymentService::class)->verify($payment);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($user->wallet()->first())->toBeNull()
        ->and(WalletEntry::query()->count())->toBe(0);
});

it('expires a payment when the gateway reports an expired checkout', function () {
    $user = User::factory()->create();
    $payment = pendingPlanPayment($user, Plan::factory()->create());

    app(FakeGateway::class)->queueResult(
        PaymentResult::failed('The checkout expired.', expired: true),
    );

    app(PaymentService::class)->verify($payment);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Expired);
});
