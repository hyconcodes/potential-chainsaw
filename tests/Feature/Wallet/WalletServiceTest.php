<?php

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Exceptions\InsufficientCoinsException;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\WalletService;

it('creates one wallet per member and reuses it', function () {
    $user = User::factory()->create();
    $service = app(WalletService::class);

    $wallet = $service->walletFor($user);
    $again = $service->walletFor($user);

    expect($wallet->is($again))->toBeTrue()
        ->and($wallet->user_id)->toBe($user->getKey())
        ->and($wallet->slug)->toBeNull()
        ->and($wallet->purchased_balance)->toBe(0)
        ->and($wallet->earned_balance)->toBe(0)
        ->and($user->wallet()->first()?->is($wallet))->toBeTrue()
        ->and(Wallet::query()->where('user_id', $user->getKey())->count())->toBe(1);
});

it('creates a single platform wallet', function () {
    $service = app(WalletService::class);

    $first = $service->platformWallet();
    $second = $service->platformWallet();

    expect($first->is($second))->toBeTrue()
        ->and($first->isPlatform())->toBeTrue()
        ->and($first->user_id)->toBeNull()
        ->and(Wallet::query()->platform()->count())->toBe(1);
});

it('credits a bucket and records the resulting balances', function () {
    $wallet = Wallet::factory()->withBalances(purchased: 10, earned: 20)->create();
    $service = app(WalletService::class);

    $entry = $service->credit(
        $wallet,
        WalletBucket::Purchased,
        300,
        WalletEntryType::Purchase,
        'plan:1',
    );

    expect($wallet->fresh()->purchased_balance)->toBe(310)
        ->and($wallet->fresh()->earned_balance)->toBe(20)
        ->and($entry->wallet_id)->toBe($wallet->getKey())
        ->and($entry->bucket)->toBe(WalletBucket::Purchased)
        ->and($entry->amount)->toBe(300)
        ->and($entry->type)->toBe(WalletEntryType::Purchase)
        ->and($entry->idempotency_key)->toBe('plan:1')
        ->and($entry->balances_after)->toBe([
            'purchased' => 310,
            'earned' => 20,
        ]);
});

it('credits each bucket independently', function () {
    $wallet = Wallet::factory()->create();
    $service = app(WalletService::class);

    $service->credit($wallet, WalletBucket::Purchased, 100, WalletEntryType::Purchase, 'purchase:1');
    $service->credit($wallet, WalletBucket::Earned, 40, WalletEntryType::UnlockEarning, 'unlock:1');

    expect($service->balances($wallet))->toBe([
        'purchased' => 100,
        'earned' => 40,
        'total' => 140,
    ]);
});

it('spends purchased coins before earned coins and splits the ledger', function () {
    $wallet = Wallet::factory()->withBalances(purchased: 100, earned: 50)->create();
    $service = app(WalletService::class);

    $entries = $service->spend($wallet, 130, WalletEntryType::UnlockCharge, 'unlock:2');

    expect($wallet->fresh()->purchased_balance)->toBe(0)
        ->and($wallet->fresh()->earned_balance)->toBe(20)
        ->and($entries)->toHaveCount(2)
        ->and($entries[0]->bucket)->toBe(WalletBucket::Purchased)
        ->and($entries[0]->amount)->toBe(-100)
        ->and($entries[0]->idempotency_key)->toBe('unlock:2:purchased')
        ->and($entries[0]->balances_after)->toBe([
            'purchased' => 0,
            'earned' => 50,
        ])
        ->and($entries[1]->bucket)->toBe(WalletBucket::Earned)
        ->and($entries[1]->amount)->toBe(-30)
        ->and($entries[1]->idempotency_key)->toBe('unlock:2:earned')
        ->and($entries[1]->balances_after)->toBe([
            'purchased' => 0,
            'earned' => 20,
        ]);
});

it('spends only the purchased bucket when it covers the amount', function () {
    $wallet = Wallet::factory()->withBalances(purchased: 100, earned: 50)->create();
    $service = app(WalletService::class);

    $entries = $service->spend($wallet, 30, WalletEntryType::UnlockCharge, 'unlock:3');

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->bucket)->toBe(WalletBucket::Purchased)
        ->and($entries[0]->amount)->toBe(-30)
        ->and($wallet->fresh()->purchased_balance)->toBe(70)
        ->and($wallet->fresh()->earned_balance)->toBe(50);
});

it('spends from the earned bucket when there are no purchased coins', function () {
    $wallet = Wallet::factory()->withBalances(purchased: 0, earned: 50)->create();
    $service = app(WalletService::class);

    $entries = $service->spend($wallet, 30, WalletEntryType::UnlockCharge, 'unlock:6');

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->bucket)->toBe(WalletBucket::Earned)
        ->and($entries[0]->idempotency_key)->toBe('unlock:6:earned')
        ->and($wallet->fresh()->purchased_balance)->toBe(0)
        ->and($wallet->fresh()->earned_balance)->toBe(20);
});

it('refuses to overspend without changing balances or writing entries', function () {
    $wallet = Wallet::factory()->withBalances(purchased: 10, earned: 5)->create();
    $service = app(WalletService::class);

    expect(fn () => $service->spend($wallet, 16, WalletEntryType::UnlockCharge, 'unlock:4'))
        ->toThrow(InsufficientCoinsException::class);

    expect($wallet->fresh()->purchased_balance)->toBe(10)
        ->and($wallet->fresh()->earned_balance)->toBe(5)
        ->and(WalletEntry::query()->count())->toBe(0);
});

it('debits one bucket and refuses when that bucket is short', function () {
    $wallet = Wallet::factory()->withBalances(purchased: 100, earned: 20)->create();
    $service = app(WalletService::class);

    $entry = $service->debit(
        $wallet,
        WalletBucket::Earned,
        20,
        WalletEntryType::WithdrawalHold,
        'withdrawal:1',
    );

    expect($wallet->fresh()->purchased_balance)->toBe(100)
        ->and($wallet->fresh()->earned_balance)->toBe(0)
        ->and($entry->amount)->toBe(-20)
        ->and($entry->bucket)->toBe(WalletBucket::Earned);

    expect(fn () => $service->debit(
        $wallet,
        WalletBucket::Earned,
        1,
        WalletEntryType::WithdrawalHold,
        'withdrawal:2',
    ))->toThrow(InsufficientCoinsException::class);

    expect($wallet->fresh()->earned_balance)->toBe(0)
        ->and(WalletEntry::query()->count())->toBe(1);
});

it('credits once per idempotency key', function () {
    $wallet = Wallet::factory()->create();
    $service = app(WalletService::class);

    $first = $service->credit($wallet, WalletBucket::Purchased, 300, WalletEntryType::Purchase, 'top-up:42');
    $second = $service->credit($wallet, WalletBucket::Purchased, 999, WalletEntryType::Purchase, 'top-up:42');

    expect($second->is($first))->toBeTrue()
        ->and($second->amount)->toBe(300)
        ->and($wallet->fresh()->purchased_balance)->toBe(300)
        ->and(WalletEntry::query()->count())->toBe(1);
});

it('does not double charge a repeated spend', function () {
    $wallet = Wallet::factory()->withBalances(purchased: 100, earned: 50)->create();
    $service = app(WalletService::class);

    $first = $service->spend($wallet, 130, WalletEntryType::UnlockCharge, 'unlock:5');
    $second = $service->spend($wallet, 130, WalletEntryType::UnlockCharge, 'unlock:5');

    expect(collect($second)->pluck('id')->all())->toBe(collect($first)->pluck('id')->all())
        ->and($wallet->fresh()->purchased_balance)->toBe(0)
        ->and($wallet->fresh()->earned_balance)->toBe(20)
        ->and(WalletEntry::query()->count())->toBe(2);
});

it('does not double debit a repeated withdrawal', function () {
    $wallet = Wallet::factory()->withBalances(earned: 300)->create();
    $service = app(WalletService::class);

    $service->debit($wallet, WalletBucket::Earned, 250, WalletEntryType::WithdrawalHold, 'withdrawal:9');
    $service->debit($wallet, WalletBucket::Earned, 250, WalletEntryType::WithdrawalHold, 'withdrawal:9');

    expect($wallet->fresh()->earned_balance)->toBe(50)
        ->and(WalletEntry::query()->count())->toBe(1);
});

it('refuses an idempotency key already used by another wallet', function () {
    $first = Wallet::factory()->create();
    $second = Wallet::factory()->create();
    $service = app(WalletService::class);

    $service->credit($first, WalletBucket::Purchased, 10, WalletEntryType::Adjustment, 'shared-key');

    expect(fn () => $service->credit($second, WalletBucket::Purchased, 10, WalletEntryType::Adjustment, 'shared-key'))
        ->toThrow(LogicException::class);
});

it('rejects non-positive coin amounts', function (string $method) {
    $wallet = Wallet::factory()->withBalances(purchased: 50, earned: 50)->create();
    $service = app(WalletService::class);

    $call = match ($method) {
        'credit' => fn () => $service->credit($wallet, WalletBucket::Purchased, 0, WalletEntryType::Adjustment, 'invalid:credit'),
        'debit' => fn () => $service->debit($wallet, WalletBucket::Earned, -1, WalletEntryType::Adjustment, 'invalid:debit'),
        'spend' => fn () => $service->spend($wallet, 0, WalletEntryType::Adjustment, 'invalid:spend'),
    };

    expect($call)->toThrow(InvalidArgumentException::class);
})->with(['credit', 'debit', 'spend']);

it('requires a non-empty idempotency key', function () {
    $wallet = Wallet::factory()->create();
    $service = app(WalletService::class);

    expect(fn () => $service->credit($wallet, WalletBucket::Purchased, 10, WalletEntryType::Adjustment, '   '))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses to use a wallet that has not been saved', function () {
    $service = app(WalletService::class);

    expect(fn () => $service->credit(new Wallet, WalletBucket::Purchased, 10, WalletEntryType::Adjustment, 'unsaved:1'))
        ->toThrow(InvalidArgumentException::class);
});

it('keeps ledger entries immutable', function () {
    $wallet = Wallet::factory()->create();
    $service = app(WalletService::class);

    $entry = $service->credit($wallet, WalletBucket::Purchased, 100, WalletEntryType::Purchase, 'plan:7');

    expect(fn () => $entry->update(['amount' => 1]))
        ->toThrow(LogicException::class);

    expect(fn () => $entry->delete())
        ->toThrow(LogicException::class);

    expect(WalletEntry::query()->count())->toBe(1);
});

it('records the reference and counterparty wallet', function () {
    $member = User::factory()->create();
    $wallet = Wallet::factory()->create();
    $service = app(WalletService::class);
    $platform = $service->platformWallet();

    $entry = $service->credit(
        $wallet,
        WalletBucket::Earned,
        50,
        WalletEntryType::PlatformFee,
        'fee:1',
        reference: $member,
        counterparty: $platform,
        meta: ['reason' => 'unlock'],
    );

    expect($entry->reference_type)->toBe($member->getMorphClass())
        ->and($entry->reference_id)->toBe($member->getKey())
        ->and($entry->counterparty_wallet_id)->toBe($platform->getKey())
        ->and($entry->meta)->toBe(['reason' => 'unlock']);

    $service->credit($platform, WalletBucket::Earned, 10, WalletEntryType::PlatformFee, 'fee:2');

    expect($service->platformWallet()->earned_balance)->toBe(10);
});

it('keeps wallet balances equal to the ledger sum', function () {
    $wallet = Wallet::factory()->create();
    $service = app(WalletService::class);

    $service->credit($wallet, WalletBucket::Purchased, 500, WalletEntryType::Purchase, 'seed:purchased');
    $service->credit($wallet, WalletBucket::Earned, 200, WalletEntryType::UnlockEarning, 'seed:earned');
    $service->spend($wallet, 550, WalletEntryType::UnlockCharge, 'spend:1');
    $service->debit($wallet, WalletBucket::Earned, 50, WalletEntryType::WithdrawalHold, 'withdrawal:3');

    $wallet->refresh();

    $purchased = (int) WalletEntry::query()
        ->where('wallet_id', $wallet->getKey())
        ->where('bucket', WalletBucket::Purchased)
        ->sum('amount');

    $earned = (int) WalletEntry::query()
        ->where('wallet_id', $wallet->getKey())
        ->where('bucket', WalletBucket::Earned)
        ->sum('amount');

    expect($wallet->purchased_balance)->toBe(0)
        ->and($wallet->earned_balance)->toBe(100)
        ->and($purchased)->toBe($wallet->purchased_balance)
        ->and($earned)->toBe($wallet->earned_balance);
});
