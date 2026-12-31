@props(['user', 'conversationId' => null])

@php
    $profile = $user->profile;
    $age = $profile?->age();
    $school = $profile?->school?->shortLabel() ?? 'Student';
    $location = $profile?->locationLabel() ?? 'Campus';
    $campusEnabled = (bool) app(\App\Services\SettingsService::class)->get('campus_verification_enabled');
@endphp

<article {{ $attributes->class('flex flex-col rounded-tile border border-line/70 bg-white p-2 shadow-soft') }}>
    <a
        href="{{ route('profiles.show', $user->username) }}"
        wire:navigate
        class="relative block overflow-hidden rounded-tile bg-chip"
        aria-label="Open &#64;{{ $user->username }}"
    >
        <x-user-avatar :user="$user" :size="104" shape="tile" fluid />
    </a>

    <div class="mt-2 min-w-0 px-1">
        <p class="flex min-w-0 items-center gap-1 text-[14px] font-bold leading-tight text-ink">
            <span class="truncate">&#64;{{ $user->username }}@if ($age !== null), {{ $age }}@endif</span>

            @if ($campusEnabled && $user->isCampusVerified())
                <svg class="size-3.5 shrink-0 text-success" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m5 13 4 4L19 7" />
                </svg>
                <span class="sr-only">Campus verified</span>
            @endif
        </p>
        <p class="mt-0.5 truncate text-[12px] leading-tight text-muted">
            {{ $school }} &middot; {{ $location }}
        </p>
    </div>

    @if ($conversationId)
        <a
            href="{{ route('chats.show', $conversationId) }}"
            wire:navigate
            class="mt-2 flex h-11 w-full items-center justify-center gap-2 rounded-pill bg-brand-soft text-[14px] font-semibold text-brand-soft-ink transition active:scale-[.98]"
        >
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 11.5a7.5 7.5 0 0 1-11 6.6L4 20l1.4-4.4A7.5 7.5 0 1 1 20 11.5Z" />
            </svg>
            Chat
        </a>
    @else
        <button
            type="button"
            wire:click="openCrush({{ $user->getKey() }})"
            wire:loading.attr="disabled"
            wire:target="openCrush"
            class="mt-2 flex h-11 w-full items-center justify-center gap-2 rounded-pill bg-accent text-[14px] font-semibold text-accent-ink transition active:scale-[.98] disabled:opacity-60"
        >
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 20s-7-4.5-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.5 12 20 12 20Z" />
            </svg>
            Crush
        </button>
    @endif
</article>
