<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Choose a new password')] class extends Component
{
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function resetPassword(): void
    {
        $this->email = Str::lower(trim($this->email));

        $this->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            [
                'email' => $this->email,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));

                Auth::login($user);
            },
        );

        if ($status !== Password::PasswordReset) {
            $this->addError('email', __($status));

            return;
        }

        session()->regenerate();

        $user = Auth::user();

        if (! $user->hasVerifiedEmail()) {
            $this->redirect(route('verification.notice'), navigate: true);

            return;
        }

        if (! $user->isAdmin() && ! $user->isOnboarded()) {
            $this->redirect(route('onboarding'), navigate: true);

            return;
        }

        $this->redirect('/home', navigate: true);
    }
};
?>

<div class="flex flex-1 flex-col justify-center py-8">
    <a href="{{ route('login') }}" class="icon-btn" aria-label="Back to log in" wire:navigate>
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m15 5-7 7 7 7" />
        </svg>
    </a>

    <h1 class="mt-6 text-[28px] font-bold leading-tight tracking-tight text-ink">Choose a new password</h1>
    <p class="mt-2 text-[15px] text-muted">Make it something only you would know.</p>

    <form wire:submit="resetPassword" class="mt-6 space-y-4">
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
            label="New password"
            type="password"
            wire:model="password"
            autocomplete="new-password"
            autofocus
            required
        />

        <x-ui.field
            name="password_confirmation"
            label="Confirm new password"
            type="password"
            wire:model="password_confirmation"
            autocomplete="new-password"
            required
        />

        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="resetPassword">
            <span wire:loading.remove wire:target="resetPassword">Save new password</span>
            <span wire:loading wire:target="resetPassword">Saving&hellip;</span>
        </x-ui.button>
    </form>
</div>
