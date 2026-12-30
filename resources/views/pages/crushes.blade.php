<?php

use App\Exceptions\MessagingBlockedException;
use App\Models\Conversation;
use App\Models\Crush;
use App\Models\User;
use App\Services\ChatService;
use App\Services\CrushService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Crushes')] class extends Component
{
    use WithPagination;

    public string $tab = 'received';

    public ?int $declineCrushId = null;

    public string $declineReason = '';

    #[Computed]
    public function user(): User
    {
        return auth()->user()->fresh(['profile.avatar']);
    }

    public function showTab(string $tab): void
    {
        if (! in_array($tab, ['received', 'sent'], true)) {
            return;
        }

        $this->tab = $tab;
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Crush>
     */
    #[Computed]
    public function receivedCrushes(): LengthAwarePaginator
    {
        return Crush::query()
            ->receivedBy($this->user)
            ->with(['sender.profile.avatar', 'sender.profile.profilePicture'])
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->latest('id')
            ->paginate(20);
    }

    /**
     * @return LengthAwarePaginator<int, Crush>
     */
    #[Computed]
    public function sentCrushes(): LengthAwarePaginator
    {
        return Crush::query()
            ->sentBy($this->user)
            ->with(['recipient.profile.avatar', 'recipient.profile.profilePicture'])
            ->latest('id')
            ->paginate(20);
    }

    #[Computed]
    public function pendingCount(): int
    {
        return Crush::query()->pending()->receivedBy($this->user)->count();
    }

    #[Computed]
    public function declineCrush(): ?Crush
    {
        if ($this->declineCrushId === null) {
            return null;
        }

        return Crush::query()
            ->receivedBy($this->user)
            ->whereKey($this->declineCrushId)
            ->first();
    }

    /**
     * @return \Illuminate\Support\Collection<int, int>
     */
    #[Computed]
    public function conversationMap(): \Illuminate\Support\Collection
    {
        return Conversation::query()
            ->forUser($this->user)
            ->get(['id', 'user_one_id', 'user_two_id'])
            ->mapWithKeys(fn (Conversation $conversation): array => [
                $conversation->otherUserId($this->user) => $conversation->getKey(),
            ]);
    }

    public function accept(int $crushId): void
    {
        $crush = Crush::query()
            ->receivedBy($this->user)
            ->whereKey($crushId)
            ->firstOrFail();

        try {
            $conversation = app(CrushService::class)->accept($this->user, $crush);
        } catch (MessagingBlockedException|InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        $this->redirect(route('chats.show', $conversation), navigate: true);
    }

    public function openDecline(int $crushId): void
    {
        $this->declineCrushId = $crushId;
        $this->declineReason = '';

        unset($this->declineCrush);

        $this->dispatch('open-sheet', name: 'decline-crush');
    }

    public function setDeclineReason(string $suggestion): void
    {
        $this->declineReason = $suggestion;
    }

    public function decline(): void
    {
        $crush = $this->declineCrush;

        if ($crush === null) {
            return;
        }

        $this->validate([
            'declineReason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            app(CrushService::class)->decline($this->user, $crush, $this->declineReason);
        } catch (InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        $this->declineCrushId = null;
        $this->declineReason = '';

        unset($this->receivedCrushes, $this->sentCrushes, $this->pendingCount, $this->declineCrush, $this->conversationMap);

        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Crush declined.');
    }

    public function closeDecline(): void
    {
        $this->declineCrushId = null;
        $this->declineReason = '';

        unset($this->declineCrush);

        $this->dispatch('close-sheet');
    }
};
?>

<div>
    <header class="flex h-14 items-center gap-2 px-4 pt-safe">
        <a href="{{ route('me') }}" class="icon-btn" aria-label="Back" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M15 6 9 12l6 6" />
            </svg>
        </a>

        <h1 class="text-[17px] font-bold tracking-tight text-ink">Crushes</h1>

        @if ($this->pendingCount > 0)
            <span class="ml-auto grid h-6 min-w-6 place-items-center rounded-pill bg-danger px-2 text-[11px] font-bold text-white">
                {{ $this->pendingCount }}
            </span>
        @endif
    </header>

    <main class="px-4 pb-10 pt-2">
        <div class="grid grid-cols-2 gap-1 rounded-pill bg-chip p-1" role="tablist" aria-label="Crushes">
            @foreach (['received' => 'Received', 'sent' => 'Sent'] as $key => $label)
                <button
                    type="button"
                    wire:click="showTab('{{ $key }}')"
                    role="tab"
                    aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                    @class([
                        'h-10 rounded-pill text-[13px] font-semibold transition',
                        'bg-white text-ink shadow-soft' => $tab === $key,
                        'text-muted' => $tab !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @php($items = $tab === 'received' ? $this->receivedCrushes : $this->sentCrushes)

        @if ($items->isEmpty())
            <div class="card mt-4 px-6 py-14 text-center">
                <div class="mx-auto grid size-14 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 20s-7-4.4-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.6 12 20 12 20Z" />
                    </svg>
                </div>

                <h2 class="mt-4 text-[18px] font-semibold text-ink">
                    {{ $tab === 'received' ? 'No Crushes yet' : 'You have not sent a Crush' }}
                </h2>
                <p class="mt-2 text-[14px] leading-relaxed text-muted">
                    {{ $tab === 'received' ? 'When someone sends you a Crush, it will appear here for you to accept or decline.' : 'Find someone on Discover and send them a Crush.' }}
                </p>

                @if ($tab === 'sent')
                    <a href="{{ route('home') }}" class="btn mt-5" wire:navigate>Find someone</a>
                @endif
            </div>
        @else
            <div class="mt-4 space-y-2">
                @foreach ($items as $crush)
                    @php($other = $tab === 'received' ? $crush->sender : $crush->recipient)
                    @php($conversationId = $this->conversationMap->get($other?->getKey()))

                    <article class="card p-4" wire:key="crush-{{ $crush->getKey() }}">
                        <div class="flex items-start gap-3">
                            @if ($other)
                                <x-user-avatar :user="$other" :size="52" />
                            @else
                                <span class="grid size-[52px] shrink-0 place-items-center rounded-full bg-chip text-[13px] font-semibold text-muted">?</span>
                            @endif

                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-[15px] font-semibold text-ink">
                                            {{ $other ? '@'.$other->username : 'Unavailable member' }}
                                        </p>
                                        <p class="mt-0.5 text-[12px] text-muted">
                                            {{ $tab === 'received' ? 'Sent you a Crush' : 'You sent a Crush' }} &middot;
                                            <x-time-ago :at="$crush->created_at" />
                                        </p>
                                    </div>

                                    <span class="chip shrink-0">
                                        {{ $crush->type_emoji }} {{ $crush->type_name }}
                                    </span>
                                </div>

                                <div class="mt-3 flex flex-wrap items-center gap-2">
                                    @if ($crush->isPending())
                                        <span class="chip chip-info">Pending</span>
                                    @elseif ($crush->isAccepted())
                                        <span class="chip bg-success/10 text-success">Accepted</span>
                                    @elseif ($crush->isDeclined())
                                        <span class="chip bg-danger/10 text-danger">Declined</span>
                                    @else
                                        <span class="chip">Cancelled</span>
                                    @endif

                                    <span @class([
                                        'text-[12px] font-medium',
                                        'text-success' => $crush->isAccepted(),
                                        'text-muted' => ! $crush->isAccepted(),
                                    ])>
                                        @if ($tab === 'received')
                                            @if ($crush->isAccepted())
                                                {{ number_format($crush->recipient_coins) }} coins to you
                                            @elseif ($crush->isPending())
                                                {{ number_format($crush->recipient_coins) }} coins if you accept
                                            @else
                                                No coins received
                                            @endif
                                        @else
                                            {{ number_format($crush->price_coins) }} coins

                                            @if ($crush->isDeclined())
                                                (not refunded)
                                            @endif
                                        @endif
                                    </span>
                                </div>

                                @if ($tab === 'received' && $crush->isPending())
                                    <div class="mt-3 flex gap-2">
                                        <x-ui.button type="button" wire:click="accept({{ $crush->getKey() }})" wire:loading.attr="disabled" wire:target="accept" class="!h-10 flex-1 text-[14px]">
                                            Accept
                                        </x-ui.button>

                                        <button
                                            type="button"
                                            wire:click="openDecline({{ $crush->getKey() }})"
                                            class="h-10 flex-1 rounded-pill bg-chip text-[14px] font-semibold text-ink transition active:scale-95"
                                        >
                                            Decline
                                        </button>
                                    </div>
                                @elseif ($crush->isAccepted())
                                    @if ($conversationId)
                                        <a href="{{ route('chats.show', $conversationId) }}" class="btn !h-10 mt-3 text-[14px]" wire:navigate>Open chat</a>
                                    @endif
                                @elseif ($crush->isDeclined() && $tab === 'sent')
                                    <p class="mt-3 rounded-tile bg-surface p-3 text-[13px] leading-relaxed text-muted">
                                        @if (filled($crush->decline_reason))
                                            “{{ $crush->decline_reason }}”
                                        @else
                                            No reason given.
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="mt-4">
                {{ $items->links() }}
            </div>
        @endif
    </main>

    @if ($this->declineCrush)
        <x-sheet name="decline-crush" title="Decline this Crush">
            <p class="mt-2 text-[14px] leading-relaxed text-muted">
                {{ $this->declineCrush->type_emoji }} {{ $this->declineCrush->type_name }} from
                <span class="font-semibold text-ink">&#64;{{ $this->declineCrush->sender?->username }}</span>.
                You can add a short reason. They will see it.
            </p>

            <div class="mt-4">
                <label for="decline-reason" class="mb-1.5 block text-[13px] font-semibold text-ink">Reason (optional)</label>
                <textarea
                    id="decline-reason"
                    wire:model="declineReason"
                    rows="3"
                    maxlength="200"
                    class="field field-area"
                    placeholder="{{ $this->declineCrush->decline_placeholder ?: 'You are not my type' }}"
                ></textarea>
                @error('declineReason') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            </div>

            @if (count($this->declineCrush->decline_suggestions ?? []) > 0)
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($this->declineCrush->decline_suggestions as $suggestion)
                        <button
                            type="button"
                            wire:key="suggestion-{{ $loop->index }}"
                            wire:click="setDeclineReason({{ \Illuminate\Support\Js::from($suggestion) }})"
                            class="chip text-[12px]"
                        >
                            {{ $suggestion }}
                        </button>
                    @endforeach
                </div>
            @endif

            <div class="mt-5 space-y-3">
                <x-ui.button type="button" variant="danger" wire:click="decline" wire:loading.attr="disabled" wire:target="decline">
                    <span wire:loading.remove wire:target="decline">Decline Crush</span>
                    <span wire:loading wire:target="decline">Declining&hellip;</span>
                </x-ui.button>

                <button type="button" class="btn btn-secondary" wire:click="closeDecline">Cancel</button>
            </div>
        </x-sheet>
    @endif
</div>
