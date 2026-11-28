<?php

namespace App\Services;

use App\Enums\MessageType;
use App\Enums\WalletEntryType;
use App\Events\MessageSent;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\ProfileLockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

class ChatService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly NotificationService $notifications,
    ) {}

    public function between(User $first, User $second): ?Conversation
    {
        return Conversation::query()
            ->where('pair_key', Conversation::pairKeyFor($first, $second))
            ->first();
    }

    /**
     * Open the pair's conversation, creating it if this is their first contact.
     */
    public function open(User $viewer, User $owner): Conversation
    {
        $this->assertPairCanChat($viewer, $owner);

        $key = Conversation::pairKeyFor($viewer, $owner);

        try {
            return Conversation::query()->firstOrCreate(
                ['pair_key' => $key],
                [
                    'user_one_id' => min($viewer->getKey(), $owner->getKey()),
                    'user_two_id' => max($viewer->getKey(), $owner->getKey()),
                ],
            );
        } catch (UniqueConstraintViolationException) {
            return Conversation::query()->where('pair_key', $key)->firstOrFail();
        }
    }

    /**
     * A free Hi. It never charges, but a private recipient must already be unlocked.
     */
    public function sayHi(User $sender, User $recipient): Conversation
    {
        $this->assertPairCanChat($sender, $recipient);
        $this->assertHiAllowed($sender);

        if ($recipient->profile?->isPrivate() && ! $sender->hasUnlocked($recipient)) {
            throw new ProfileLockedException;
        }

        $message = null;

        $conversation = DB::transaction(function () use ($sender, $recipient, &$message): Conversation {
            $conversation = $this->open($sender, $recipient);

            $locked = Conversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->messages()->exists()) {
                $message = $locked->messages()->create([
                    'sender_id' => $sender->getKey(),
                    'type' => MessageType::Hi,
                    'body' => 'Hi',
                ]);

                $locked->forceFill(['last_message_at' => now()])->save();
            }

            return $locked;
        });

        if ($message instanceof Message) {
            RateLimiter::hit($this->hiKey($sender), 3600);

            MessageSent::dispatch($conversation, $message);

            $this->notifications->send($recipient, new NewMessageNotification($conversation));
        }

        return $conversation;
    }

    /**
     * Send a paid text message. The message and its ledger charge commit together.
     */
    public function sendText(User $sender, Conversation $conversation, string $body): Message
    {
        $conversation->loadMissing(['userOne', 'userTwo']);

        if (! $conversation->involves($sender)) {
            throw new InvalidArgumentException('You are not part of this conversation.');
        }

        $recipient = $conversation->otherUser($sender);
        $this->assertPairCanChat($sender, $recipient);

        if (! $sender->hasSubscribed()) {
            throw new SubscriptionRequiredException('Buy a coin plan before sending messages.');
        }

        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('A message cannot be empty.');
        }

        if (mb_strlen($body) > 1000) {
            throw new InvalidArgumentException('Messages cannot exceed 1000 characters.');
        }

        $this->assertMessagesAllowed($sender);

        $cost = max(0, (int) $this->settings->get('message_cost_coins'));

        $message = DB::transaction(function () use ($sender, $recipient, $conversation, $body, $cost): Message {
            $locked = Conversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $message = $locked->messages()->create([
                'sender_id' => $sender->getKey(),
                'type' => MessageType::Text,
                'body' => $body,
            ]);

            if ($cost > 0) {
                $this->wallets->spend(
                    $this->wallets->walletFor($sender),
                    $cost,
                    WalletEntryType::MessageCharge,
                    'message:'.$message->getKey(),
                    $message,
                    $this->wallets->walletFor($recipient),
                );
            }

            $locked->forceFill(['last_message_at' => now()])->save();

            return $message;
        });

        MessageSent::dispatch($conversation, $message);

        RateLimiter::hit($this->messageKey($sender), 60);

        $this->notifications->send($recipient, new NewMessageNotification($conversation));

        return $message->load('sender');
    }

    public function markRead(Conversation $conversation, User $reader): int
    {
        return $conversation->messages()
            ->where('sender_id', '!=', $reader->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * @return Collection<int, Conversation>
     */
    public function conversationsFor(User $user): Collection
    {
        $blocked = $this->blockedUserIds($user);

        return Conversation::query()
            ->forUser($user)
            ->when($blocked !== [], fn ($query) => $query
                ->whereNotIn('user_one_id', $blocked)
                ->whereNotIn('user_two_id', $blocked))
            ->with(['userOne.profile.avatar', 'userTwo.profile.avatar', 'latestMessage'])
            ->withCount([
                'messages as unread_count' => fn ($query) => $query
                    ->where('sender_id', '!=', $user->getKey())
                    ->whereNull('read_at'),
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();
    }

    public function unreadCount(User $user): int
    {
        $blocked = $this->blockedUserIds($user);

        return Message::query()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $user->getKey())
            ->whereHas('conversation', fn ($query) => $query
                ->forUser($user)
                ->when($blocked !== [], fn ($query) => $query
                    ->whereNotIn('user_one_id', $blocked)
                    ->whereNotIn('user_two_id', $blocked)))
            ->count();
    }

    /**
     * The members this user can no longer see in chats, in either direction.
     *
     * @return list<int>
     */
    private function blockedUserIds(User $user): array
    {
        return Block::query()
            ->where('blocker_id', $user->getKey())
            ->orWhere('blocked_id', $user->getKey())
            ->get(['blocker_id', 'blocked_id'])
            ->map(fn (Block $block): int => (int) $block->blocker_id === (int) $user->getKey()
                ? (int) $block->blocked_id
                : (int) $block->blocker_id)
            ->unique()
            ->values()
            ->all();
    }

    private function assertPairCanChat(User $first, User $second): void
    {
        if ($first->is($second)) {
            throw new InvalidArgumentException('You cannot message yourself.');
        }

        if ($first->isBlockedWith($second)) {
            throw new MessagingBlockedException;
        }

        if (! $second->isOnboarded()) {
            throw new InvalidArgumentException('This member is not available.');
        }
    }

    private function hiKey(User $sender): string
    {
        return 'chat-hi:'.$sender->getKey();
    }

    private function messageKey(User $sender): string
    {
        return 'chat-message:'.$sender->getKey();
    }

    private function assertHiAllowed(User $sender): void
    {
        $key = $this->hiKey($sender);
        $limit = max(1, (int) $this->settings->get('hi_per_hour'));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw new InvalidArgumentException(
                'You are saying Hi too often. Try again in '.RateLimiter::availableIn($key).' seconds.',
            );
        }
    }

    private function assertMessagesAllowed(User $sender): void
    {
        $key = $this->messageKey($sender);
        $limit = max(1, (int) $this->settings->get('messages_per_minute'));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw new InvalidArgumentException(
                'You are sending messages too quickly. Try again in '.RateLimiter::availableIn($key).' seconds.',
            );
        }
    }
}
