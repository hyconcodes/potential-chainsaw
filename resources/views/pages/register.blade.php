<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Create account')] class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function register(): void
    {
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = User::create($validated);

        Auth::login($user);
        session()->regenerate();

        $this->redirect('/home', navigate: true);
    }
};
?>

<div class="flex flex-1 flex-col justify-center py-8">
    <a href="{{ route('welcome') }}" class="icon-btn" aria-label="Back to welcome" wire:navigate>
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m15 5-7 7 7 7" />
        </svg>
    </a>

    <h1 class="mt-6 text-[28px] font-bold leading-tight tracking-tight text-ink">Create your account</h1>
    <p class="mt-2 text-[15px] text-muted">It takes a minute. You can set up your profile next.</p>

    <form wire:submit="register" class="mt-6 space-y-4">
        <x-ui.field
            name="name"
            label="Name"
            wire:model="name"
            autocomplete="name"
            autofocus
            required
        />

        <x-ui.field
            name="email"
            label="Email"
            type="email"
            wire:model="email"
            autocomplete="email"
            required
        />

        <x-ui.field
            name="password"
            label="Password"
            type="password"
            wire:model="password"
            autocomplete="new-password"
            required
        />

        <x-ui.field
            name="password_confirmation"
            label="Confirm password"
            type="password"
            wire:model="password_confirmation"
            autocomplete="new-password"
            required
        />

        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="register">
            <span wire:loading.remove wire:target="register">Create account</span>
            <span wire:loading wire:target="register">Creating&hellip;</span>
        </x-ui.button>
    </form>

    <p class="mt-6 text-center text-[13px] text-muted">
        Already have an account?
        <a href="{{ route('login') }}" class="font-semibold text-brand-soft-ink" wire:navigate>Log in</a>
    </p>
</div>
