<?php

use App\Enums\WalletEntryType;
use App\Enums\WithdrawalStatus;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\InvalidPinException;
use App\Exceptions\WithdrawalException;
use App\Models\BankAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Models\Withdrawal;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PayoutResult;
use App\Services\Payments\WebhookEvent;
use App\Services\SettingsService;
use App\Services\WalletService;
use App\Services\WithdrawalService;

function withdrawalUser(int $earned = 500, int $purchased = 0): User
{
    $user = User::factory()->onboarded()->schoolVerified()->withPin()->create();

    Wallet::factory()->for($user)->withBalances(purchased: $purchased, earned: $earned)->create();
    BankAccount::factory()->for($user)->create();

    return $user->fresh(['bankAccount']);
}

function openWithdrawals(float $rate = 2.0): void
{
    app(SettingsService::class)->setMany([
        'withdraw_enabled' => true,
        'coin_to_naira_rate' => $rate,
        'withdraw_min_coins' => 200,
        'withdraw_fee_percent' => 0,
    ]);
}

it('holds earned coins and marks a successful payout paid', function () {
    openWithdrawals(rate: 1.5);

    $user = withdrawalUser(earned: 500);
    $withdrawal = app(WithdrawalService::class)->request($user, 200, '1234');

    expect($withdrawal->status)->toBe(WithdrawalStatus::Paid)
        ->and($withdrawal->coins)->toBe(200)
        ->and($withdrawal->fee_coins)->toBe(0)
        ->and($withdrawal->net_coins)->toBe(200)
        ->and($withdrawal->amount_kobo)->toBe(30000)
        ->and($withdrawal->gateway_reference)->not->toBeNull()
        ->and($withdrawal->processed_at)->not->toBeNull();

    expect(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(300)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(0);

    $hold = WalletEntry::query()->where('type', WalletEntryType::WithdrawalHold)->first();

    expect($hold)->not->toBeNull()
        ->and($hold->amount)->toBe(-200)
        ->and($hold->reference_id)->toBe($withdrawal->id);
});

it('takes the withdrawal fee and pays out the net amount', function () {
    openWithdrawals(rate: 1.5);

    app(SettingsService::class)->set('withdraw_fee_percent', 5);

    $user = withdrawalUser(earned: 500);
    $withdrawal = app(WithdrawalService::class)->request($user, 200, '1234');

    expect($withdrawal->fee_coins)->toBe(10)
        ->and($withdrawal->net_coins)->toBe(190)
        ->and($withdrawal->amount_kobo)->toBe(28500);

    expect(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(300)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(10);

    expect(WalletEntry::query()->where('type', WalletEntryType::WithdrawalFee)->count())->toBe(1);
});

it('reverses the hold when the payout fails', function () {
    openWithdrawals();

    app(FakeGateway::class)->queuePayoutResult(PayoutResult::failed('Bank rejected the payout.'));

    $user = withdrawalUser(earned: 500);
    $withdrawal = app(WithdrawalService::class)->request($user, 200, '1234');

    expect($withdrawal->status)->toBe(WithdrawalStatus::Failed)
        ->and($withdrawal->failure_reason)->toBe('Bank rejected the payout.');

    expect(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(500)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(0);

    expect(WalletEntry::query()->where('type', WalletEntryType::WithdrawalHold)->count())->toBe(1)
        ->and(WalletEntry::query()->where('type', WalletEntryType::WithdrawalReverse)->first()->amount)->toBe(200);
});

it('keeps the hold while the payout is pending and settles it by webhook', function () {
    openWithdrawals(rate: 2);

    app(FakeGateway::class)->queuePayoutResult(PayoutResult::pending('pay_pending_1'));

    $user = withdrawalUser(earned: 500);
    $withdrawal = app(WithdrawalService::class)->request($user, 200, '1234');

    expect($withdrawal->status)->toBe(WithdrawalStatus::Pending)
        ->and($withdrawal->gateway_reference)->toBe('pay_pending_1');

    expect(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(300);

    app(WithdrawalService::class)->handleWebhook(new WebhookEvent(
        id: 'evt_paid',
        type: 'payout.paid',
        data: [
            'id' => 'pay_pending_1',
            'reference' => $withdrawal->payoutReference(),
            'amount' => '400.00',
        ],
    ));

    $withdrawal->refresh();

    expect($withdrawal->status)->toBe(WithdrawalStatus::Paid)
        ->and($withdrawal->processed_at)->not->toBeNull()
        ->and(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(300);
});

it('reverses a pending hold when a payout failure webhook arrives', function () {
    openWithdrawals();

    app(FakeGateway::class)->queuePayoutResult(PayoutResult::pending('pay_pending_2'));

    $user = withdrawalUser(earned: 500);
    $withdrawal = app(WithdrawalService::class)->request($user, 200, '1234');

    app(WithdrawalService::class)->handleWebhook(new WebhookEvent(
        id: 'evt_failed',
        type: 'payout.failed',
        data: [
            'id' => 'pay_pending_2',
            'reference' => $withdrawal->payoutReference(),
            'failure_reason' => 'Account name mismatch.',
        ],
    ));

    $withdrawal->refresh();

    expect($withdrawal->status)->toBe(WithdrawalStatus::Failed)
        ->and($withdrawal->failure_reason)->toBe('Account name mismatch.')
        ->and(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(500);
});

it('retries a failed withdrawal with a fresh hold', function () {
    openWithdrawals();

    $gateway = app(FakeGateway::class);
    $gateway->queuePayoutResult(PayoutResult::failed('Temporary bank error.'));

    $user = withdrawalUser(earned: 500);
    $withdrawal = app(WithdrawalService::class)->request($user, 200, '1234');

    expect($withdrawal->status)->toBe(WithdrawalStatus::Failed)
        ->and(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(500);

    $gateway->queuePayoutResult(PayoutResult::paid('pay_retry_1'));

    $retried = app(WithdrawalService::class)->retry($withdrawal->fresh());

    expect($retried->status)->toBe(WithdrawalStatus::Paid)
        ->and($retried->attempts)->toBe(2)
        ->and($retried->gateway_reference)->toBe('pay_retry_1')
        ->and(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(300);

    expect(WalletEntry::query()->where('type', WalletEntryType::WithdrawalReverse)->count())->toBe(1);
});

it('refuses withdrawals while the admin flag is off', function () {
    $user = withdrawalUser();

    expect(fn () => app(WithdrawalService::class)->request($user, 200, '1234'))
        ->toThrow(WithdrawalException::class)
        ->and(Withdrawal::query()->count())->toBe(0);
});

it('refuses withdrawals until a coin-to-naira rate is set', function () {
    app(SettingsService::class)->set('withdraw_enabled', true);

    $user = withdrawalUser();

    expect(fn () => app(WithdrawalService::class)->request($user, 200, '1234'))
        ->toThrow(WithdrawalException::class);

    expect(Withdrawal::query()->count())->toBe(0);
});

it('requires campus verification while enabled and a saved bank account', function () {
    openWithdrawals();
    app(SettingsService::class)->set('campus_verification_enabled', true);

    $unverified = User::factory()->onboarded()->withPin()->create();
    Wallet::factory()->for($unverified)->withBalances(earned: 500)->create();
    BankAccount::factory()->for($unverified)->create();

    expect(fn () => app(WithdrawalService::class)->request($unverified->fresh(), 200, '1234'))
        ->toThrow(WithdrawalException::class);

    $noBank = User::factory()->onboarded()->schoolVerified()->withPin()->create();
    Wallet::factory()->for($noBank)->withBalances(earned: 500)->create();

    expect(fn () => app(WithdrawalService::class)->request($noBank->fresh(), 200, '1234'))
        ->toThrow(WithdrawalException::class);
});

it('enforces the minimum and the earned balance', function () {
    openWithdrawals();

    $user = withdrawalUser(earned: 500);

    expect(fn () => app(WithdrawalService::class)->request($user, 199, '1234'))
        ->toThrow(WithdrawalException::class);

    expect(fn () => app(WithdrawalService::class)->request($user, 501, '1234'))
        ->toThrow(InsufficientCoinsException::class);

    expect(Withdrawal::query()->count())->toBe(0);
});

it('does not hold coins when the PIN is wrong', function () {
    openWithdrawals();

    $user = withdrawalUser(earned: 500);

    expect(fn () => app(WithdrawalService::class)->request($user, 200, '0000'))
        ->toThrow(InvalidPinException::class);

    expect(Withdrawal::query()->count())->toBe(0)
        ->and(WalletEntry::query()->count())->toBe(0)
        ->and(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(500);
});
