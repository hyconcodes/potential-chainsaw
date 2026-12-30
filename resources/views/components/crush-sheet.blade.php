@props([
    'recipient',
    'types',
    'selectedId' => null,
    'balance' => 0,
    'hasSubscribed' => false,
    'pending' => false,
])

@php
    $selected = $types->firstWhere('id', (int) $selectedId);
    $price = (int) ($selected?->price_coins ?? 0);
    $canAfford = $balance >= $price;
@endphp

<x-sheet name="crush" title="Send a Crush">
    <div class="mt-4 flex items-center gap-4">
        <x-user-avatar :user="$recipient" :size="64" />

        <div class="min-w-0">
            <h3 class="truncate text-[18px] font-bold tracking-tight text-ink">&#64;{{ $recipient->username }}</h3>
            <p class="mt-1 text-[13px] text-muted">
                {{ $recipient->profile?->age() }} &middot; {{ $recipient->profile?->locationLabel() ?? 'Campus' }}
            </p>
        </div>
    </div>

    @if ($pending)
        <div class="mt-5 rounded-tile bg-surface p-4">
            <p class="text-[14px] font-semibold text-ink">A Crush is already pending</p>
            <p class="mt-1 text-[13px] leading-relaxed text-muted">
                Give them time to accept or decline before sending another one.
            </p>
        </div>

        <button type="button" class="btn btn-secondary mt-5" wire:click="closeCrush">Close</button>
    @elseif ($types->isEmpty())
        <div class="mt-5 rounded-tile bg-surface p-4 text-center">
            <p class="text-[14px] font-semibold text-ink">No Crush types yet</p>
            <p class="mt-1 text-[13px] leading-relaxed text-muted">
                An admin needs to add Crush types before members can send them.
            </p>
        </div>
    @else
        <p class="mt-4 text-[14px] leading-relaxed text-muted">
            Pick how you want to show interest. The coins are charged now and are not refunded if they decline.
        </p>

        <div class="mt-4 space-y-2" role="radiogroup" aria-label="Crush type">
            @foreach ($types as $type)
                <button
                    type="button"
                    wire:key="crush-type-{{ $type->getKey() }}"
                    wire:click="$set('crushTypeId', {{ $type->getKey() }})"
                    role="radio"
                    aria-checked="{{ (int) $selectedId === (int) $type->getKey() ? 'true' : 'false' }}"
                    @class([
                        'flex w-full items-center gap-3 rounded-tile border border-line bg-white p-3 text-left transition',
                        'ring-2 ring-accent' => (int) $selectedId === (int) $type->getKey(),
                    ])
                >
                    <span class="grid size-11 shrink-0 place-items-center rounded-pill bg-brand-soft text-[22px]" aria-hidden="true">
                        {{ $type->emoji ?: '💗' }}
                    </span>

                    <span class="min-w-0 flex-1">
                        <span class="block text-[15px] font-semibold text-ink">{{ $type->name }}</span>
                        <span class="mt-0.5 block text-[12px] text-muted">They receive {{ number_format($type->recipient_coins) }} coins</span>
                    </span>

                    <span class="shrink-0">
                        <x-coin-pill :amount="$type->price_coins" />
                    </span>
                </button>
            @endforeach
        </div>

        <div class="mt-4 flex items-center justify-between gap-3">
            <span class="text-[13px] font-medium text-muted">Your balance: {{ number_format($balance) }} coins</span>

            @if ($selected)
                <x-coin-pill :amount="$price" />
            @endif
        </div>

        <div class="mt-5 space-y-3">
            @if (! $hasSubscribed)
                <a href="{{ route('plans') }}" class="btn" wire:navigate>Get coins to continue</a>
            @elseif (! $selected)
                <p class="rounded-tile bg-surface p-3 text-[13px] text-muted">Choose a Crush type to continue.</p>
            @elseif (! $canAfford)
                <a href="{{ route('plans') }}" class="btn" wire:navigate>Top up coins</a>
            @else
                <x-ui.button type="button" wire:click="sendCrush" wire:loading.attr="disabled" wire:target="sendCrush">
                    <span wire:loading.remove wire:target="sendCrush">Send {{ $selected->name }} for {{ number_format($price) }} coins</span>
                    <span wire:loading wire:target="sendCrush">Sending&hellip;</span>
                </x-ui.button>
            @endif

            <button type="button" class="btn btn-secondary" wire:click="closeCrush">Not now</button>
        </div>
    @endif
</x-sheet>
