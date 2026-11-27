<?php

use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Home')] class extends Component
{
    #[Computed]
    public function user(): \App\Models\User
    {
        return auth()->user()->fresh(['profile']);
    }
};
?>

<div>
    <header class="flex items-center justify-between px-4 pt-safe">
        <div class="flex h-14 items-center">
            <x-brand-mark :size="36" :with-name="true" />
        </div>

        <a
            href="{{ $this->user->isAdmin() ? route('admin.dashboard') : route('profiles.show', $this->user->username) }}"
            class="icon-btn"
            aria-label="{{ $this->user->isAdmin() ? 'Admin dashboard' : 'Your profile' }}"
            wire:navigate
        >
            <x-user-avatar :user="$this->user" :size="40" />
        </a>
    </header>

    <section class="wash px-6 pb-10 pt-2">
        <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Welcome back</p>

        <h1 class="mt-2 text-[32px] font-bold leading-tight tracking-tight text-ink">
            Hey, {{ $this->user->username }}
        </h1>

        <p class="mt-3 max-w-[32ch] text-[15px] leading-relaxed text-muted">
            @if ($this->user->profile?->isPrivate())
                You&rsquo;re private. People see your avatar until they unlock you.
            @else
                Your account is set up and the app shell is ready to install.
            @endif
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

        @if ($this->user->isAdmin() && ! $this->user->isOnboarded())
            <a href="{{ route('admin.dashboard') }}" class="card flex items-center gap-4 p-5" wire:navigate>
                <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3.5 4.5 6v6c0 4.2 3 7.1 7.5 8.5 4.5-1.4 7.5-4.3 7.5-8.5V6L12 3.5Z" />
                        <path d="m9 12 2 2 4-4" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <h2 class="text-[18px] font-semibold text-ink">Admin dashboard</h2>
                    <p class="mt-1 text-[14px] text-muted">Manage settings, plans, avatars, schools and the audit log.</p>
                </div>

                <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </a>
        @else
            <a href="{{ route('profiles.show', $this->user->username) }}" class="card flex items-center gap-4 p-5" wire:navigate>
                <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="3.5" />
                        <path d="M5 20a7 7 0 0 1 14 0" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <h2 class="text-[18px] font-semibold text-ink">View your profile</h2>
                    <p class="mt-1 text-[14px] text-muted">See exactly what others see, and add more photos.</p>
                </div>

                <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </a>
        @endif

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
