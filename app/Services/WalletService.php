<?php

namespace App\Services;

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Exceptions\InsufficientCoinsException;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use OverflowException;

class WalletService
{
    /**
     * The wallet owned by a member, created on first use.
     */
    public function walletFor(User $user): Wallet
    {
        $existing = Wallet::query()
            ->where('user_id', $user->getKey())
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return Wallet::query()->create([
                'user_id' => $user->getKey(),
                'slug' => null,
                'purchased_balance' => 0,
                'earned_balance' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return Wallet::query()
                ->where('user_id', $user->getKey())
                ->firstOrFail();
        }
    }

    /**
     * The platform's system wallet that receives admin fees.
     */
    public function platformWallet(): Wallet
    {
        $existing = Wallet::query()->platform()->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return Wallet::query()->create([
                'user_id' => null,
                'slug' => Wallet::PLATFORM_SLUG,
                'purchased_balance' => 0,
                'earned_balance' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return Wallet::query()->platform()->firstOrFail();
        }
    }

    /**
     * Read a wallet's current balances.
     *
     * @return array{purchased: int, earned: int, total: int}
     */
    public function balances(Wallet $wallet): array
    {
        $wallet->refresh();

        return [
            'purchased' => $wallet->purchased_balance,
            'earned' => $wallet->earned_balance,
            'total' => $wallet->total(),
        ];
    }

    /**
     * Add coins to one bucket and append a ledger entry.
     *
     * @param  array<string, mixed>  $meta
     */
    public function credit(
        Wallet $wallet,
        WalletBucket $bucket,
        int $amount,
        WalletEntryType $type,
        string $idempotencyKey,
        ?Model $reference = null,
        ?Wallet $counterparty = null,
        array $meta = [],
    ): WalletEntry {
        $this->assertPositiveAmount($amount);
        $this->assertIdempotencyKey($idempotencyKey);

        $entry = DB::transaction(function () use ($wallet, $bucket, $amount, $type, $idempotencyKey, $reference, $counterparty, $meta): WalletEntry {
            $locked = $this->lock($wallet);

            if ($existing = $this->existingEntry($locked, $idempotencyKey)) {
                return $existing;
            }

            $column = $bucket->column();
            $locked->{$column} = $this->nextBalance($locked->balance($bucket), $amount);
            $locked->save();

            return $this->record($locked, $bucket, $amount, $type, $idempotencyKey, $reference, $counterparty, $meta);
        });

        $wallet->refresh();

        return $entry;
    }

    /**
     * Remove coins from one bucket and append a ledger entry.
     *
     * @param  array<string, mixed>  $meta
     */
    public function debit(
        Wallet $wallet,
        WalletBucket $bucket,
        int $amount,
        WalletEntryType $type,
        string $idempotencyKey,
        ?Model $reference = null,
        ?Wallet $counterparty = null,
        array $meta = [],
    ): WalletEntry {
        $this->assertPositiveAmount($amount);
        $this->assertIdempotencyKey($idempotencyKey);

        $entry = DB::transaction(function () use ($wallet, $bucket, $amount, $type, $idempotencyKey, $reference, $counterparty, $meta): WalletEntry {
            $locked = $this->lock($wallet);

            if ($existing = $this->existingEntry($locked, $idempotencyKey)) {
                return $existing;
            }

            $available = $locked->balance($bucket);

            if ($available < $amount) {
                throw new InsufficientCoinsException($amount, $available, $bucket);
            }

            $column = $bucket->column();
            $locked->{$column} = $available - $amount;
            $locked->save();

            return $this->record($locked, $bucket, -$amount, $type, $idempotencyKey, $reference, $counterparty, $meta);
        });

        $wallet->refresh();

        return $entry;
    }

    /**
     * Spend coins, drawing from the purchased bucket before the earned bucket.
     *
     * When an operation spans both buckets, one ledger entry is written per
     * bucket, each with a derived idempotency key.
     *
     * @param  array<string, mixed>  $meta
     * @return array<int, WalletEntry>
     */
    public function spend(
        Wallet $wallet,
        int $amount,
        WalletEntryType $type,
        string $idempotencyKey,
        ?Model $reference = null,
        ?Wallet $counterparty = null,
        array $meta = [],
    ): array {
        $this->assertPositiveAmount($amount);
        $this->assertIdempotencyKey($idempotencyKey);

        $entries = DB::transaction(function () use ($wallet, $amount, $type, $idempotencyKey, $reference, $counterparty, $meta): array {
            $locked = $this->lock($wallet);

            $keys = [
                $this->spendKey($idempotencyKey, WalletBucket::Purchased),
                $this->spendKey($idempotencyKey, WalletBucket::Earned),
            ];

            $existing = WalletEntry::query()
                ->whereIn('idempotency_key', $keys)
                ->orderBy('id')
                ->get();

            if ($existing->isNotEmpty()) {
                foreach ($existing as $entry) {
                    $this->assertBelongsToWallet($entry, $locked);
                }

                return $existing->all();
            }

            $available = $locked->purchased_balance + $locked->earned_balance;

            if ($available < $amount) {
                throw new InsufficientCoinsException($amount, $available);
            }

            $remaining = $amount;
            $recorded = [];

            foreach ([WalletBucket::Purchased, WalletBucket::Earned] as $bucket) {
                if ($remaining === 0) {
                    break;
                }

                $from = min($locked->balance($bucket), $remaining);

                if ($from === 0) {
                    continue;
                }

                $column = $bucket->column();
                $locked->{$column} = $locked->{$column} - $from;
                $remaining -= $from;

                $recorded[] = $this->record(
                    $locked,
                    $bucket,
                    -$from,
                    $type,
                    $this->spendKey($idempotencyKey, $bucket),
                    $reference,
                    $counterparty,
                    $meta,
                );
            }

            $locked->save();

            return $recorded;
        });

        $wallet->refresh();

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function record(
        Wallet $wallet,
        WalletBucket $bucket,
        int $amount,
        WalletEntryType $type,
        string $idempotencyKey,
        ?Model $reference,
        ?Wallet $counterparty,
        array $meta,
    ): WalletEntry {
        return $wallet->entries()->create([
            'bucket' => $bucket,
            'amount' => $amount,
            'type' => $type,
            'counterparty_wallet_id' => $counterparty?->getKey(),
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'idempotency_key' => $idempotencyKey,
            'balances_after' => [
                'purchased' => $wallet->purchased_balance,
                'earned' => $wallet->earned_balance,
            ],
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    private function lock(Wallet $wallet): Wallet
    {
        if (! $wallet->exists) {
            throw new InvalidArgumentException('The wallet must be saved before it can be used.');
        }

        return Wallet::query()
            ->whereKey($wallet->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function existingEntry(Wallet $wallet, string $idempotencyKey): ?WalletEntry
    {
        $entry = WalletEntry::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($entry !== null) {
            $this->assertBelongsToWallet($entry, $wallet);
        }

        return $entry;
    }

    private function assertBelongsToWallet(WalletEntry $entry, Wallet $wallet): void
    {
        if ($entry->wallet_id !== $wallet->getKey()) {
            throw new LogicException("Idempotency key [{$entry->idempotency_key}] belongs to another wallet.");
        }
    }

    private function spendKey(string $idempotencyKey, WalletBucket $bucket): string
    {
        return $idempotencyKey.':'.$bucket->value;
    }

    private function nextBalance(int $current, int $amount): int
    {
        $next = $current + $amount;

        if (! is_int($next) || $next < 0) {
            throw new OverflowException('Wallet balance overflow.');
        }

        return $next;
    }

    private function assertPositiveAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Coin amounts must be greater than zero.');
        }
    }

    private function assertIdempotencyKey(string $idempotencyKey): void
    {
        if (trim($idempotencyKey) === '') {
            throw new InvalidArgumentException('An idempotency key is required.');
        }

        if (mb_strlen($idempotencyKey) > 191) {
            throw new InvalidArgumentException('Idempotency keys cannot exceed 191 characters.');
        }
    }
}
