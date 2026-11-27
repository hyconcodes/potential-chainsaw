@props(['media', 'canView' => true])

@if ($canView)
    <x-user-media :media="$media" {{ $attributes }} />
@else
    <div {{ $attributes->class('relative grid place-items-center overflow-hidden rounded-thumb bg-chip p-4 text-center') }}>
        <span class="grid size-9 place-items-center rounded-full bg-white text-muted shadow-soft">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="5" y="10" width="14" height="10" rx="2.5" />
                <path d="M8.5 10V7.5a3.5 3.5 0 0 1 7 0V10" />
            </svg>
        </span>

        <p class="mt-1 text-[12px] font-medium text-muted">Unlock to view</p>
    </div>
@endif
