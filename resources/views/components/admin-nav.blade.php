@php
    $links = [
        ['route' => 'admin.dashboard', 'label' => 'Dashboard', 'icon' => 'grid'],
        ['route' => 'admin.reports', 'label' => 'Reports', 'icon' => 'flag'],
        ['route' => 'admin.users', 'label' => 'Users', 'icon' => 'users'],
        ['route' => 'admin.email', 'label' => 'Compose', 'icon' => 'mail'],
        ['route' => 'admin.plans', 'label' => 'Plans', 'icon' => 'coin'],
        ['route' => 'admin.settings', 'label' => 'Settings', 'icon' => 'sliders'],
        ['route' => 'admin.avatars', 'label' => 'Avatars', 'icon' => 'image'],
        ['route' => 'admin.schools', 'label' => 'Schools', 'icon' => 'school'],
        ['route' => 'admin.campus-domains', 'label' => 'Campus domains', 'icon' => 'globe'],
        ['route' => 'admin.school-verifications', 'label' => 'Campus verified', 'icon' => 'shield'],
        ['route' => 'admin.withdrawals', 'label' => 'Withdrawals', 'icon' => 'bank'],
        ['route' => 'admin.ledger', 'label' => 'Ledger', 'icon' => 'book'],
        ['route' => 'admin.crushes', 'label' => 'Crushes', 'icon' => 'heart'],
        ['route' => 'admin.crush-types', 'label' => 'Crush types', 'icon' => 'sparkles'],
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
                            @case('shield')
                                <path d="M12 3.5 19 6v6c0 4-3 7-7 8.5C8 19 5 16 5 12V6l7-2.5Z" />
                                <path d="m9 12 2 2 4-4" />
                                @break
                            @case('bank')
                                <path d="M4 9.5 12 4l8 5.5M5.5 10v7M9.5 10v7M14.5 10v7M18.5 10v7M4 20h16" />
                                @break
                            @case('book')
                                <path d="M5 4.5A1.5 1.5 0 0 1 6.5 3H19v18H6.5A1.5 1.5 0 0 1 5 19.5v-15Z" />
                                <path d="M9 7h6M9 11h6" />
                                @break
                            @case('unlock')
                                <rect x="5" y="10" width="14" height="10" rx="2" />
                                <path d="M8 10V7a4 4 0 0 1 7.5-2" />
                                @break
                            @case('heart')
                                <path d="M12 20s-7-4.4-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.6 12 20 12 20Z" />
                                @break
                            @case('sparkles')
                                <path d="M12 3.5 13.6 8l4.4 1.6-4.4 1.6L12 15.5l-1.6-4.3L6 9.6 10.4 8 12 3.5Z" />
                                <path d="M18.5 14.5v4M16.5 16.5h4" />
                                @break
                            @case('globe')
                                <circle cx="12" cy="12" r="8.5" />
                                <path d="M3.5 12h17M12 3.5c2.2 2.3 3.4 5.2 3.4 8.5S14.2 18.2 12 20.5C9.8 18.2 8.6 15.3 8.6 12S9.8 5.8 12 3.5Z" />
                                @break
                            @case('mail')
                                <rect x="3.5" y="5.5" width="17" height="13" rx="2.5" />
                                <path d="m4.5 7 7.5 6 7.5-6" />
                                @break
                            @case('flag')
                                <path d="M5 21V4M5 4h11l-1.5 4L16 12H5" />
                                @break
                            @case('users')
                                <circle cx="9" cy="8" r="3.5" />
                                <path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 5.2a3.5 3.5 0 0 1 0 6.6M17.5 14a5.5 5.5 0 0 1 4 5.5" />
                                @break
                        @endswitch
                    </svg>

                    {{ $link['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
