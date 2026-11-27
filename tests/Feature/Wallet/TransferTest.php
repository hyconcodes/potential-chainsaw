<?php

use App\Enums\OtpPurpose;
use App\Enums\WalletEntryType;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\InvalidPinException;
use App\Exceptions\TransferException;
use App\Mail\OtpMail;
use App\Models\Block;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\OtpService;
use App\Services\SettingsService;
use App\Services\TransferService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Mail;

function transferSender(int $purchased = 100, int $earned = 50): User
{
    $sender = User::factory()->onboarded()->schoolVerified()->withPin()->create();

    Wallet::factory()->for($sender)->withBalances(purchased: $purchased, earned: $earned)->create();

    return $sender->fresh(['profile']);
}

function transferRecipient(string $username = 'amaka'): User
{
    return User::factory()->onboarded()->create(['username' => $username]);
}

function transferCode(User $sender): string
{
    app(TransferService::class)->sendCode($sender);

    return Mail::sent(OtpMail::class)->last()->code;
}

it('keeps each source bucket and charges the fee on top', function () {
    Mail::fake();

    $sender = transferSender(purchased: 100, earned: 50);
    $recipient = transferRecipient();
    $service = app(TransferService::class);

    $result = $service->transfer($sender, 'amaka', 120, '1234', transferCode($sender));

    expect($result['amount'])->toBe(120)
        ->and($result['fee'])->toBe(2)
        ->and($result['total'])->toBe(122)
        ->and($result['id'])->not->toBe('');

    $sender->refresh();
    $recipient->refresh();

    expect($sender->wallet->purchased_balance)->toBe(0)
        ->and($sender->wallet->earned_balance)->toBe(28)
        ->and(app(WalletService::class)->walletFor($recipient)->purchased_balance)->toBe(100)
        ->and(app(WalletService::class)->walletFor($recipient)->earned_balance)->toBe(20)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(2);

    $outgoing = WalletEntry::query()->where('type', WalletEntryType::TransferOut)->get();
    $incoming = WalletEntry::query()->where('type', WalletEntryType::TransferIn)->get();

    expect($outgoing)->toHaveCount(2)
        ->and($outgoing->sum(fn (WalletEntry $entry): int => abs($entry->amount)))->toBe(120)
        ->and($incoming)->toHaveCount(2)
        ->and($incoming->sum('amount'))->toBe(120);
});

it('lands all transferred coins in earned when bucket preservation is off', function () {
    Mail::fake();

    app(SettingsService::class)->set('transfer_keeps_bucket', false);

    $sender = transferSender(purchased: 100, earned: 50);
    $recipient = transferRecipient();

    app(TransferService::class)->transfer($sender, 'amaka', 100, '1234', transferCode($sender));

    $recipientWallet = app(WalletService::class)->walletFor($recipient);

    expect($recipientWallet->purchased_balance)->toBe(0)
        ->and($recipientWallet->earned_balance)->toBe(100);
});

it('requires a verified school email before sending', function () {
    Mail::fake();

    $sender = User::factory()->onboarded()->withPin()->create();
    Wallet::factory()->for($sender)->withBalances(purchased: 100)->create();
    $recipient = transferRecipient();

    expect(fn () => app(TransferService::class)->sendCode($sender))
        ->toThrow(TransferException::class)
        ->and(fn () => app(TransferService::class)->quote($sender, $recipient, 10))
        ->toThrow(TransferException::class);

    Mail::assertNothingSent();
});

it('requires a PIN before sending a code', function () {
    Mail::fake();

    $sender = User::factory()->onboarded()->schoolVerified()->create();
    Wallet::factory()->for($sender)->withBalances(purchased: 100)->create();

    expect(fn () => app(TransferService::class)->sendCode($sender))
        ->toThrow(TransferException::class);

    Mail::assertNothingSent();
});

it('rejects a transfer above the maximum amount', function () {
    Mail::fake();

    $sender = transferSender(purchased: 1000, earned: 1000);
    $recipient = transferRecipient();

    expect(fn () => app(TransferService::class)->quote($sender, $recipient, 501))
        ->toThrow(TransferException::class);

    expect(WalletEntry::query()->count())->toBe(0);
});

it('rejects unknown, blocked and self recipients', function () {
    $sender = transferSender();
    $service = app(TransferService::class);

    expect(fn () => $service->recipient($sender, 'ghost'))
        ->toThrow(TransferException::class);

    expect(fn () => $service->recipient($sender, $sender->username))
        ->toThrow(TransferException::class);

    $blocked = transferRecipient('blocked_user');
    Block::factory()->create(['blocker_id' => $blocked->id, 'blocked_id' => $sender->id]);

    expect(fn () => $service->recipient($sender, 'blocked_user'))
        ->toThrow(TransferException::class);
});

it('rejects the wrong PIN without consuming the email code', function () {
    Mail::fake();

    $sender = transferSender();
    transferRecipient();
    $service = app(TransferService::class);
    $code = transferCode($sender);

    expect(fn () => $service->transfer($sender, 'amaka', 10, '0000', $code))
        ->toThrow(InvalidPinException::class);

    expect($sender->fresh()->pin_failed_attempts)->toBe(1)
        ->and(WalletEntry::query()->count())->toBe(0);

    // The code still works with the right PIN.
    $service->transfer($sender->fresh(), 'amaka', 10, '1234', $code);

    expect(WalletEntry::query()->where('type', WalletEntryType::TransferIn)->count())->toBe(1);
});

it('rejects a wrong email code', function () {
    Mail::fake();

    $sender = transferSender();
    transferRecipient();
    transferCode($sender);

    expect(fn () => app(TransferService::class)->transfer($sender, 'amaka', 10, '1234', '000000'))
        ->toThrow(TransferException::class);

    expect(WalletEntry::query()->count())->toBe(0);
});

it('rolls everything back when the sender cannot cover the amount and fee', function () {
    Mail::fake();

    $sender = transferSender(purchased: 50, earned: 50);
    $recipient = transferRecipient();

    expect(fn () => app(TransferService::class)->quote($sender, $recipient, 100))
        ->toThrow(InsufficientCoinsException::class);

    expect(WalletEntry::query()->count())->toBe(0)
        ->and(app(WalletService::class)->walletFor($recipient)->total())->toBe(0);
});

it('enforces the daily transfer limit', function () {
    Mail::fake();

    app(SettingsService::class)->set('transfer_daily_limit', 100);

    $sender = transferSender(purchased: 500, earned: 0);
    transferRecipient();
    $service = app(TransferService::class);

    $service->transfer($sender, 'amaka', 60, '1234', transferCode($sender));

    $this->travel(61)->seconds();

    expect(fn () => $service->transfer($sender->fresh(), 'amaka', 60, '1234', transferCode($sender->fresh())))
        ->toThrow(TransferException::class);

    expect($service->sentToday($sender->fresh()))->toBe(60);
});

it('sends the transfer code to the account email', function () {
    Mail::fake();

    $sender = transferSender();

    transferCode($sender);

    Mail::assertSent(OtpMail::class, function (OtpMail $mail) use ($sender): bool {
        return $mail->hasTo($sender->email)
            && $mail->purpose === OtpPurpose::Transfer;
    });

    expect(app(OtpService::class)->resendAvailableIn($sender->email, OtpPurpose::Transfer))->toBeGreaterThan(0);
});
