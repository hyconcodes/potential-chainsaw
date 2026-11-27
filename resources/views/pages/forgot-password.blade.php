<?php

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Reset password')] class extends Component
{
    public string $email = '';

    public function sendResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $this->email = Str::lower(trim($this->email));

        Password::sendResetLink(['email' => $this->email]);

        session()->flash(
            'status',
            'If that email is registered, a reset link is on its way. Check your inbox and spam folder.',
        );

        $this->reset('email');
    }
};
?>

<div class="flex flex-1 flex-col justify-center py-8">
    <a href="{{ route('login') }}" class="icon-btn" aria-label="Back to log in" wire:navigate>
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m15 5-7 7 7 7" />
        </svg>
    </a>

    <h1 class="mt-6 text-[28px] font-bold leading-tight tracking-tight text-ink">Forgot your password?</h1>
    <p class="mt-2 text-[15px] text-muted">Enter your email and we'll send you a reset link.</p>

    @if (session('status'))
        <p class="mt-4 rounded-card bg-brand-soft px-4 py-3 text-[13px] font-medium text-brand-soft-ink" role="status">
            {{ session('status') }}
        </p>
    @endif

    <form wire:submit="sendResetLink" class="mt-6 space-y-4">
        <x-ui.field
            name="email"
            label="Email"
            type="email"
            wire:model="email"
            autocomplete="email"
            autofocus
            required
        />

        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="sendResetLink">
            <span wire:loading.remove wire:target="sendResetLink">Email me a link</span>
            <span wire:loading wire:target="sendResetLink">Sending&hellip;</span>
        </x-ui.button>
    </form>
</div>
