<?php

use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\InvalidPinException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\PinLockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Exceptions\TransferException;
use App\Livewire\Concerns\HandlesReports;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\Crush;
use App\Models\Message;
use App\Models\User;
use App\Services\ChatService;
use App\Services\SettingsService;
use App\Services\TransferService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Chat')] class extends Component
{
    use HandlesReports;

    public int $conversationId = 0;

    public string $body = '';

    public string $transferAmount = '';

    public string $transferPin = '';

    public string $transferError = '';

    public function mount(Conversation $conversation): void
    {
        $viewer = auth()->user();

        abort_unless($conversation->involves($viewer), 404);
        abort_if($viewer->isBlockedWith($conversation->otherUser($viewer)), 404);

        $this->conversationId = $conversation->getKey();

        app(ChatService::class)->markRead($conversation, $viewer);
    }

    #[Computed]
    public function viewer(): User
    {
        return auth()->user()->fresh([
            'profile.avatar',
            'wallet',
            'blocksMade',
            'blocksReceived',
        ]);
    }

    #[Computed]
    public function conversation(): Conversation
    {
        return Conversation::query()
            ->with([
                'userOne.profile.avatar',
                'userOne.profile.profilePicture',
                'userTwo.profile.avatar',
                'userTwo.profile.profilePicture',
            ])
            ->findOrFail($this->conversationId);
    }

    #[Computed]
    public function otherUser(): User
    {
        return $this->conversation->otherUser($this->viewer);
    }

    /**
     * @return \Illuminate\Support\Collection<int, Message>
     */
    #[Computed]
    public function messages(): \Illuminate\Support\Collection
    {
        return $this->conversation->messages()
            ->with('sender')
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function messageCost(): int
    {
        return max(0, (int) app(SettingsService::class)->get('message_cost_coins'));
    }

    #[Computed]
    public function pendingCrush(): ?Crush
    {
        return Crush::query()
            ->pending()
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->where('sender_id', $this->viewer->getKey())
                        ->where('recipient_id', $this->otherUser->getKey());
                })->orWhere(function ($query): void {
                    $query->where('sender_id', $this->otherUser->getKey())
                        ->where('recipient_id', $this->viewer->getKey());
                });
            })
            ->first();
    }

    #[Computed]
    public function walletBalance(): int
    {
        return (int) ($this->viewer->wallet?->total() ?? 0);
    }

    /**
     * @return array{amount: int, fee: int, total: int}|null
     */
    #[Computed]
    public function transferPreview(): ?array
    {
        $amount = (int) $this->transferAmount;

        if ($amount < 1) {
            return null;
        }

        try {
            return app(TransferService::class)->quote($this->viewer, $this->otherUser, $amount);
        } catch (\Throwable) {
            return null;
        }
    }

    #[Computed]
    public function usesPolling(): bool
    {
        return config('broadcasting.default') !== 'pusher';
    }

    public function send(): void
    {
        $this->validate([
            'body' => ['required', 'string', 'max:1000'],
        ], [
            'body.required' => 'Type a message first.',
        ]);

        try {
            app(ChatService::class)->sendText($this->viewer, $this->conversation, $this->body);
        } catch (SubscriptionRequiredException) {
            $this->dispatch('open-sheet', name: 'subscribe');

            return;
        } catch (InsufficientCoinsException $exception) {
            $this->dispatch(
                'toast',
                message: "Not enough coins. You need {$exception->required}.",
                actionLabel: 'Top up',
                actionUrl: route('plans'),
            );

            return;
        } catch (MessagingBlockedException|\InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        $this->reset('body');
        unset($this->messages, $this->walletBalance);

        $this->dispatch('message-sent');
        $this->dispatch('push-prompt');
    }

    /**
     * Refresh the thread and clear the other member's unread state.
     */
    public function markRead(): void
    {
        app(ChatService::class)->markRead($this->conversation, $this->viewer);

        unset($this->messages);
    }

    public function openSendCoins(): void
    {
        $this->reset('transferAmount', 'transferPin', 'transferError');
        $this->resetValidation();

        $this->dispatch('open-sheet', name: 'send-coins');
    }

    public function sendCoins(TransferService $transfers): void
    {
        $this->transferError = '';

        $this->validate([
            'transferAmount' => ['required', 'integer', 'min:1'],
            'transferPin' => ['required', 'digits:4'],
        ], [
            'transferAmount.integer' => 'Enter a whole number of coins.',
            'transferPin.digits' => 'Your PIN is four digits.',
        ]);

        try {
            $result = $transfers->transfer(
                $this->viewer,
                $this->otherUser->username,
                (int) $this->transferAmount,
                $this->transferPin,
            );
        } catch (InvalidPinException|PinLockedException|TransferException|InsufficientCoinsException|\InvalidArgumentException $exception) {
            $this->transferError = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->transferError = 'The transfer did not go through. Please try again.';

            return;
        }

        $this->reset('transferAmount', 'transferPin', 'transferError');

        unset($this->walletBalance, $this->transferPreview);

        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Sent '.number_format($result['amount']).' coins to @'.$result['recipient']->username.'.');
    }

    public function blockUser(): void
    {
        $other = $this->otherUser;

        Block::query()->firstOrCreate([
            'blocker_id' => $this->viewer->getKey(),
            'blocked_id' => $other->getKey(),
        ]);

        app(\App\Services\CrushService::class)->closePendingBetween($this->viewer, $other);

        $this->redirect(route('chats.index'), navigate: true);
    }
};
?>

@php($other = $this->otherUser)

<div
    @if ($this->usesPolling) wire:poll.5s="markRead" @endif
    x-data="{
        channel: null,
        init() {
            if (! window.Echo) return;
            this.channel = window.Echo.private('conversation.{{ $this->conversationId }}');
            this.channel.listen('.message.sent', () => {
                $wire.markRead();
                window.dispatchEvent(new CustomEvent('chat-arrived'));
            });
        },
        destroy() {
            this.channel?.stopListening('.message.sent');
        },
    }"
    x-on:chat-arrived.window="$nextTick(() => document.getElementById('chat-end')?.scrollIntoView({ block: 'end' }))"
    x-on:message-sent.window="$nextTick(() => document.getElementById('chat-end')?.scrollIntoView({ block: 'end' }))"
>
    <header class="sticky top-0 z-30 flex h-14 items-center gap-2 bg-canvas/95 px-4 pt-safe backdrop-blur">
        <a href="{{ route('chats.index') }}" class="icon-btn" aria-label="Back to chats" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 5-7 7 7 7" />
            </svg>
        </a>

        <a href="{{ route('profiles.show', $other->username) }}" class="flex min-w-0 flex-1 items-center gap-2.5" wire:navigate>
            <x-user-avatar :user="$other" :size="36" />

            <div class="min-w-0">
                <p class="truncate text-[15px] font-bold tracking-tight text-ink">&#64;{{ $other->username }}</p>
                <p class="text-[11px] text-muted">Tap to view profile</p>
            </div>
        </a>

        <button
            type="button"
            class="icon-btn"
            wire:click="openSendCoins"
            aria-label="Send coins"
        >
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="8.5" />
                <path d="M12 7.5v9M9.5 9.8h5M9.5 14.2h5" />
            </svg>
        </button>

        <button
            type="button"
            class="icon-btn"
            aria-label="Conversation actions"
            x-on:click="$dispatch('open-sheet', { name: 'chat-actions' })"
        >
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <circle cx="5" cy="12" r="1" fill="currentColor" stroke="none" />
                <circle cx="12" cy="12" r="1" fill="currentColor" stroke="none" />
                <circle cx="19" cy="12" r="1" fill="currentColor" stroke="none" />
            </svg>
        </button>
    </header>

    <main class="flex min-h-[calc(100dvh-11rem)] flex-col">
        @if ($this->pendingCrush)
            <div class="mx-4 mt-4 rounded-tile bg-brand-soft/60 p-4 text-center">
                <p class="text-[15px] font-semibold text-brand-soft-ink">
                    {{ $this->pendingCrush->type_emoji }} {{ $this->pendingCrush->type_name }} is pending
                </p>
                <p class="mt-1 text-[13px] leading-relaxed text-brand-soft-ink/80">
                    @if ((int) $this->pendingCrush->sender_id === (int) $this->viewer->getKey())
                        Waiting for &#64;{{ $other->username }} to accept. You can chat once they do.
                    @else
                        Accept or decline this Crush before you start chatting.
                    @endif
                </p>
                <a href="{{ route('crushes.index') }}" class="chip chip-info mt-3" wire:navigate>View Crushes</a>
            </div>
        @endif

        <div class="flex-1 space-y-1 px-4 pt-4">
            @if ($this->messages->isEmpty() && ! $this->pendingCrush)
                <p class="py-10 text-center text-[14px] text-muted">Say hello.</p>
            @endif

            @foreach ($this->messages as $index => $message)
                @if ($message->isHi())
                    <div class="flex justify-center py-1.5" wire:key="message-{{ $message->getKey() }}">
                        <span class="chip chip-info">
                            <span aria-hidden="true">&#128075;</span> Hi
                        </span>
                    </div>
                @elseif ($message->isCrush())
                    <div class="flex justify-center py-1.5" wire:key="message-{{ $message->getKey() }}">
                        <span class="chip chip-info">
                            {{ $message->body }} accepted
                        </span>
                    </div>
                @else
                    @php($next = $this->messages[$index + 1] ?? null)
                    @php($lastInGroup = $next === null || $next->isHi() || $next->isCrush() || (int) $next->sender_id !== (int) $message->sender_id)

                    <div wire:key="message-{{ $message->getKey() }}">
                        <x-chat-bubble
                            :message="$message"
                            :own="(int) $message->sender_id === (int) $this->viewer->getKey()"
                            :last-in-group="$lastInGroup"
                            :reportable="(int) $message->sender_id !== (int) $this->viewer->getKey()"
                        />
                    </div>
                @endif
            @endforeach

            <div
                id="chat-end"
                wire:key="chat-end-{{ $this->messages->count() }}"
                class="h-px"
                x-data
                x-init="$nextTick(() => $el.scrollIntoView({ block: 'end' }))"
            ></div>
        </div>

        @if (! $this->pendingCrush)
        <div class="sticky bottom-24 mt-4 bg-canvas px-4 pb-2 pt-2">
            <form wire:submit="send" class="flex items-end gap-2">
                <input
                    type="text"
                    wire:model.live.debounce.300ms="body"
                    maxlength="1000"
                    class="field min-w-0 flex-1"
                    placeholder="Message &#64;{{ $other->username }}"
                    autocomplete="off"
                    aria-label="Message"
                >

                <button
                    type="submit"
                    class="grid size-[52px] shrink-0 place-items-center rounded-full bg-accent text-accent-ink shadow-cta transition active:scale-95 disabled:opacity-50"
                    wire:loading.attr="disabled"
                    wire:target="send"
                    aria-label="Send message"
                >
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 12 20 4l-5.5 16-3-6.5L4 12Z" />
                        <path d="m11.5 13.5 4-4" />
                    </svg>
                </button>
            </form>

            <div class="mt-1.5 flex items-center justify-between gap-3 px-1">
                <p class="text-[11px] text-muted">
                    @if (! $this->viewer->hasSubscribed())
                        Buy coins to reply
                    @elseif ($this->messageCost > 0)
                        {{ $this->messageCost }} coins per message
                    @else
                        Messages are free right now
                    @endif
                </p>

                <p class="text-[11px] font-medium text-muted">{{ number_format($this->walletBalance) }} coins</p>
            </div>

            @error('body') <p class="mt-1 px-1 text-[12px] font-medium text-danger">{{ $message }}</p> @enderror
        </div>
        @endif
    </main>

    <x-sheet name="subscribe" title="Buy coins to keep chatting">
        <p class="mt-2 text-[14px] leading-relaxed text-muted">
            Chat messages cost coins, so grab a plan to keep the conversation going.
        </p>

        <div class="mt-5 space-y-3">
            <a href="{{ route('plans') }}" class="btn" wire:navigate>See coin plans</a>
            <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-sheet')">Not now</button>
        </div>
    </x-sheet>

    <x-sheet name="send-coins" title="Send coins">
        <div class="mt-4 flex items-center gap-3">
            <x-user-avatar :user="$other" :size="44" />

            <div class="min-w-0">
                <p class="truncate text-[15px] font-semibold text-ink">&#64;{{ $other->username }}</p>
                <p class="text-[12px] text-muted">Your balance: {{ number_format($this->walletBalance) }} coins</p>
            </div>
        </div>

        @if (! $this->viewer->hasPin())
            <div class="mt-4 rounded-tile bg-brand-soft/60 p-4">
                <p class="text-[14px] font-semibold text-brand-soft-ink">Create a 4-digit PIN to send coins.</p>
                <a href="{{ route('settings') }}" class="btn btn-secondary mt-3 h-10 w-full" wire:navigate x-on:click="$dispatch('close-sheet')">Open settings</a>
            </div>
        @else
            <form wire:submit="sendCoins" class="mt-4 space-y-4">
                <x-ui.field
                    name="transferAmount"
                    label="Amount (coins)"
                    type="number"
                    inputmode="numeric"
                    min="1"
                    wire:model.live.debounce.300ms="transferAmount"
                    placeholder="e.g. 50"
                    required
                />

                @if ($this->transferPreview)
                    <div class="rounded-tile bg-surface p-3 text-[13px] text-muted">
                        <div class="flex items-center justify-between gap-3">
                            <span>Fee</span>
                            <span class="font-medium text-ink">{{ number_format($this->transferPreview['fee']) }} coins</span>
                        </div>
                        <div class="mt-1 flex items-center justify-between gap-3">
                            <span>Total</span>
                            <span class="font-semibold text-ink">{{ number_format($this->transferPreview['total']) }} coins</span>
                        </div>
                    </div>
                @endif

                <x-ui.field
                    name="transferPin"
                    label="4-digit PIN"
                    type="password"
                    inputmode="numeric"
                    maxlength="4"
                    wire:model="transferPin"
                    autocomplete="off"
                    required
                />

                @if ($transferError !== '')
                    <p class="rounded-tile bg-danger/5 p-3 text-[13px] font-medium leading-relaxed text-danger" role="alert">{{ $transferError }}</p>
                @endif

                <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="sendCoins">
                    <span wire:loading.remove wire:target="sendCoins">Send coins</span>
                    <span wire:loading wire:target="sendCoins">Sending&hellip;</span>
                </x-ui.button>
            </form>
        @endif

        <button type="button" class="btn btn-secondary mt-3" x-on:click="$dispatch('close-sheet')">Not now</button>
    </x-sheet>

    <x-sheet name="chat-actions" title="Conversation">
        <div class="mt-4 space-y-2">
            <a href="{{ route('profiles.show', $other->username) }}" class="flex h-12 w-full items-center gap-3 rounded-pill px-4 text-left text-[15px] font-medium text-ink transition hover:bg-surface" wire:navigate>
                <svg class="size-5 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="8" r="3.5" />
                    <path d="M5 20a7 7 0 0 1 14 0" />
                </svg>
                View profile
            </a>

            <button
                type="button"
                class="flex h-12 w-full items-center gap-3 rounded-pill px-4 text-left text-[15px] font-medium text-danger transition hover:bg-surface"
                wire:click="blockUser"
                wire:confirm="Block {{ '@'.$other->username }}? You will both disappear from each other's grid, feed and chats."
            >
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="8.5" />
                    <path d="m6 6 12 12" />
                </svg>
                Block &#64;{{ $other->username }}
            </button>
        </div>
    </x-sheet>

    <x-report-sheet />
</div>
