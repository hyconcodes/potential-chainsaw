@props(['name', 'title' => null])

<div
    x-data="{ open: false }"
    x-on:open-sheet.window="if ($event.detail?.name === '{{ $name }}') open = true"
    x-on:close-sheet.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50"
>
    <div class="absolute inset-0 bg-ink/40" x-on:click="open = false"></div>

    <div
        x-show="open"
        x-transition:enter="motion-safe:transition motion-safe:duration-300"
        x-transition:enter-start="translate-y-6 opacity-0"
        x-transition:enter-end="translate-y-0 opacity-100"
        x-on:keydown.escape.window="open = false"
        role="dialog"
        aria-modal="true"
        @if ($title) aria-label="{{ $title }}" @endif
        class="sheet absolute inset-x-0 bottom-0 z-10"
    >
        <div class="sheet-handle"></div>

        @if ($title)
            <h2 class="text-[22px] font-bold tracking-tight text-ink">{{ $title }}</h2>
        @endif

        {{ $slot }}
    </div>
</div>
