<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Me')] class extends Component
{
    //
};
?>

<div>
    <header class="flex h-14 items-center px-4 pt-safe">
        <x-brand-mark :size="36" :with-name="true" />
    </header>

    <section class="wash px-6 pb-8 pt-2">
        <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-[28px] font-bold text-brand-soft-ink" aria-hidden="true">
            {{ mb_substr(auth()->user()->name, 0, 1) }}
        </div>

        <h1 class="mt-4 text-[24px] font-bold leading-tight tracking-tight text-ink">{{ auth()->user()->name }}</h1>
        <p class="mt-1 text-[15px] text-muted">{{ auth()->user()->email }}</p>

        <span class="chip mt-3">{{ auth()->user()->role->label() }}</span>
    </section>

    <main class="space-y-3 px-4 pt-4">
        <a href="{{ route('plans') }}" class="card flex items-center gap-4 p-5" wire:navigate>
            <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-coin-soft text-coin-ink" aria-hidden="true">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="8.5" />
                    <path d="M12 7.5v9M9.5 9.8h5M9.5 14.2h5" />
                </svg>
            </div>

            <div class="min-w-0 flex-1">
                <h2 class="text-[18px] font-semibold text-ink">Coins and plans</h2>
                <p class="mt-1 text-[14px] text-muted">
                    {{ number_format(auth()->user()->wallet?->total() ?? 0) }} coins in your wallet
                </p>
            </div>

            <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m9 6 6 6-6 6" />
            </svg>
        </a>

        <div class="card p-5">
            <h2 class="text-[18px] font-semibold text-ink">Your profile</h2>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">
                Photos, your bio and privacy settings arrive with onboarding. For now your account is ready to go.
            </p>
        </div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="btn btn-secondary">Log out</button>
        </form>
    </main>
</div>
