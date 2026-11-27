@props(['amount' => 0])

<span {{ $attributes->class('coin-pill') }}>
    <svg class="size-4 shrink-0 text-coin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="8.5" />
        <path d="M12 7.5v9M9.5 9.8h5M9.5 14.2h5" />
    </svg>

    {{ number_format((int) $amount) }}
</span>
