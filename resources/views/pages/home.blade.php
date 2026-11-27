<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Home')] class extends Component
{
    //
};
?>

<div>
    <header class="flex items-center justify-between px-4 pt-safe">
        <div class="flex h-14 items-center">
            <x-brand-mark :size="36" :with-name="true" />
        </div>

        <a href="{{ route('me') }}" class="icon-btn" aria-label="Your profile" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="8" r="3.5" />
                <path d="M5 20a7 7 0 0 1 14 0" />
            </svg>
        </a>
    </header>

    <section class="wash px-6 pb-10 pt-2">
        <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Welcome back</p>

        <h1 class="mt-2 text-[32px] font-bold leading-tight tracking-tight text-ink">
            Hey, {{ explode(' ', auth()->user()->name)[0] }}
        </h1>

        <p class="mt-3 max-w-[32ch] text-[15px] leading-relaxed text-muted">
            Your account is set up and the app shell is ready to install.
        </p>
    </section>

    <main class="space-y-3 px-4 pt-4">
        <div class="card p-5">
            <h2 class="text-[18px] font-semibold text-ink">Discover is on the way</h2>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">
                We're putting the finishing touches on the campus grid. Soon you'll be able to browse people,
                say hi, and keep your identity as private as you like.
            </p>
        </div>

        <div class="card p-5">
            <div class="flex items-center gap-2">
                <span class="chip chip-info">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3v18M3 12h18" />
                    </svg>
                    Install
                </span>
            </div>

            <h2 class="mt-3 text-[18px] font-semibold text-ink">Add it to your home screen</h2>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">
                Use your browser's install or "Add to Home Screen" option to open it full screen, like a native app.
            </p>
        </div>
    </main>
</div>
