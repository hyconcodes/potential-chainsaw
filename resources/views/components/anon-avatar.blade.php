@props(['size' => 40])

<span
    {{ $attributes->class('relative grid shrink-0 place-items-center rounded-full bg-ink text-white ring-2 ring-white shadow-soft') }}
    style="width: {{ $size }}px; height: {{ $size }}px;"
>
    <span class="font-bold leading-none" style="font-size: {{ round($size * 0.4) }}px;">U</span>

    <span
        class="absolute -bottom-0.5 -right-0.5 grid size-4 place-items-center rounded-full bg-white shadow-soft"
        aria-hidden="true"
    >
        <img src="{{ asset('icons/icon-32x32.png') }}" alt="" class="size-3" width="12" height="12">
    </span>

    <span class="sr-only">Anonymous</span>
</span>
