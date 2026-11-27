@props(['size' => 40, 'withName' => false])

<span {{ $attributes->class('inline-flex items-center gap-2.5') }}>
    <span
        class="grid shrink-0 place-items-center rounded-tile bg-accent font-bold text-accent-ink"
        style="width: {{ $size }}px; height: {{ $size }}px; font-size: {{ round($size * 0.42) }}px;"
        aria-hidden="true"
    >{{ mb_substr(config('app.name'), 0, 1) }}</span>

    @if ($withName)
        <span class="text-[20px] font-bold tracking-tight text-ink">{{ config('app.name') }}</span>
    @endif
</span>
