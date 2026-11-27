<?php

namespace App\Services;

use App\Exceptions\InvalidPinException;
use App\Exceptions\PinLockedException;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class PinService
{
    public const MAX_ATTEMPTS = 5;

    public const LOCKOUT_MINUTES = 15;

    public function hasPin(User $user): bool
    {
        return $user->hasPin();
    }

    /**
     * Store a new four-digit PIN. The model hashes the value on assignment.
     */
    public function setPin(User $user, string $pin): void
    {
        $this->assertFormat($pin);

        $user->forceFill([
            'pin_hash' => $pin,
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ])->save();
    }

    public function changePin(User $user, string $currentPin, string $newPin): void
    {
        $this->verify($user, $currentPin);
        $this->setPin($user, $newPin);
    }

    /**
     * Confirm a PIN, counting failures and locking after too many.
     *
     * @throws InvalidPinException
     * @throws PinLockedException
     */
    public function verify(User $user, string $pin): void
    {
        if (! $user->hasPin()) {
            throw new InvalidArgumentException('Set a 4-digit PIN in Settings first.');
        }

        $this->clearExpiredLock($user);

        if ($user->pin_locked_until !== null) {
            throw new PinLockedException((int) ceil(now()->diffInSeconds($user->pin_locked_until, false)));
        }

        if (Hash::check(trim($pin), (string) $user->pin_hash)) {
            if ($user->pin_failed_attempts !== 0) {
                $user->forceFill(['pin_failed_attempts' => 0])->save();
            }

            return;
        }

        $attempts = $user->pin_failed_attempts + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            $user->forceFill([
                'pin_failed_attempts' => self::MAX_ATTEMPTS,
                'pin_locked_until' => now()->addMinutes(self::LOCKOUT_MINUTES),
            ])->save();

            throw new InvalidPinException(0);
        }

        $user->forceFill(['pin_failed_attempts' => $attempts])->save();

        throw new InvalidPinException(self::MAX_ATTEMPTS - $attempts);
    }

    public function lockedUntil(User $user): ?Carbon
    {
        $this->clearExpiredLock($user);

        return $user->pin_locked_until;
    }

    private function clearExpiredLock(User $user): void
    {
        if ($user->pin_locked_until === null || $user->pin_locked_until->isFuture()) {
            return;
        }

        $user->forceFill([
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ])->save();
    }

    private function assertFormat(string $pin): void
    {
        if (! preg_match('/^\d{4}$/', $pin)) {
            throw new InvalidArgumentException('Your PIN must be exactly four digits.');
        }
    }
}
