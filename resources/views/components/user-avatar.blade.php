@props(['user', 'size' => 56, 'shape' => 'circle', 'fluid' => false])

@php
    $avatar = app(\App\Support\MediaVisibility::class)->avatarFor(auth()->user(), $user);
    $height = $shape === 'stadium' ? (int) round($size * 1.3) : $size;
    $style = $fluid ? '' : "width: {$size}px; height: {$height}px;";
@endphp

<div
    {{ $attributes->class([
        'relative shrink-0',
        'w-full aspect-square' => $fluid,
    ]) }}
    @if ($style !== '') style="{{ $style }}" @endif
>
    <div @class([
        'size-full overflow-hidden bg-chip ring-2 ring-white shadow-soft',
        'rounded-full' => $shape === 'circle',
        'rounded-tile' => $shape === 'tile',
        'rounded-pill' => $shape === 'stadium',
    ])>
        @if ($avatar->url)
            <img src="{{ $avatar->url }}" alt="" class="size-full object-cover" loading="lazy" decoding="async">
        @else
            <div @class(['grid size-full place-items-center font-bold text-white', $avatar->gradientClass])>
                {{ $avatar->initial }}
            </div>
        @endif
    </div>

    @if ($avatar->locked)
        <span class="absolute -bottom-1 -left-1 grid size-6 place-items-center rounded-full bg-white text-ink shadow-soft">
            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="5" y="10" width="14" height="10" rx="2.5" />
                <path d="M8.5 10V7.5a3.5 3.5 0 0 1 7 0V10" />
            </svg>
            <span class="sr-only">Private profile, locked</span>
        </span>
    @endif
</div>
