@php
    $tabs = [
        ['route' => 'home', 'label' => 'Home', 'icon' => 'home'],
        ['route' => 'feed.index', 'label' => 'Feed', 'icon' => 'feed'],
        ['route' => 'crushes.index', 'label' => 'Crushes', 'icon' => 'crush'],
        ['route' => 'chats.index', 'label' => 'Chats', 'icon' => 'chat'],
        ['route' => 'me', 'label' => 'Me', 'icon' => 'user'],
    ];

    $unreadChats = auth()->check()
        ? app(\App\Services\ChatService::class)->unreadCount(auth()->user())
        : 0;

    $pendingCrushes = auth()->check()
        ? \App\Models\Crush::query()->pending()->receivedBy(auth()->user())->count()
        : 0;
@endphp

<nav
    class="fixed inset-x-4 bottom-dock z-40 mx-auto flex h-[68px] max-w-[448px] items-center justify-around rounded-pill bg-white px-2 shadow-lift"
    aria-label="Main"
>
    @foreach ($tabs as $tab)
        @php($active = request()->routeIs($tab['route']))

        <a
            href="{{ route($tab['route']) }}"
            wire:navigate
            @if ($active) aria-current="page" @endif
            @class([
                'relative flex h-12 items-center justify-center gap-2 rounded-pill text-[13px] font-semibold transition active:scale-95',
                'bg-accent px-4 text-accent-ink' => $active,
                'w-12 text-muted hover:text-ink' => ! $active,
            ])
        >
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                @switch($tab['icon'])
                    @case('home')
                        <path d="M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-4.5v-6h-5v6H5a1 1 0 0 1-1-1Z" />
                        @break
                    @case('feed')
                        <path d="M6 4h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" />
                        <path d="M8 9h8M8 13h8M8 17h5" />
                        @break
                    @case('crush')
                        <path d="M12 20s-7-4.5-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.5 12 20 12 20Z" />
                        @break
                    @case('chat')
                        <path d="M20 11.5a7.5 7.5 0 0 1-11 6.6L4 20l1.4-4.4A7.5 7.5 0 1 1 20 11.5Z" />
                        @break
                    @case('user')
                        <circle cx="12" cy="8" r="3.5" />
                        <path d="M5 20a7 7 0 0 1 14 0" />
                        @break
                @endswitch
            </svg>

            <span class="sr-only">{{ $tab['label'] }}</span>
            @if ($active)
                <span aria-hidden="true">{{ $tab['label'] }}</span>
            @endif

            @if ($tab['route'] === 'chats.index' && $unreadChats > 0)
                <span class="absolute -right-0.5 -top-0.5 grid size-4 place-items-center rounded-full bg-danger text-[9px] font-bold text-white">
                    {{ $unreadChats > 9 ? '9+' : $unreadChats }}
                </span>
            @endif

            @if ($tab['route'] === 'crushes.index' && $pendingCrushes > 0)
                <span class="absolute -right-0.5 -top-0.5 grid size-4 place-items-center rounded-full bg-brand-soft text-[9px] font-bold text-brand-soft-ink">
                    {{ $pendingCrushes > 9 ? '9+' : $pendingCrushes }}
                </span>
            @endif
        </a>
    @endforeach
</nav>
