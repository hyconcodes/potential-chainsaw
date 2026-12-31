<?php

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Models\BankAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\SettingsService;
use App\Services\WalletService;
use Livewire\Livewire;

it('shows the wallet balances and history', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->for($user)->withBalances(purchased: 40, earned: 12)->create();

    WalletEntry::factory()->for($wallet)->create([
        'type' => WalletEntryType::TransferIn,
        'amount' => 30,
        'balances_after' => ['purchased' => 40, 'earned' => 12],
    ]);

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->assertSee('Wallet')
        ->assertSee('52')
        ->assertSee('Purchased 40')
        ->assertSee('Earned 12')
        ->assertSee('Transfer in')
        ->assertSee('30');
});

it('shows an empty history state', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->assertSee('No coin movements yet')
        ->assertSee('Get coins');
});

it('sends a transfer from the wallet page with only the PIN', function () {
    $sender = User::factory()->onboarded()->schoolVerified()->withPin()->create();
    Wallet::factory()->for($sender)->withBalances(purchased: 100)->create();

    $recipient = User::factory()->onboarded()->create(['username' => 'amaka']);

    $this->actingAs($sender);

    Livewire::test('pages::wallet')
        ->set('username', 'amaka')
        ->set('amount', '40')
        ->call('reviewTransfer')
        ->assertHasNoErrors()
        ->assertSet('transferStep', 'confirm')
        ->set('pin', '1234')
        ->call('transfer')
        ->assertHasNoErrors()
        ->assertSet('transferStep', 'done')
        ->assertSet('sentTo', 'amaka')
        ->assertSet('sentAmount', 40)
        ->assertSee('Coins sent');

    $recipientWallet = app(WalletService::class)->walletFor($recipient);

    expect($recipientWallet->purchased_balance)->toBe(40)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(0);
});

it('shows the transfer error when the recipient is unknown', function () {
    $sender = User::factory()->onboarded()->schoolVerified()->withPin()->create();
    Wallet::factory()->for($sender)->withBalances(purchased: 100)->create();

    $this->actingAs($sender);

    Livewire::test('pages::wallet')
        ->set('username', 'ghost')
        ->set('amount', '10')
        ->call('reviewTransfer')
        ->assertSet('transferStep', 'form')
        ->assertSee('We could not find that username.');
});

it('lets a member with a PIN transfer without campus verification', function () {
    $user = User::factory()->onboarded()->withPin()->create();
    Wallet::factory()->for($user)->withBalances(purchased: 100)->create();

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->assertDontSee('Verify your school email to transfer.')
        ->call('openTransfer')
        ->assertDispatched('open-sheet', name: 'transfer');
});

it('hides withdrawals completely while they are disabled', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->assertDontSee('Withdraw')
        ->assertDontSee('withdrawable')
        ->call('openWithdraw')
        ->assertNotDispatched('open-sheet');
});

it('shows the withdrawal gate when no coin rate is set', function () {
    app(SettingsService::class)->set('withdraw_enabled', true);

    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->call('openWithdraw')
        ->assertSee('Withdrawals are not open yet.');
});

it('withdraws earned coins from the wallet page', function () {
    app(SettingsService::class)->setMany([
        'withdraw_enabled' => true,
        'coin_to_naira_rate' => 1.5,
        'withdraw_min_coins' => 200,
        'withdraw_fee_percent' => 0,
    ]);

    $user = User::factory()->onboarded()->schoolVerified()->withPin()->create();
    Wallet::factory()->for($user)->withBalances(earned: 500)->create();
    BankAccount::factory()->for($user)->create();

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->call('openWithdraw')
        ->set('withdrawAmount', '200')
        ->set('withdrawPin', '1234')
        ->call('withdraw')
        ->assertHasNoErrors()
        ->assertSet('withdrawStep', 'done')
        ->assertSee('Withdrawal started');

    expect(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(300);
});

it('shows a withdrawal error for a wrong PIN without holding coins', function () {
    app(SettingsService::class)->setMany([
        'withdraw_enabled' => true,
        'coin_to_naira_rate' => 1.5,
        'withdraw_min_coins' => 200,
    ]);

    $user = User::factory()->onboarded()->schoolVerified()->withPin()->create();
    Wallet::factory()->for($user)->withBalances(earned: 500)->create();
    BankAccount::factory()->for($user)->create();

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->call('openWithdraw')
        ->set('withdrawAmount', '200')
        ->set('withdrawPin', '0000')
        ->call('withdraw')
        ->assertSet('withdrawStep', 'form')
        ->assertSee('That PIN is not correct.');

    expect(app(WalletService::class)->walletFor($user)->earned_balance)->toBe(500);
});

it('hides withdrawal history while withdrawals are off', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->for($user)->withBalances(earned: 500)->create();

    WalletEntry::factory()->for($wallet)->create([
        'type' => WalletEntryType::WithdrawalHold,
        'bucket' => WalletBucket::Earned,
        'amount' => -200,
        'balances_after' => ['purchased' => 0, 'earned' => 300],
    ]);

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->assertDontSee('Withdrawal')
        ->assertDontSee('withdrawable');

    app(SettingsService::class)->set('withdraw_enabled', true);

    Livewire::test('pages::wallet')
        ->assertSee('Withdrawal')
        ->assertSee('withdrawable');
});
