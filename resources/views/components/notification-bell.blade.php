@props(['class' => ''])

@php
    $unread = auth()->check() ? auth()->user()->unreadNotifications()->count() : 0;
@endphp

<a
    href="{{ route('notifications.index') }}"
    wire:navigate
    @class(['icon-btn', $class])
    aria-label="{{ $unread > 0 ? 'Notifications, '.$unread.' unread' : 'Notifications' }}"
>
    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M18 9a6 6 0 1 0-12 0c0 5-2 6-2 6h16s-2-1-2-6" />
        <path d="M10.5 19a2 2 0 0 0 3 0" />
    </svg>

    @if ($unread > 0)
        <span aria-hidden="true" class="absolute -right-0.5 -top-0.5 grid min-w-4 place-items-center rounded-full bg-danger px-1 py-0.5 text-[9px] font-bold leading-none text-white">
            {{ $unread > 9 ? '9+' : $unread }}
        </span>
    @endif
</a>
