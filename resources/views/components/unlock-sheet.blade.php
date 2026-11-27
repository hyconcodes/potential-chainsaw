@props(['user' => null, 'price' => 0, 'balance' => 0, 'hasSubscribed' => true])

<x-sheet name="unlock" title="Unlock this profile">
    @if ($user)
        <div class="mt-4 flex items-center gap-4">
            <x-user-avatar :user="$user" :size="64" />

            <div class="min-w-0">
                <h3 class="truncate text-[18px] font-bold tracking-tight text-ink">&#64;{{ $user->username }}</h3>
                <p class="mt-1 text-[13px] text-muted">
                    {{ $user->profile?->age() }} &middot; {{ $user->profile?->locationLabel() ?? 'Campus' }}
                </p>
            </div>
        </div>

        <p class="mt-4 text-[14px] leading-relaxed text-muted">
            See their photos and full profile. One payment, permanent for you.
        </p>

        <div class="mt-4 flex items-center justify-between gap-3">
            <x-coin-pill :amount="$price" />
            <span class="text-[13px] font-medium text-muted">Your balance: {{ number_format($balance) }}</span>
        </div>

        <div class="mt-5 space-y-3">
            @if (! $hasSubscribed)
                <a href="{{ route('plans') }}" class="btn" wire:navigate>Get coins to continue</a>
            @elseif ($balance < $price)
                <a href="{{ route('plans') }}" class="btn" wire:navigate>Top up coins</a>
            @else
                <x-ui.button type="button" wire:click="unlockProfile" wire:loading.attr="disabled" wire:target="unlockProfile">
                    <span wire:loading.remove wire:target="unlockProfile">Unlock for {{ number_format($price) }} coins</span>
                    <span wire:loading wire:target="unlockProfile">Unlocking&hellip;</span>
                </x-ui.button>
            @endif

            <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-sheet')">Not now</button>
        </div>
    @endif
</x-sheet>
