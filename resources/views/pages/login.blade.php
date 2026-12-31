<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Log in')] class extends Component
{
    public string $username = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate([
            'username' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
        ]);

        $this->username = Str::lower(trim($this->username));
        $throttleKey = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'username' => 'Too many attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ]);
        }

        if (! Auth::attempt(['username' => $this->username, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'username' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        session()->regenerate();

        $user = Auth::user();

        if (! $user->isActive()) {
            $message = $user->isBanned()
                ? 'This account has been banned.'
                : 'This account is suspended. Contact support if you think this is a mistake.';

            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();

            throw ValidationException::withMessages(['username' => $message]);
        }

        if (! $user->hasVerifiedEmail()) {
            $this->redirect(route('verification.notice'), navigate: true);

            return;
        }

        if (! $user->isAdmin() && ! $user->isOnboarded()) {
            $this->redirect(route('onboarding'), navigate: true);

            return;
        }

        $this->redirectIntended('/home', navigate: true);
    }

    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->username).'|'.request()->ip());
    }
};
?>

<div class="flex flex-1 flex-col justify-center py-8">
    <a href="{{ route('welcome') }}" class="icon-btn" aria-label="Back to welcome" wire:navigate>
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m15 5-7 7 7 7" />
        </svg>
    </a>

    <h1 class="mt-6 text-[28px] font-bold leading-tight tracking-tight text-ink">Welcome back</h1>
    <p class="mt-2 text-[15px] text-muted">Log in to pick up where you left off.</p>

    @if (session('status'))
        <p class="mt-4 rounded-card bg-brand-soft px-4 py-3 text-[13px] font-medium text-brand-soft-ink" role="status">
            {{ session('status') }}
        </p>
    @endif

    <form wire:submit="login" class="mt-6 space-y-4">
        <x-ui.field
            name="username"
            label="Username"
            wire:model="username"
            autocomplete="username"
            autocapitalize="none"
            spellcheck="false"
            autofocus
            required
        />

        <x-ui.field
            name="password"
            label="Password"
            type="password"
            wire:model="password"
            autocomplete="current-password"
            required
        />

        <div class="flex items-center justify-between gap-3">
            <label class="flex min-h-11 cursor-pointer items-center gap-2 text-[13px] font-medium text-muted">
                <input type="checkbox" wire:model="remember" class="size-4 rounded border-line text-accent focus:ring-accent">
                Remember me
            </label>

            <a href="{{ route('password.request') }}" class="text-[13px] font-semibold text-brand-soft-ink" wire:navigate>
                Forgot password?
            </a>
        </div>

        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="login">
            <span wire:loading.remove wire:target="login">Log in</span>
            <span wire:loading wire:target="login">Logging in&hellip;</span>
        </x-ui.button>
    </form>

    <p class="mt-6 text-center text-[13px] text-muted">
        New here?
        <a href="{{ route('register') }}" class="font-semibold text-brand-soft-ink" wire:navigate>Create account</a>
    </p>
</div>
