<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::onboarding')] #[Title('Your privacy')] class extends Component
{
    public bool $accepted = false;

    public function mount(): void
    {
        $user = auth()->user();

        if ($user->hasAcceptedConsent()) {
            $this->redirect($user->isOnboarded() ? route('home') : route('onboarding'), navigate: true);
        }
    }

    public function accept(): void
    {
        $this->validate([
            'accepted' => ['accepted'],
        ], [
            'accepted.accepted' => 'Tick the box to accept the Terms and Privacy Policy.',
        ]);

        $user = auth()->user();

        $user->forceFill([
            'terms_accepted_at' => now(),
            'privacy_accepted_at' => now(),
            'consent_version' => config('legal.version'),
        ])->save();

        $this->redirect($user->isOnboarded() ? route('home') : route('onboarding'), navigate: true);
    }
};
?>

@php($user = auth()->user())

<div class="flex min-h-dvh flex-col px-6 pb-10 pt-safe">
    <header class="flex h-14 items-center justify-center">
        <x-brand-mark :size="36" :with-name="true" />
    </header>

    <main class="flex-1 pt-6">
        <span class="chip chip-info">One quick thing</span>

        <h1 class="mt-4 text-[30px] font-bold leading-tight tracking-tight text-ink">Before you meet anyone</h1>
        <p class="mt-2 text-[15px] leading-relaxed text-muted">
            {{ config('app.name') }} is a campus dating and social app. Please read how your profile works.
        </p>

        <section class="card mt-6 p-5">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="3.5" />
                        <path d="M5 20a7 7 0 0 1 14 0" />
                    </svg>
                </span>

                <div class="min-w-0">
                    <h2 class="text-[18px] font-semibold text-ink">Your profile is public by default</h2>
                    <p class="mt-1 text-[14px] leading-relaxed text-muted">
                        Signed-in members can see your profile, photos, posts and comments. There are no locked profiles or paid unlocks.
                    </p>
                </div>
            </div>

            <ul class="mt-4 space-y-2 border-t border-line pt-4 text-[14px] leading-relaxed text-ink">
                <li class="flex gap-2">
                    <span class="text-accent" aria-hidden="true">&bull;</span>
                    <span>Only join if you are 18 or older.</span>
                </li>
                <li class="flex gap-2">
                    <span class="text-accent" aria-hidden="true">&bull;</span>
                    <span>No sexual content, solicitation, harassment, scams or fake accounts.</span>
                </li>
                <li class="flex gap-2">
                    <span class="text-accent" aria-hidden="true">&bull;</span>
                    <span>Crushes cost coins when you send them. If the other person declines, the coins are not refunded.</span>
                </li>
            </ul>
        </section>

        <section class="card mt-3 p-5">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-pill bg-coin-soft text-coin-ink" aria-hidden="true">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 12s3-7 8-7 8 7 8 7-3 7-8 7-8-7-8-7Z" />
                        <circle cx="12" cy="12" r="2.5" />
                        <path d="m5 5 14 14" />
                    </svg>
                </span>

                <div class="min-w-0">
                    <h2 class="text-[18px] font-semibold text-ink">Want to stay off the dating grid?</h2>
                    <p class="mt-1 text-[14px] leading-relaxed text-muted">
                        Turn on <strong class="font-semibold text-ink">Incognito</strong> in Settings. It hides you from Discover only. People can still see your profile from the feed, comments and chats.
                    </p>
                </div>
            </div>

            @if ($user->profile?->isIncognito())
                <p class="mt-3 rounded-tile bg-brand-soft/60 p-3 text-[13px] leading-relaxed text-brand-soft-ink">
                    Your profile was private, so Incognito is on for you. You can change this in Settings at any time.
                </p>
            @endif
        </section>

        <label class="mt-5 flex items-start gap-3 rounded-tile bg-white p-4 shadow-soft">
            <input type="checkbox" wire:model="accepted" class="mt-0.5 size-5 shrink-0 rounded border-line text-accent focus:ring-accent">

            <span class="text-[14px] leading-relaxed text-ink">
                I have read and accept the
                <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener" class="font-semibold underline underline-offset-2">Terms</a>
                and
                <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" class="font-semibold underline underline-offset-2">Privacy Policy</a>.
            </span>
        </label>

        @error('accepted')
            <p class="mt-2 text-[13px] font-medium text-danger" role="alert">{{ $message }}</p>
        @enderror

        <p class="mt-3 text-[12px] leading-relaxed text-muted">
            Last updated {{ \Illuminate\Support\Carbon::parse(config('legal.terms_updated_at'))->format('F j, Y') }}.
        </p>
    </main>

    <div class="pt-6">
        <x-ui.button type="button" wire:click="accept" wire:loading.attr="disabled" wire:target="accept" class="w-full">
            <span wire:loading.remove wire:target="accept">I understand and agree</span>
            <span wire:loading wire:target="accept">Saving&hellip;</span>
        </x-ui.button>
    </div>
</div>
