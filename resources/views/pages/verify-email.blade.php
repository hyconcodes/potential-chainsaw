<?php

use App\Enums\OtpPurpose;
use App\Services\OtpService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Verify your email')] class extends Component
{
    public string $code = '';

    public int $resendIn = 0;

    public function mount(OtpService $otp): void
    {
        if (auth()->user()->hasVerifiedEmail()) {
            $this->redirect(route('onboarding'), navigate: true);

            return;
        }

        $this->resendIn = $otp->resendAvailableIn(auth()->user()->email);
    }

    public function verify(OtpService $otp): void
    {
        $this->validate([
            'code' => ['required', 'digits:6'],
        ]);

        if (! $otp->verify(auth()->user()->email, $this->code, OtpPurpose::EmailVerification)) {
            $this->code = '';

            $this->addError('code', 'That code is not correct or has expired. Try again.');

            return;
        }

        auth()->user()->markEmailAsVerified();

        $this->redirect(route('onboarding'), navigate: true);
    }

    public function resend(OtpService $otp): void
    {
        $wait = $otp->send(auth()->user()->email, OtpPurpose::EmailVerification);

        if ($wait > 0) {
            $this->resendIn = $wait;

            $this->dispatch('resend-started', seconds: $wait);
            $this->dispatch('toast', message: 'Please wait '.$wait.' seconds before asking again.');

            return;
        }

        $this->resendIn = OtpService::RESEND_SECONDS;

        $this->dispatch('resend-started', seconds: $this->resendIn);
        $this->dispatch('toast', message: 'A new code is on its way.');
    }

    public function maskedEmail(): string
    {
        [$name, $domain] = explode('@', auth()->user()->email, 2);

        $visible = mb_substr($name, 0, 1);

        return $visible.str_repeat('*', max(1, mb_strlen($name) - 1)).'@'.$domain;
    }
};
?>

<div class="flex flex-1 flex-col justify-center py-8">
    <div class="grid size-14 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
        <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3.5" y="5.5" width="17" height="13" rx="3" />
            <path d="m4.5 7.5 7.5 5 7.5-5" />
        </svg>
    </div>

    <h1 class="mt-6 text-[28px] font-bold leading-tight tracking-tight text-ink">Check your email</h1>
    <p class="mt-2 text-[15px] leading-relaxed text-muted">
        We sent a six-digit code to
        <span class="font-semibold text-ink">{{ $this->maskedEmail() }}</span>.
    </p>

    <form wire:submit="verify" class="mt-6 space-y-4">
        <div>
            <label for="code" class="mb-1.5 block text-[13px] font-semibold text-ink">Verification code</label>

            <input
                id="code"
                type="text"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="6"
                autocomplete="one-time-code"
                wire:model="code"
                class="field text-center text-[26px] font-bold tracking-[0.45em]"
                @error('code') aria-invalid="true" aria-describedby="code-error" @enderror
                required
            >

            @error('code')
                <p id="code-error" class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="verify">
            <span wire:loading.remove wire:target="verify">Verify email</span>
            <span wire:loading wire:target="verify">Checking&hellip;</span>
        </x-ui.button>
    </form>

    <div
        class="mt-4 text-center text-[13px] text-muted"
        x-data="{ seconds: {{ $resendIn }} }"
        x-on:resend-started.window="seconds = $event.detail.seconds"
        x-init="setInterval(() => { if (seconds > 0) seconds-- }, 1000)"
    >
        <span x-show="seconds > 0" x-cloak>
            Didn&rsquo;t get it? You can resend in <span x-text="seconds">0</span>s.
        </span>

        <button
            type="button"
            class="font-semibold text-brand-soft-ink disabled:text-muted"
            x-bind:disabled="seconds > 0"
            x-on:click="$wire.resend()"
            wire:loading.attr="disabled"
            wire:target="resend"
        >
            Resend code
        </button>
    </div>

    <form method="POST" action="{{ route('logout') }}" class="mt-8 text-center">
        @csrf
        <button type="submit" class="text-[13px] font-medium text-muted">Use a different email</button>
    </form>
</div>
