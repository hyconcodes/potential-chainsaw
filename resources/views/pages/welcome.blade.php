<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Welcome')] class extends Component
{
    //
};
?>

<div class="flex flex-1 flex-col justify-center py-10">
    <div class="wash -mx-6 rounded-card px-6 py-10">
        <x-brand-mark :size="56" :with-name="true" />

        <p class="mt-1 text-[13px] font-medium text-muted">(BAR-nee)</p>

        <h1 class="mt-6 max-w-[12ch] text-[32px] font-bold leading-tight tracking-tight text-ink">
            Meet people beyond your campus.
        </h1>

        <p class="mt-3 max-w-[34ch] text-[15px] leading-relaxed text-muted">
            Say hi, post freely, and keep your identity exactly as private as you want it.
        </p>
    </div>

    <div class="mt-8 space-y-3">
        @auth
            <a href="{{ route('home') }}" class="btn" wire:navigate>Open the app</a>
        @else
            <a href="{{ route('login') }}" class="btn" wire:navigate>Continue</a>

            <a href="{{ route('register') }}" class="flex h-11 items-center justify-center rounded-pill text-[15px] font-semibold text-brand-soft-ink" wire:navigate>
                New here? Create account
            </a>
        @endauth
    </div>

    <p class="mt-10 text-center text-[13px] text-muted">Installable, so it feels like an app.</p>
</div>
