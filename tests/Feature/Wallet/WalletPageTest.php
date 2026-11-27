<?php

use App\Enums\WalletEntryType;
use App\Mail\OtpMail;
use App\Models\BankAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\SettingsService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Mail;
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

it('sends a transfer from the wallet page after PIN and email code', function () {
    Mail::fake();

    $sender = User::factory()->onboarded()->schoolVerified()->withPin()->create();
    Wallet::factory()->for($sender)->withBalances(purchased: 100)->create();

    $recipient = User::factory()->onboarded()->create(['username' => 'amaka']);

    $this->actingAs($sender);

    Livewire::test('pages::wallet')
        ->set('username', 'amaka')
        ->set('amount', '40')
        ->call('reviewTransfer')
        ->assertHasNoErrors()
        ->assertSet('transferStep', 'verify')
        ->set('pin', '1234')
        ->set('code', Mail::sent(OtpMail::class)->last()->code)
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
    Mail::fake();

    $sender = User::factory()->onboarded()->schoolVerified()->withPin()->create();
    Wallet::factory()->for($sender)->withBalances(purchased: 100)->create();

    $this->actingAs($sender);

    Livewire::test('pages::wallet')
        ->set('username', 'ghost')
        ->set('amount', '10')
        ->call('reviewTransfer')
        ->assertSet('transferStep', 'form')
        ->assertSee('We could not find that username.');

    Mail::assertNothingSent();
});

it('asks an unverified member to verify their school before transferring', function () {
    $user = User::factory()->onboarded()->withPin()->create();
    Wallet::factory()->for($user)->withBalances(purchased: 100)->create();

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->assertSee('Verify your school email to transfer.')
        ->assertSee('Open settings');
});

it('shows a coming soon gate while withdrawals are disabled', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::wallet')
        ->call('openWithdraw')
        ->assertSee('Withdrawals are coming soon.');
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
