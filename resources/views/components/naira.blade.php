@props(['kobo' => 0, 'decimals' => null])

@php
    $kobo = (int) $kobo;
    $decimals ??= $kobo % 100 === 0 ? 0 : 2;
@endphp

<span {{ $attributes }}>₦{{ number_format($kobo / 100, $decimals) }}</span>
