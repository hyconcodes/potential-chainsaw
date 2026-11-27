<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use InvalidArgumentException;
use Throwable;

class BankAccountService
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /**
     * Resolve an account name and save it as the member's single bank account.
     */
    public function save(User $user, string $bankCode, string $bankName, string $accountNumber, string $currency = 'NGN'): BankAccount
    {
        $accountNumber = preg_replace('/\D/', '', $accountNumber) ?? '';

        if (strlen($accountNumber) < 10) {
            throw new InvalidArgumentException('Enter a valid 10-digit account number.');
        }

        $resolution = $this->gateway->resolveBankAccount($bankCode, $accountNumber, $currency === 'NGN' ? 'NG' : '');

        if (! $resolution->resolved || blank($resolution->accountName)) {
            throw new InvalidArgumentException($resolution->message ?? 'We could not resolve that account number.');
        }

        $account = BankAccount::query()->updateOrCreate(
            ['user_id' => $user->getKey()],
            [
                'bank_code' => $bankCode,
                'bank_name' => $bankName,
                'account_number' => $accountNumber,
                'account_name' => $resolution->accountName,
                'currency' => $currency,
                'last_resolved_at' => now(),
                'destination_id' => null,
                'destination_status' => null,
                'is_usable' => true,
            ],
        );

        $this->registerDestination($account);

        return $account->refresh();
    }

    /**
     * Register the payout destination lazily, before the first withdrawal.
     */
    public function ensureDestination(BankAccount $account): BankAccount
    {
        if ($account->hasDestination()) {
            return $account;
        }

        return $this->registerDestination($account);
    }

    public function forget(BankAccount $account): void
    {
        $account->delete();
    }

    private function registerDestination(BankAccount $account): BankAccount
    {
        try {
            $destination = $this->gateway->createPayoutDestination($account);

            $account->forceFill([
                'destination_id' => $destination->id,
                'destination_status' => $destination->status,
                'is_usable' => $destination->isUsable,
            ])->save();
        } catch (Throwable) {
            // The payout destination can be created again when it is needed.
            $account->forceFill([
                'destination_status' => 'unavailable',
                'is_usable' => false,
            ])->save();
        }

        return $account;
    }
}
