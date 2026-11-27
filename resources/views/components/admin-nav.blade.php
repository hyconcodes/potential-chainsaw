@php
    $links = [
        ['route' => 'admin.dashboard', 'label' => 'Dashboard', 'icon' => 'grid'],
        ['route' => 'admin.plans', 'label' => 'Plans', 'icon' => 'coin'],
        ['route' => 'admin.settings', 'label' => 'Settings', 'icon' => 'sliders'],
        ['route' => 'admin.avatars', 'label' => 'Avatars', 'icon' => 'image'],
        ['route' => 'admin.schools', 'label' => 'Schools', 'icon' => 'school'],
        ['route' => 'admin.audit-log', 'label' => 'Audit log', 'icon' => 'list'],
    ];
@endphp

<nav aria-label="Admin" class="lg:w-56 lg:shrink-0">
    <ul class="flex gap-2 overflow-x-auto pb-1 lg:flex-col lg:overflow-visible lg:pb-0">
        @foreach ($links as $link)
            @php($active = request()->routeIs($link['route']))

            <li class="shrink-0 lg:w-full">
                <a
                    href="{{ route($link['route']) }}"
                    wire:navigate
                    @if ($active) aria-current="page" @endif
                    @class([
                        'flex h-11 items-center gap-2.5 rounded-pill px-4 text-[14px] font-semibold transition active:scale-[.98]',
                        'bg-accent text-accent-ink shadow-cta' => $active,
                        'bg-white text-muted shadow-soft hover:text-ink' => ! $active,
                    ])
                >
                    <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        @switch($link['icon'])
                            @case('grid')
                                <rect x="3.5" y="3.5" width="7" height="7" rx="2" />
                                <rect x="13.5" y="3.5" width="7" height="7" rx="2" />
                                <rect x="3.5" y="13.5" width="7" height="7" rx="2" />
                                <rect x="13.5" y="13.5" width="7" height="7" rx="2" />
                                @break
                            @case('coin')
                                <circle cx="12" cy="12" r="8.5" />
                                <path d="M14.5 9.2a3 3 0 0 0-5 1.3c0 3 5 1.5 5 4.3a3 3 0 0 1-5 1.3M12 7.5v9" />
                                @break
                            @case('sliders')
                                <path d="M4 7h10M18 7h2M4 17h4M12 17h8M4 12h6M14 12h6" />
                                <circle cx="16" cy="7" r="2" />
                                <circle cx="10" cy="17" r="2" />
                                <circle cx="12" cy="12" r="2" />
                                @break
                            @case('image')
                                <rect x="3.5" y="4.5" width="17" height="15" rx="3" />
                                <circle cx="9" cy="10" r="1.75" />
                                <path d="m5 17 4.5-4.5 3.5 3.5 2.5-2.5L20 17" />
                                @break
                            @case('school')
                                <path d="m12 3.5 9 4.5-9 4.5-9-4.5 9-4.5Z" />
                                <path d="M7 10.5V16c0 1.4 2.2 2.5 5 2.5s5-1.1 5-2.5v-5.5" />
                                @break
                            @case('list')
                                <path d="M8 6h12M8 12h12M8 18h12" />
                                <circle cx="4" cy="6" r="1" fill="currentColor" stroke="none" />
                                <circle cx="4" cy="12" r="1" fill="currentColor" stroke="none" />
                                <circle cx="4" cy="18" r="1" fill="currentColor" stroke="none" />
                                @break
                        @endswitch
                    </svg>

                    {{ $link['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
