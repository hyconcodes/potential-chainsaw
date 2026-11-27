@props(['title', 'body'])

<div class="px-4 pt-safe">
    <header class="flex h-14 items-center">
        <x-brand-mark :size="36" :with-name="true" />
    </header>

    <div class="flex flex-col items-center px-2 pt-16 text-center">
        <div class="grid size-24 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
            <svg class="size-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 3.5 13.9 9l5.6 1.9-5.6 1.9L12 18.4l-1.9-5.6L4.5 10.9 10.1 9Z" />
                <path d="M18.5 4v3M17 5.5h3M5 17v2.5M3.75 18.25h2.5" />
            </svg>
        </div>

        <h1 class="mt-6 text-[24px] font-bold leading-tight tracking-tight text-ink">{{ $title }}</h1>

        <p class="mt-2 max-w-[32ch] text-[15px] leading-relaxed text-muted">{{ $body }}</p>

        <a href="{{ route('home') }}" class="chip chip-info mt-6" wire:navigate>
            Back to Home
        </a>
    </div>
</div>
