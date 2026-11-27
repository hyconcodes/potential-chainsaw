@props(['label' => null])

<label {{ $attributes->only('class')->class('inline-flex cursor-pointer items-center gap-3') }}>
    <input type="checkbox" {{ $attributes->except('class') }} class="peer sr-only">

    <span
        aria-hidden="true"
        class="relative h-8 w-[52px] shrink-0 rounded-pill bg-chip transition after:absolute after:left-1 after:top-1 after:size-6 after:rounded-pill after:bg-white after:shadow-soft after:transition peer-checked:bg-accent peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2 peer-disabled:opacity-50"
    ></span>

    @if ($label)
        <span class="text-[15px] font-medium text-ink">{{ $label }}</span>
    @endif
</label>
