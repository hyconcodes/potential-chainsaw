<?php

use App\Enums\WithdrawalStatus;
use App\Models\BankAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PayoutResult;
use App\Services\SettingsService;
use App\Services\WalletService;
use Livewire\Livewire;

function adminWithdrawal(int $earned = 500): array
{
    $admin = User::factory()->admin()->create();

    $member = User::factory()->onboarded()->schoolVerified()->create();

    Wallet::factory()->for($member)->withBalances(earned: $earned)->create();

    $account = BankAccount::factory()->for($member)->create();

    return [$admin, $member, $account];
}

it('opens and closes withdrawals and records the audit entry', function () {
    [$admin] = adminWithdrawal();

    $this->actingAs($admin);

    Livewire::test('pages::admin.withdrawals')
        ->assertSet('withdrawEnabled', false)
        ->set('withdrawEnabled', true);

    expect(app(SettingsService::class)->get('withdraw_enabled'))->toBeTrue();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'settings.withdrawals_toggled',
    ]);

    Livewire::test('pages::admin.withdrawals')
        ->set('withdrawEnabled', false);

    expect(app(SettingsService::class)->get('withdraw_enabled'))->toBeFalse();
});

it('lists withdrawals with member and bank details', function () {
    [$admin, $member, $account] = adminWithdrawal();

    $withdrawal = Withdrawal::factory()->for($member)->create([
        'bank_account_id' => $account->id,
        'coins' => 200,
        'net_coins' => 200,
        'amount_kobo' => 40000,
        'status' => WithdrawalStatus::Pending,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.withdrawals')
        ->assertSee($member->username)
        ->assertSee($withdrawal->reference)
        ->assertSee('200 coins')
        ->assertSee($account->bank_name);
});

it('retries a failed withdrawal with a fresh hold and marks it paid', function () {
    [$admin, $member, $account] = adminWithdrawal();

    $withdrawal = Withdrawal::factory()->for($member)->failed()->create([
        'bank_account_id' => $account->id,
        'coins' => 200,
        'net_coins' => 200,
        'amount_kobo' => 40000,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.withdrawals')
        ->call('retry', $withdrawal->id);

    $withdrawal->refresh();

    expect($withdrawal->status)->toBe(WithdrawalStatus::Paid)
        ->and($withdrawal->attempts)->toBe(1)
        ->and(app(WalletService::class)->walletFor($member)->earned_balance)->toBe(300);
});

it('checks a pending withdrawal against the gateway', function () {
    [$admin, $member, $account] = adminWithdrawal();

    $withdrawal = Withdrawal::factory()->for($member)->create([
        'bank_account_id' => $account->id,
        'coins' => 200,
        'net_coins' => 200,
        'amount_kobo' => 40000,
        'status' => WithdrawalStatus::Pending,
        'attempts' => 0,
    ]);

    app(FakeGateway::class)->queuePayoutResult(PayoutResult::pending('pay_pending_admin'));

    $this->actingAs($admin);

    Livewire::test('pages::admin.withdrawals')
        ->call('retry', $withdrawal->id);

    expect($withdrawal->fresh()->status)->toBe(WithdrawalStatus::Pending)
        ->and($withdrawal->fresh()->attempts)->toBe(1);
});

it('filters withdrawals by status', function () {
    [$admin, $member, $account] = adminWithdrawal();

    Withdrawal::factory()->for($member)->create([
        'bank_account_id' => $account->id,
        'status' => WithdrawalStatus::Pending,
    ]);

    Withdrawal::factory()->for($member)->paid()->create([
        'bank_account_id' => $account->id,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.withdrawals')
        ->set('status', WithdrawalStatus::Failed->value)
        ->assertSee('No matching withdrawals');
});

it('hides withdrawals from non-admins', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::admin.withdrawals')->assertStatus(403);
});
