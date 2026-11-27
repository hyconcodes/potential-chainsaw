<?php

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use Livewire\Livewire;
use RuntimeException;

it('lists the active coin plans', function () {
    Plan::factory()->create(['name' => 'Campus Starter', 'coins' => 300, 'price_kobo' => 25000]);
    Plan::factory()->inactive()->create(['name' => 'Retired Bundle']);

    $this->actingAs(User::factory()->create());

    Livewire::test('pages::plans')
        ->assertSee('Campus Starter')
        ->assertDontSee('Retired Bundle');
});

it('hides a one-time plan the member already bought', function () {
    $user = User::factory()->create();
    $starter = Plan::factory()->oneTime()->create(['name' => 'Starter Pack']);
    $basic = Plan::factory()->create(['name' => 'Basic Pack']);

    Payment::factory()->for($user)->for($starter)->succeeded()->create();

    $this->actingAs($user);

    Livewire::test('pages::plans')
        ->assertDontSee('Starter Pack')
        ->assertSee('Basic Pack');

    expect($basic->one_time_only)->toBeFalse();
});

it('starts a pending checkout for the selected plan', function () {
    $user = User::factory()->create();
    $plan = Plan::factory()->create([
        'name' => 'Campus Starter',
        'coins' => 300,
        'price_kobo' => 25000,
    ]);

    $this->actingAs($user);

    $component = Livewire::test('pages::plans')
        ->assertSet('selectedPlanId', $plan->getKey())
        ->call('buy');

    $payment = Payment::query()->firstOrFail();

    $component->assertRedirect(route('payments.fake.checkout', $payment));

    expect($payment->user_id)->toBe($user->getKey())
        ->and($payment->plan_id)->toBe($plan->getKey())
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->amount_kobo)->toBe(25000)
        ->and($payment->coins)->toBe(300)
        ->and($payment->reference)->toStartWith('barnee_')
        ->and($payment->gateway_reference)->toBe('fake_'.$payment->reference)
        ->and($payment->gateway_payload['checkout_url'])->toBe(route('payments.fake.checkout', $payment));

    expect(app(FakeGateway::class)->checkouts)->toHaveCount(1);
});

it('shows an error when checkout cannot start', function () {
    $user = User::factory()->create();
    $plan = Plan::factory()->create(['name' => 'Campus Starter']);

    $this->mock(PaymentGateway::class, function ($mock): void {
        $mock->shouldReceive('createCheckout')->andThrow(new RuntimeException('Gateway down.'));
    });

    $this->actingAs($user);

    Livewire::test('pages::plans')
        ->set('selectedPlanId', $plan->getKey())
        ->call('buy')
        ->assertSet('errorMessage', 'We could not start checkout. Please try again.');

    expect(Payment::query()->firstOrFail()->status)->toBe(PaymentStatus::Failed);
});
