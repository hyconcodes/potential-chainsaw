<?php

namespace App\Services;

use App\Enums\OtpPurpose;
use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\TransferException;
use App\Models\User;
use App\Models\WalletEntry;
use App\Notifications\TransferReceivedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransferService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly PinService $pins,
        private readonly OtpService $otp,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Find the recipient and apply the pair rules before showing a preview.
     */
    public function recipient(User $sender, string $username): User
    {
        $username = mb_strtolower(ltrim(trim($username), '@'));

        if ($username === '') {
            throw new TransferException('Enter the username you want to send coins to.');
        }

        $recipient = User::query()->where('username', $username)->first();

        if ($recipient === null) {
            throw new TransferException('We could not find that username.');
        }

        if ($recipient->is($sender)) {
            throw new TransferException('You cannot send coins to yourself.');
        }

        if ($sender->isBlockedWith($recipient)) {
            throw new TransferException('You cannot send coins to this member.');
        }

        if (! $recipient->isOnboarded()) {
            throw new TransferException('This member has not finished setting up their profile.');
        }

        return $recipient;
    }

    /**
     * Validate the amount and work out the fee paid on top by the sender.
     *
     * @return array{amount: int, fee: int, total: int}
     */
    public function quote(User $sender, User $recipient, int $amount): array
    {
        $this->assertSchoolVerified($sender);
        $this->assertRecipient($sender, $recipient);

        if ($amount < 1) {
            throw new TransferException('Enter an amount of at least 1 coin.');
        }

        $maximum = (int) $this->settings->get('transfer_max_amount');

        if ($maximum < 1) {
            throw new TransferException('Transfers are turned off right now.');
        }

        if ($amount > $maximum) {
            throw new TransferException('The largest single transfer is '.number_format($maximum).' coins.');
        }

        $this->assertWithinDailyLimit($sender, $amount);

        $fee = intdiv($amount * (int) $this->settings->get('transfer_fee_percent'), 100);
        $total = $amount + $fee;

        $wallet = $this->wallets->walletFor($sender);
        $available = $this->wallets->balances($wallet)['total'];

        if ($available < $total) {
            throw new InsufficientCoinsException($total, $available);
        }

        return [
            'amount' => $amount,
            'fee' => $fee,
            'total' => $total,
        ];
    }

    /**
     * Send the confirmation code to the sender's account email.
     *
     * @return int Seconds until a resend is allowed. Zero means it was sent.
     */
    public function sendCode(User $sender): int
    {
        $this->assertSchoolVerified($sender);

        if (! $sender->hasPin()) {
            throw new TransferException('Set a 4-digit PIN in Settings before sending coins.');
        }

        return $this->otp->send($sender->email, OtpPurpose::Transfer);
    }

    /**
     * Move coins, keeping each source bucket when the setting asks for it.
     *
     * @return array{
     *     id: string,
     *     amount: int,
     *     fee: int,
     *     total: int,
     *     recipient: User,
     *     outgoing: array<int, WalletEntry>,
     *     incoming: array<int, WalletEntry>
     * }
     */
    public function transfer(User $sender, string $recipientUsername, int $amount, string $pin, string $code): array
    {
        $recipient = $this->recipient($sender, $recipientUsername);
        $quote = $this->quote($sender, $recipient, $amount);

        $this->pins->verify($sender, $pin);

        if (! $this->otp->verify($sender->email, $code, OtpPurpose::Transfer)) {
            throw new TransferException('That code is not valid or has expired.');
        }

        $senderWallet = $this->wallets->walletFor($sender);
        $recipientWallet = $this->wallets->walletFor($recipient);
        $platformWallet = $this->wallets->platformWallet();

        $keepsBucket = (bool) $this->settings->get('transfer_keeps_bucket');
        $transferId = (string) Str::uuid();

        $meta = [
            'transfer_id' => $transferId,
            'from_username' => $sender->username,
            'to_username' => $recipient->username,
            'amount' => $quote['amount'],
            'fee' => $quote['fee'],
        ];

        [$outgoing, $incoming] = DB::transaction(function () use (
            $sender,
            $recipient,
            $senderWallet,
            $recipientWallet,
            $platformWallet,
            $keepsBucket,
            $transferId,
            $quote,
            $meta,
        ): array {
            $outgoing = $this->wallets->spend(
                $senderWallet,
                $quote['amount'],
                WalletEntryType::TransferOut,
                'transfer:'.$transferId.':out',
                reference: $recipient,
                counterparty: $recipientWallet,
                meta: $meta,
            );

            if ($quote['fee'] > 0) {
                $feeEntries = $this->wallets->spend(
                    $senderWallet,
                    $quote['fee'],
                    WalletEntryType::TransferFee,
                    'transfer:'.$transferId.':fee',
                    reference: $recipient,
                    counterparty: $platformWallet,
                    meta: $meta,
                );

                foreach ($feeEntries as $entry) {
                    $this->wallets->credit(
                        $platformWallet,
                        WalletBucket::Earned,
                        abs($entry->amount),
                        WalletEntryType::TransferFee,
                        'transfer:'.$transferId.':platform:'.$entry->bucket->value,
                        reference: $recipient,
                        counterparty: $senderWallet,
                        meta: $meta,
                    );
                }
            }

            $incoming = [];

            foreach ($outgoing as $entry) {
                $bucket = $keepsBucket ? $entry->bucket : WalletBucket::Earned;

                $incoming[] = $this->wallets->credit(
                    $recipientWallet,
                    $bucket,
                    abs($entry->amount),
                    WalletEntryType::TransferIn,
                    'transfer:'.$transferId.':in:'.$entry->bucket->value,
                    reference: $sender,
                    counterparty: $senderWallet,
                    meta: $meta,
                );
            }

            return [$outgoing, $incoming];
        });

        $this->notifications->send($recipient, new TransferReceivedNotification);

        return [
            'id' => $transferId,
            'amount' => $quote['amount'],
            'fee' => $quote['fee'],
            'total' => $quote['total'],
            'recipient' => $recipient,
            'outgoing' => $outgoing,
            'incoming' => $incoming,
        ];
    }

    /**
     * How many coins the sender has already sent today.
     */
    public function sentToday(User $sender): int
    {
        $wallet = $this->wallets->walletFor($sender);

        return (int) abs((int) WalletEntry::query()
            ->where('wallet_id', $wallet->getKey())
            ->where('type', WalletEntryType::TransferOut)
            ->where('created_at', '>=', now()->startOfDay())
            ->sum('amount'));
    }

    private function assertSchoolVerified(User $sender): void
    {
        if (! $sender->isSchoolVerified()) {
            throw new TransferException('Verify your school email in Settings before sending coins.');
        }
    }

    private function assertRecipient(User $sender, User $recipient): void
    {
        if ($recipient->is($sender) || $sender->isBlockedWith($recipient)) {
            throw new TransferException('You cannot send coins to this member.');
        }
    }

    private function assertWithinDailyLimit(User $sender, int $amount): void
    {
        $limit = $this->settings->get('transfer_daily_limit');

        if ($limit === null) {
            return;
        }

        $limit = (int) $limit;

        if ($limit < 1) {
            throw new TransferException('Transfers are turned off right now.');
        }

        if ($this->sentToday($sender) + $amount > $limit) {
            throw new TransferException('That would pass your daily transfer limit of '.number_format($limit).' coins.');
        }
    }
}
