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
</div>
