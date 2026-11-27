<?php

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletEntry;
use Livewire\Livewire;

it('denies viewing another member payment', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $payment = Payment::factory()->for($owner)->create();

    $this->actingAs($intruder)
        ->get(route('payments.return', $payment))
        ->assertForbidden();
});

it('does not credit coins just by visiting the return page', function () {
    $user = User::factory()->create();
    $payment = Payment::factory()->for($user)->create(['gateway_payload' => null]);

    $this->actingAs($user)
        ->get(route('payments.return', $payment))
        ->assertOk()
        ->assertSee('Confirming payment');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($user->wallet()->first())->toBeNull()
        ->and(WalletEntry::query()->count())->toBe(0);
});

it('credits coins when the gateway confirms the payment', function () {
    $user = User::factory()->create();
    $payment = Payment::factory()->for($user)->create([
        'coins' => 300,
        'amount_kobo' => 25000,
        'gateway_payload' => ['fake_status' => 'succeeded'],
    ]);

    $this->actingAs($user)
        ->get(route('payments.return', $payment))
        ->assertOk()
        ->assertSee('Coins added');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($user->wallet()->first()?->purchased_balance)->toBe(300);
});

it('can re-check a pending payment from the return page', function () {
    $user = User::factory()->create();
    $payment = Payment::factory()->for($user)->create([
        'coins' => 300,
        'amount_kobo' => 25000,
        'gateway_payload' => null,
    ]);

    $this->actingAs($user);

    $component = Livewire::test('pages::payments.return', ['payment' => $payment])
        ->assertSet('state', 'pending');

    $payment->forceFill([
        'gateway_payload' => ['fake_status' => 'succeeded'],
    ])->save();

    $component->call('check')
        ->assertSet('state', 'succeeded');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($user->wallet()->first()?->purchased_balance)->toBe(300);
});

it('completes a fake checkout and credits coins', function () {
    $user = User::factory()->create();
    $payment = Payment::factory()->for($user)->create([
        'coins' => 300,
        'amount_kobo' => 25000,
        'gateway_payload' => null,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::payments.fake-checkout', ['payment' => $payment])
        ->call('pay')
        ->assertRedirect(route('payments.return', $payment));

    expect($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($user->wallet()->first()?->purchased_balance)->toBe(300);
});

it('records a declined fake checkout without crediting', function () {
    $user = User::factory()->create();
    $payment = Payment::factory()->for($user)->create([
        'coins' => 300,
        'amount_kobo' => 25000,
        'gateway_payload' => null,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::payments.fake-checkout', ['payment' => $payment])
        ->call('fail')
        ->assertRedirect(route('payments.return', $payment));

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($user->wallet()->first())->toBeNull();
});
