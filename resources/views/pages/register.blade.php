<?php

use App\Enums\Gender;
use App\Enums\OtpPurpose;
use App\Models\Profile;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Create account')] class extends Component
{
    public string $username = '';

    public string $email = '';

    public string $date_of_birth = '';

    public string $gender = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function register(OtpService $otp): void
    {
        $this->username = Str::lower(trim($this->username));
        $this->email = Str::lower(trim($this->email));

        $adultCutoff = now()->subYears(18)->toDateString();

        $validated = $this->validate([
            'username' => [
                'required',
                'string',
                'min:3',
                'max:20',
                'regex:/^[a-z0-9_]+$/',
                Rule::notIn(['admin', 'barnee', 'help', 'login', 'me', 'register', 'support', 'u']),
                'unique:users,username',
            ],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'date_of_birth' => ['required', 'date', 'after:1900-01-01', 'before_or_equal:'.$adultCutoff],
            'gender' => ['required', Rule::enum(Gender::class)],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'username.regex' => 'Use letters, numbers and underscores only.',
            'date_of_birth.before_or_equal' => 'You must be at least 18 to join.',
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['username'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            Profile::create([
                'user_id' => $user->getKey(),
                'gender' => $validated['gender'],
                'date_of_birth' => $validated['date_of_birth'],
            ]);

            return $user;
        });

        Auth::login($user);
        session()->regenerate();

        $otp->send($user->email, OtpPurpose::EmailVerification);

        $this->redirect(route('verification.notice'), navigate: true);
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
    <p class="mt-2 text-[15px] text-muted">Pick a username, then we&rsquo;ll verify your email.</p>

    <form wire:submit="register" class="mt-6 space-y-4">
        <div>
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
            <p class="mt-1.5 text-[12px] text-muted">Letters, numbers and underscores. This cannot be changed later.</p>
        </div>

        <x-ui.field
            name="email"
            label="Email"
            type="email"
            wire:model="email"
            autocomplete="email"
            required
        />

        <x-ui.field
            name="date_of_birth"
            label="Date of birth"
            type="date"
            wire:model="date_of_birth"
            autocomplete="bday"
            max="{{ now()->subYears(18)->toDateString() }}"
            required
        />

        <div>
            <p class="mb-1.5 text-[13px] font-semibold text-ink">Gender</p>

            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Gender">
                @foreach (\App\Enums\Gender::cases() as $option)
                    <label class="cursor-pointer">
                        <input type="radio" wire:model="gender" value="{{ $option->value }}" class="peer sr-only">

                        <span @class([
                            'flex h-[52px] items-center justify-center rounded-pill bg-surface text-[15px] font-semibold text-muted ring-1 ring-line transition',
                            'peer-checked:bg-accent peer-checked:text-accent-ink peer-checked:ring-accent',
                            'peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2',
                        ])>
                            {{ $option->label() }}
                        </span>
                    </label>
                @endforeach
            </div>

            @error('gender')
                <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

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

        <p class="text-[12px] leading-relaxed text-muted">
            By joining you confirm you are 18 or older and agree to keep the community safe. Sexual content and solicitation are not allowed.
        </p>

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
