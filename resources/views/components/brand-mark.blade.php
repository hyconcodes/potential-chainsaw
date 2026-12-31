@props(['size' => 40, 'withName' => false])

<span {{ $attributes->class('inline-flex items-center gap-2.5') }}>
    <img
        src="{{ asset('logo/barnee-mark.svg') }}"
        alt="{{ $withName ? '' : config('app.name') }}"
        width="{{ $size }}"
        height="{{ $size }}"
        class="shrink-0 object-contain"
        decoding="async"
        draggable="false"
        @if ($withName) aria-hidden="true" @endif
    >

    @if ($withName)
        <span class="text-[20px] font-bold tracking-tight text-ink">{{ config('app.name') }}</span>
    @endif
</span>
