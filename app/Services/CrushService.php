<?php

namespace App\Services;

use App\Enums\CrushStatus;
use App\Enums\MessageType;
use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Events\MessageSent;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\Conversation;
use App\Models\Crush;
use App\Models\CrushType;
use App\Models\User;
use App\Notifications\CrushAcceptedNotification;
use App\Notifications\CrushDeclinedNotification;
use App\Notifications\CrushReceivedNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

class CrushService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly NotificationService $notifications,
        private readonly ChatService $chat,
    ) {}

    /**
     * Charge the sender and open a pending Crush for the recipient.
     *
     * The sender pays immediately. Declining is non-refundable by product
     * decision, so the platform wallet is credited in full here.
     */
    public function send(User $sender, User $recipient, CrushType $type): Crush
    {
        if (! $type->is_active) {
            throw new InvalidArgumentException('That Crush is not available.');
        }

        if ($sender->is($recipient)) {
            throw new InvalidArgumentException('You cannot send a Crush to yourself.');
        }

        if (! $recipient->isActive() || ! $recipient->isOnboarded()) {
            throw new InvalidArgumentException('This member is not available.');
        }

        if ($sender->isBlockedWith($recipient)) {
            throw new MessagingBlockedException;
        }

        if (! $sender->hasSubscribed()) {
            throw new SubscriptionRequiredException('Buy a coin plan before sending Crushes.');
        }

        $this->assertNoPending($sender, $recipient);
        $this->assertCooldownPassed($sender, $recipient);
        $this->assertRateAllowed($sender);

        $price = max(0, $type->price_coins);
        $recipientCoins = min($price, max(0, $type->recipient_coins));

        try {
            $crush = DB::transaction(function () use ($sender, $recipient, $type, $price, $recipientCoins): Crush {
                $crush = Crush::query()->create([
                    'sender_id' => $sender->getKey(),
                    'recipient_id' => $recipient->getKey(),
                    'crush_type_id' => $type->getKey(),
                    'type_name' => $type->name,
                    'type_emoji' => $type->emoji,
                    'price_coins' => $price,
                    'recipient_coins' => $recipientCoins,
                    'decline_placeholder' => $type->decline_placeholder,
                    'decline_suggestions' => $type->decline_suggestions ?? [],
                    'status' => CrushStatus::Pending,
                    'pending_key' => Crush::pendingKeyForUsers((int) $sender->getKey(), (int) $recipient->getKey()),
                ]);

                $this->chat->open($sender, $recipient);

                if ($price === 0) {
                    return $crush;
                }

                $senderWallet = $this->wallets->walletFor($sender);
                $platformWallet = $this->wallets->platformWallet();
                $key = 'crush:'.$crush->getKey();

                $this->wallets->spend(
                    $senderWallet,
                    $price,
                    WalletEntryType::CrushCharge,
                    $key.':sender',
                    $crush,
                    $platformWallet,
                );

                $this->wallets->credit(
                    $platformWallet,
                    WalletBucket::Earned,
                    $price,
                    WalletEntryType::CrushFee,
                    $key.':platform',
                    $crush,
                    $senderWallet,
                );

                return $crush;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('A Crush is already pending to this person.');
        }

        RateLimiter::hit($this->rateKey($sender), 3600);

        $this->notifications->send($recipient, new CrushReceivedNotification($crush));

        return $crush;
    }

    /**
     * Accept a Crush, pay the recipient's share and open a conversation.
     */
    public function accept(User $recipient, Crush $crush): Conversation
    {
        $acceptedNow = false;

        $conversation = DB::transaction(function () use ($recipient, $crush, &$acceptedNow): Conversation {
            $locked = $this->lockForRecipient($recipient, $crush);

            if ($locked->isAccepted()) {
                return $this->chat->between($locked->sender, $locked->recipient)
                    ?? $this->chat->open($locked->recipient, $locked->sender);
            }

            if (! $locked->isPending()) {
                throw new InvalidArgumentException('This Crush can no longer be accepted.');
            }

            $acceptedNow = true;

            $sender = $locked->sender;
            $recipientUser = $locked->recipient;

            $conversation = $this->chat->open($recipientUser, $sender);

            $locked->forceFill([
                'status' => CrushStatus::Accepted,
                'pending_key' => null,
                'accepted_at' => now(),
            ])->save();

            if ($locked->recipient_coins > 0) {
                $platformWallet = $this->wallets->platformWallet();
                $recipientWallet = $this->wallets->walletFor($recipientUser);
                $key = 'crush:'.$locked->getKey();

                $this->wallets->debit(
                    $platformWallet,
                    WalletBucket::Earned,
                    $locked->recipient_coins,
                    WalletEntryType::CrushPayout,
                    $key.':payout',
                    $locked,
                    $recipientWallet,
                );

                $this->wallets->credit(
                    $recipientWallet,
                    WalletBucket::Earned,
                    $locked->recipient_coins,
                    WalletEntryType::CrushEarning,
                    $key.':recipient',
                    $locked,
                    $platformWallet,
                );
            }

            $message = $conversation->messages()->create([
                'sender_id' => $recipientUser->getKey(),
                'type' => MessageType::Crush,
                'body' => trim(($locked->type_emoji ?? '').' '.$locked->type_name),
            ]);

            $conversation->forceFill(['last_message_at' => now()])->save();

            MessageSent::dispatch($conversation, $message);

            return $conversation;
        }, 3);

        if ($acceptedNow) {
            $this->notifications->send($crush->sender, new CrushAcceptedNotification($crush->refresh(), $conversation));
        }

        return $conversation;
    }

    /**
     * Decline a Crush. The sender is not refunded; the platform keeps the coins.
     */
    public function decline(User $recipient, Crush $crush, ?string $reason = null): Crush
    {
        $reason = $this->cleanReason($reason);
        $declinedNow = false;

        $declined = DB::transaction(function () use ($recipient, $crush, $reason, &$declinedNow): Crush {
            $locked = $this->lockForRecipient($recipient, $crush);

            if ($locked->isDeclined()) {
                return $locked;
            }

            $declinedNow = true;

            if (! $locked->isPending()) {
                throw new InvalidArgumentException('This Crush can no longer be declined.');
            }

            $locked->forceFill([
                'status' => CrushStatus::Declined,
                'pending_key' => null,
                'decline_reason' => $reason,
                'declined_at' => now(),
            ])->save();

            $conversation = $this->chat->between($locked->recipient, $locked->sender);

            if ($conversation !== null && ! $conversation->messages()->exists()) {
                $conversation->delete();
            }

            return $locked;
        }, 3);

        if ($declinedNow) {
            $this->notifications->send($declined->sender, new CrushDeclinedNotification($declined));
        }

        return $declined;
    }

    /**
     * Close any pending Crushes between two members when either blocks.
     */
    public function closePendingBetween(User $first, User $second): void
    {
        Crush::query()
            ->pending()
            ->where(function ($query) use ($first, $second): void {
                $query->where(function ($query) use ($first, $second): void {
                    $query->where('sender_id', $first->getKey())
                        ->where('recipient_id', $second->getKey());
                })->orWhere(function ($query) use ($first, $second): void {
                    $query->where('sender_id', $second->getKey())
                        ->where('recipient_id', $first->getKey());
                });
            })
            ->update([
                'status' => CrushStatus::Declined,
                'pending_key' => null,
                'decline_reason' => 'Member blocked',
                'declined_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function pendingBetween(User $sender, User $recipient): ?Crush
    {
        return Crush::query()
            ->where('sender_id', $sender->getKey())
            ->where('recipient_id', $recipient->getKey())
            ->where('status', CrushStatus::Pending)
            ->first();
    }

    private function assertNoPending(User $sender, User $recipient): void
    {
        if ($this->pendingBetween($sender, $recipient) !== null) {
            throw new InvalidArgumentException('A Crush is already pending to this person.');
        }
    }

    private function assertCooldownPassed(User $sender, User $recipient): void
    {
        $days = max(0, (int) $this->settings->get('crush_cooldown_days'));

        if ($days === 0) {
            return;
        }

        $lastDeclined = Crush::query()
            ->where('sender_id', $sender->getKey())
            ->where('recipient_id', $recipient->getKey())
            ->where('status', CrushStatus::Declined)
            ->latest('declined_at')
            ->first();

        if ($lastDeclined === null || $lastDeclined->declined_at === null) {
            return;
        }

        $availableAt = $lastDeclined->declined_at->copy()->addDays($days);

        if ($availableAt->isFuture()) {
            $daysLeft = max(1, (int) ceil(abs(now()->diffInDays($availableAt))));

            throw new InvalidArgumentException(
                'You can send another Crush to this person in '.$daysLeft.' days.',
            );
        }
    }

    private function assertRateAllowed(User $sender): void
    {
        $key = $this->rateKey($sender);
        $limit = max(1, (int) $this->settings->get('crush_per_hour'));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw new InvalidArgumentException(
                'You are sending Crushes too often. Try again in '.RateLimiter::availableIn($key).' seconds.',
            );
        }
    }

    private function lockForRecipient(User $recipient, Crush $crush): Crush
    {
        $locked = Crush::query()
            ->whereKey($crush->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ((int) $locked->recipient_id !== (int) $recipient->getKey()) {
            throw new InvalidArgumentException('This Crush is not yours to answer.');
        }

        return $locked;
    }

    private function cleanReason(?string $reason): ?string
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            return null;
        }

        if (mb_strlen($reason) > 200) {
            throw new InvalidArgumentException('A decline reason cannot exceed 200 characters.');
        }

        return $reason;
    }

    private function rateKey(User $sender): string
    {
        return 'crush-send:'.$sender->getKey();
    }
}
