<?php

use App\Models\User;
use App\Services\ChatService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Chats')] class extends Component
{
    #[Computed]
    public function user(): User
    {
        return auth()->user()->fresh([
            'profile.avatar',
            'wallet',
            'blocksMade',
            'blocksReceived',
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Conversation>
     */
    #[Computed]
    public function conversations(): \Illuminate\Support\Collection
    {
        return app(ChatService::class)->conversationsFor($this->user);
    }

    #[Computed]
    public function walletBalance(): int
    {
        return (int) ($this->user->wallet?->total() ?? 0);
    }
};
?>

<div wire:poll.10s>
    <header class="flex items-center justify-between px-4 pt-safe">
        <div class="flex h-14 items-center">
            <x-brand-mark :size="36" :with-name="true" />
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('plans') }}" wire:navigate aria-label="Your coins">
                <x-coin-pill :amount="$this->walletBalance" />
            </a>

            <x-notification-bell />
        </div>
    </header>

    <section class="px-4 pt-1">
        <h1 class="text-[28px] font-bold leading-tight tracking-tight text-ink">Chats</h1>
        <p class="mt-1 text-[14px] text-muted">Send a Crush, then keep the conversation going.</p>
    </section>

    <main class="mt-4 px-4">
        @if ($this->conversations->isEmpty())
            <div class="card px-6 py-14 text-center">
                <div class="mx-auto grid size-14 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 11.5a7.5 7.5 0 0 1-11 6.6L4 20l1.4-4.4A7.5 7.5 0 1 1 20 11.5Z" />
                    </svg>
                </div>

                <h2 class="mt-4 text-[18px] font-semibold text-ink">No chats yet</h2>
                <p class="mt-2 text-[14px] leading-relaxed text-muted">Send a Crush to someone on Discover. If they accept, your chat opens here.</p>

                <a href="{{ route('home') }}" class="btn mt-5" wire:navigate>Find someone</a>
            </div>
        @else
            <div class="space-y-2">
                @foreach ($this->conversations as $conversation)
                    @php($other = $conversation->otherUser($this->user))
                    @php($latest = $conversation->latestMessage)

                    <a
                        href="{{ route('chats.show', $conversation) }}"
                        wire:navigate
                        class="card flex items-center gap-3 p-3"
                        wire:key="conversation-{{ $conversation->getKey() }}"
                    >
                        <x-user-avatar :user="$other" :size="52" />

                        <div class="min-w-0 flex-1">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="truncate text-[15px] font-semibold text-ink">&#64;{{ $other->username }}</p>
                                <span class="shrink-0 text-[11px] text-muted">
                                    {{ $conversation->last_message_at?->diffForHumans(short: true) }}
                                </span>
                            </div>

                            <p class="mt-0.5 truncate text-[13px] text-muted">
                                @if ($latest?->isHi())
                                    <span aria-hidden="true">&#128075;</span> Hi
                                @elseif ($latest?->isCrush())
                                    {{ $latest->body }} accepted
                                @elseif ($latest)
                                    @if ((int) $latest->sender_id === (int) $this->user->getKey())
                                        You:
                                    @endif
                                    {{ $latest->body }}
                                @else
                                    No messages yet
                                @endif
                            </p>
                        </div>

                        @if (($conversation->unread_count ?? 0) > 0)
                            <span class="grid size-5 shrink-0 place-items-center rounded-full bg-accent text-[11px] font-bold text-accent-ink">
                                {{ $conversation->unread_count > 9 ? '9+' : $conversation->unread_count }}
                            </span>
                        @endif
                    </a>
                @endforeach
            </div>
        @endif
    </main>
</div>
