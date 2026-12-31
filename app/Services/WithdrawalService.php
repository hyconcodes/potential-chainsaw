<?php

namespace App\Services;

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Enums\WithdrawalStatus;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\WithdrawalException;
use App\Models\BankAccount;
use App\Models\User;
use App\Models\Withdrawal;
use App\Notifications\WithdrawalStatusNotification;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PayoutResult;
use App\Services\Payments\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class WithdrawalService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly PaymentGateway $gateway,
        private readonly PinService $pins,
        private readonly BankAccountService $bankAccounts,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Why withdrawals are unavailable, or null when they are open.
     */
    public function unavailableReason(): ?string
    {
        if (! (bool) $this->settings->get('withdraw_enabled')) {
            return 'Withdrawals are coming soon.';
        }

        if ($this->rate() === null) {
            return 'Withdrawals are not open yet.';
        }

        return null;
    }

    public function minimumCoins(): int
    {
        return (int) $this->settings->get('withdraw_min_coins');
    }

    public function rate(): ?float
    {
        $rate = $this->settings->get('coin_to_naira_rate');

        if ($rate === null || (float) $rate <= 0) {
            return null;
        }

        return (float) $rate;
    }

    public function feeCoins(int $coins): int
    {
        return intdiv($coins * (int) $this->settings->get('withdraw_fee_percent'), 100);
    }

    /**
     * The naira amount (in kobo) a request would pay out at the current rate.
     */
    public function estimateKobo(int $coins): ?int
    {
        $rate = $this->rate();

        if ($rate === null) {
            return null;
        }

        $net = $coins - $this->feeCoins($coins);

        return $net > 0 ? (int) round($net * $rate * 100) : null;
    }

    /**
     * Hold earned coins and start the payout. The caller must have confirmed
     * the PIN, which this method verifies again.
     */
    public function request(User $user, int $coins, string $pin): Withdrawal
    {
        $reason = $this->unavailableReason();

        if ($reason !== null) {
            throw new WithdrawalException($reason);
        }

        if ((bool) $this->settings->get('campus_verification_enabled') && ! $user->isCampusVerified()) {
            throw new WithdrawalException('Verify your campus email before withdrawing.');
        }

        $account = BankAccount::query()->where('user_id', $user->getKey())->first();

        if ($account === null) {
            throw new WithdrawalException('Add a bank account before withdrawing.');
        }

        $minimum = $this->minimumCoins();

        if ($coins < $minimum) {
            throw new WithdrawalException('The smallest withdrawal is '.number_format($minimum).' coins.');
        }

        $wallet = $this->wallets->walletFor($user);
        $earned = $this->wallets->balances($wallet)['earned'];

        if ($coins > $earned) {
            throw new InsufficientCoinsException($coins, $earned, WalletBucket::Earned);
        }

        $this->pins->verify($user, $pin);

        $fee = $this->feeCoins($coins);
        $net = $coins - $fee;

        if ($net < 1) {
            throw new WithdrawalException('This amount is too small after the withdrawal fee.');
        }

        $rate = $this->rate();
        $amountKobo = $rate === null ? 0 : (int) round($net * $rate * 100);

        if ($amountKobo < 1) {
            throw new WithdrawalException('This amount is too small to pay out.');
        }

        $account = $this->bankAccounts->ensureDestination($account);

        if (! $account->hasDestination()) {
            throw new WithdrawalException('Your bank account is still being reviewed. Try again later.');
        }

        $reference = 'wd_'.Str::uuid()->toString();

        $withdrawal = DB::transaction(function () use ($user, $account, $coins, $fee, $net, $amountKobo, $reference, $wallet): Withdrawal {
            $withdrawal = Withdrawal::query()->create([
                'user_id' => $user->getKey(),
                'bank_account_id' => $account->getKey(),
                'reference' => $reference,
                'coins' => $coins,
                'fee_coins' => $fee,
                'net_coins' => $net,
                'amount_kobo' => $amountKobo,
                'status' => WithdrawalStatus::Pending,
                'attempts' => 0,
            ]);

            $this->wallets->debit(
                $wallet,
                WalletBucket::Earned,
                $coins,
                WalletEntryType::WithdrawalHold,
                'withdrawal:'.$reference.':hold',
                reference: $withdrawal,
                meta: [
                    'withdrawal_reference' => $reference,
                    'fee_coins' => $fee,
                    'net_coins' => $net,
                    'amount_kobo' => $amountKobo,
                ],
            );

            return $withdrawal;
        });

        return $this->process($withdrawal);
    }

    /**
     * Advance a pending withdrawal, or start the next attempt after a failure.
     */
    public function process(Withdrawal $withdrawal): Withdrawal
    {
        $withdrawal->refresh();

        if ($withdrawal->isPaid() || $withdrawal->isFailed()) {
            return $withdrawal;
        }

        $account = $withdrawal->bankAccount;

        if ($account === null) {
            return $this->markFailed($withdrawal, 'The saved bank account is no longer available.');
        }

        $account = $this->bankAccounts->ensureDestination($account);

        if (! $account->hasDestination()) {
            return $this->markFailed($withdrawal, 'The bank account could not be registered for payouts.');
        }

        try {
            if ($withdrawal->gateway_reference !== null) {
                $result = $this->gateway->verifyPayout($withdrawal);
            } else {
                $withdrawal->forceFill(['attempts' => $withdrawal->attempts + 1])->save();
                $result = $this->gateway->createPayout($withdrawal->refresh());
            }
        } catch (Throwable) {
            return $this->markFailed($withdrawal, 'The payout could not be started. Please try again later.');
        }

        return $this->apply($withdrawal, $result);
    }

    /**
     * Retry a failed payout (the hold is taken again) or ask the gateway for
     * the latest state of a pending one.
     */
    public function retry(Withdrawal $withdrawal): Withdrawal
    {
        $withdrawal->refresh();

        if ($withdrawal->isPaid()) {
            return $withdrawal;
        }

        if ($withdrawal->isFailed()) {
            DB::transaction(function () use ($withdrawal): void {
                $locked = Withdrawal::query()
                    ->whereKey($withdrawal->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->isFailed()) {
                    return;
                }

                $wallet = $this->wallets->walletFor($locked->user);

                $this->wallets->debit(
                    $wallet,
                    WalletBucket::Earned,
                    $locked->coins,
                    WalletEntryType::WithdrawalHold,
                    'withdrawal:'.$locked->reference.':retry:'.Str::uuid()->toString().':hold',
                    reference: $locked,
                    meta: ['retry' => true],
                );

                $locked->forceFill([
                    'status' => WithdrawalStatus::Pending,
                    'gateway_reference' => null,
                    'gateway_payload' => null,
                    'failure_reason' => null,
                    'processed_at' => null,
                ])->save();
            });

            $withdrawal->refresh();
        }

        return $this->process($withdrawal);
    }

    public function handleWebhook(WebhookEvent $event): void
    {
        if (! in_array($event->type, ['payout.paid', 'payout.failed', 'payout.reversed', 'payout.cancelled'], true)) {
            return;
        }

        $withdrawal = $this->resolveWebhook($event);

        if ($withdrawal === null) {
            return;
        }

        if ($event->type === 'payout.paid') {
            $this->markPaid($withdrawal, PayoutResult::paid($this->gatewayIdFromEvent($event), $event->payload));

            return;
        }

        $reason = data_get($event->data, 'failure_reason')
            ?? data_get($event->data, 'reason')
            ?? 'The payout did not complete.';

        $this->markFailed($withdrawal, (string) $reason, PayoutResult::failed((string) $reason, $this->gatewayIdFromEvent($event), $event->payload));
    }

    public function markPaid(Withdrawal $withdrawal, PayoutResult $result): Withdrawal
    {
        $changed = false;

        DB::transaction(function () use ($withdrawal, $result, &$changed): void {
            $locked = Withdrawal::query()
                ->whereKey($withdrawal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isPaid()) {
                return;
            }

            if ($locked->isFailed()) {
                // A late success means the hold was reversed. Take it again
                // before treating the withdrawal as paid.
                try {
                    $this->wallets->debit(
                        $this->wallets->walletFor($locked->user),
                        WalletBucket::Earned,
                        $locked->coins,
                        WalletEntryType::WithdrawalHold,
                        'withdrawal:'.$locked->reference.':late-hold',
                        reference: $locked,
                        meta: ['late_success' => true],
                    );
                } catch (Throwable) {
                    return;
                }
            }

            $locked->forceFill([
                'status' => WithdrawalStatus::Paid,
                'gateway_reference' => $result->gatewayId ?? $locked->gateway_reference,
                'gateway_payload' => array_merge($locked->gateway_payload ?? [], $result->payload),
                'failure_reason' => null,
                'processed_at' => now(),
            ])->save();

            $changed = true;

            if ($locked->fee_coins > 0) {
                $this->wallets->credit(
                    $this->wallets->platformWallet(),
                    WalletBucket::Earned,
                    $locked->fee_coins,
                    WalletEntryType::WithdrawalFee,
                    'withdrawal:'.$locked->reference.':fee',
                    reference: $locked,
                    meta: ['withdrawal_reference' => $locked->reference],
                );
            }
        });

        $withdrawal->refresh();

        if ($changed) {
            $this->notifications->send(
                $withdrawal->user,
                new WithdrawalStatusNotification(WithdrawalStatus::Paid),
            );
        }

        return $withdrawal;
    }

    public function markFailed(Withdrawal $withdrawal, string $reason, ?PayoutResult $result = null): Withdrawal
    {
        $changed = false;

        DB::transaction(function () use ($withdrawal, $reason, $result, &$changed): void {
            $locked = Withdrawal::query()
                ->whereKey($withdrawal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isPaid() || $locked->isFailed()) {
                return;
            }

            $this->wallets->credit(
                $this->wallets->walletFor($locked->user),
                WalletBucket::Earned,
                $locked->coins,
                WalletEntryType::WithdrawalReverse,
                'withdrawal:'.$locked->reference.':reverse',
                reference: $locked,
                meta: ['withdrawal_reference' => $locked->reference],
            );

            $locked->forceFill([
                'status' => WithdrawalStatus::Failed,
                'gateway_reference' => $result?->gatewayId ?? $locked->gateway_reference,
                'gateway_payload' => array_merge($locked->gateway_payload ?? [], $result?->payload ?? []),
                'failure_reason' => $reason,
                'processed_at' => now(),
            ])->save();

            $changed = true;
        });

        $withdrawal->refresh();

        if ($changed) {
            $this->notifications->send(
                $withdrawal->user,
                new WithdrawalStatusNotification(WithdrawalStatus::Failed),
            );
        }

        return $withdrawal;
    }

    private function apply(Withdrawal $withdrawal, PayoutResult $result): Withdrawal
    {
        if ($result->isPaid()) {
            return $this->markPaid($withdrawal, $result);
        }

        if ($result->isFailed()) {
            return $this->markFailed($withdrawal, $result->failureReason ?? 'The payout did not complete.', $result);
        }

        $withdrawal->forceFill([
            'status' => WithdrawalStatus::Pending,
            'gateway_reference' => $result->gatewayId ?? $withdrawal->gateway_reference,
            'gateway_payload' => array_merge($withdrawal->gateway_payload ?? [], $result->payload),
        ])->save();

        return $withdrawal->refresh();
    }

    private function resolveWebhook(WebhookEvent $event): ?Withdrawal
    {
        $reference = $event->data['reference']
            ?? $event->data['withdrawal_reference']
            ?? data_get($event->data, 'payout.reference');

        if (is_string($reference) && $reference !== '') {
            $base = preg_replace('/-r\d+$/', '', $reference);
            $withdrawal = Withdrawal::query()
                ->where('reference', $reference)
                ->orWhere('reference', $base)
                ->first();

            if ($withdrawal !== null) {
                return $withdrawal;
            }
        }

        $gatewayId = $this->gatewayIdFromEvent($event);

        if ($gatewayId !== null) {
            return Withdrawal::query()->where('gateway_reference', $gatewayId)->first();
        }

        return null;
    }

    private function gatewayIdFromEvent(WebhookEvent $event): ?string
    {
        $id = $event->data['payout_id']
            ?? $event->data['withdrawal_id']
            ?? $event->data['id']
            ?? data_get($event->data, 'payout.id');

        return is_string($id) && $id !== '' ? $id : null;
    }
}
