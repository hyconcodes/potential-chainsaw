@props(['user', 'distanceLabel' => null, 'conversationId' => null, 'hasPendingCrush' => false])

@php($profile = $user->profile)

<article {{ $attributes->class('flex flex-col rounded-tile bg-white p-1.5 shadow-soft') }}>
    <a
        href="{{ route('profiles.show', $user->username) }}"
        wire:navigate
        class="relative block"
        aria-label="Open &#64;{{ $user->username }}"
    >
        <x-user-avatar :user="$user" :size="104" shape="tile" fluid />
    </a>

    <p class="mt-1.5 truncate px-0.5 text-[12px] font-semibold leading-tight text-ink">&#64;{{ $user->username }}</p>

    <div class="mt-1 rounded-thumb bg-brand-soft px-1.5 py-1 text-[11px] font-semibold leading-tight text-brand-soft-ink">
        <p class="truncate">
            {{ $profile?->age() ?? '—' }}@if ($distanceLabel) &middot; {{ $distanceLabel }} @endif
        </p>
        <p class="truncate">{{ $profile?->locationLabel() ?? 'Campus' }}</p>
        <p class="truncate font-medium">{{ $profile?->work ?: ($profile?->school?->name ?? 'Student') }}</p>
    </div>

    @if ($conversationId)
        <a
            href="{{ route('chats.show', $conversationId) }}"
            wire:navigate
            class="relative mt-1.5 flex h-9 w-full items-center justify-center gap-1 rounded-pill bg-accent text-[13px] font-semibold text-accent-ink transition active:scale-[.97]"
        >
            Chat
        </a>
    @elseif ($hasPendingCrush)
        <span class="relative mt-1.5 flex h-9 w-full items-center justify-center gap-1 rounded-pill bg-chip text-[13px] font-semibold text-muted">
            Crush pending
        </span>
    @else
        <button
            type="button"
            wire:click="openCrush({{ $user->getKey() }})"
            wire:loading.attr="disabled"
            wire:target="openCrush"
            class="relative mt-1.5 flex h-9 w-full items-center justify-center gap-1 rounded-pill bg-accent text-[13px] font-semibold text-accent-ink transition active:scale-[.97] disabled:opacity-60"
        >
            <svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 20s-7-4.5-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.5 12 20 12 20Z" />
            </svg>
            Crush
        </button>
    @endif
</article>
