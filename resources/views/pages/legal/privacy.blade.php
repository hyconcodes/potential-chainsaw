<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Privacy')] class extends Component {};
?>

<div class="flex flex-1 flex-col py-6">
    <a href="{{ url()->previous() }}" class="icon-btn" aria-label="Go back">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m15 5-7 7 7 7" />
        </svg>
    </a>

    <span class="chip mt-6 self-start">Working draft</span>
    <h1 class="mt-3 text-[30px] font-bold leading-tight tracking-tight text-ink">Privacy Policy</h1>
    <p class="mt-2 text-[14px] text-muted">
        Last updated {{ \Illuminate\Support\Carbon::parse(config('legal.privacy_updated_at'))->format('F j, Y') }}.
        This copy will be reviewed by a lawyer before launch.
    </p>

    <div class="mt-6 space-y-5 text-[15px] leading-relaxed text-ink">
        <section>
            <h2 class="text-[18px] font-semibold">1. What we collect</h2>
            <p class="mt-1 text-muted">
                Account details (email, username, date of birth, gender), profile details you add, photos and videos, posts and comments,
                messages, coin and transfer records, verification details, and limited device and location data needed to run the app.
                @if (app(\App\Services\SettingsService::class)->get('campus_verification_enabled'))
                    Campus verification stores your institution and email domain, never the full campus email.
                @endif
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">2. What other members see</h2>
            <p class="mt-1 text-muted">
                Your profile, photos, posts and comments are visible to signed-in members by default. Incognito hides you from the Discover grid only.
                Your email address, wallet balances and precise coordinates are never shown to other members.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">3. Why we use it</h2>
            <p class="mt-1 text-muted">
                To run your account, show profiles and posts, deliver messages and Crushes, process coin purchases{{ app(\App\Services\SettingsService::class)->get('withdraw_enabled') ? ' and withdrawals' : '' }}{{ app(\App\Services\SettingsService::class)->get('campus_verification_enabled') ? ', verify campus emails' : '' }},
                prevent abuse, and keep the app safe.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">4. Payments</h2>
            <p class="mt-1 text-muted">
                Payments{{ app(\App\Services\SettingsService::class)->get('withdraw_enabled') ? ' and payouts' : '' }} are handled by our payment partner. We store references and amounts, not your full card details.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">5. Sharing</h2>
            <p class="mt-1 text-muted">
                We share data with service providers for hosting, media storage, payments, messaging and notifications. We do not sell phone numbers or personal data.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">6. Retention and your choices</h2>
            <p class="mt-1 text-muted">
                We keep records while your account is active and as required for legal, tax and fraud purposes. You can change your profile, turn on Incognito,
                and ask support about access or deletion.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">7. Contact</h2>
            <p class="mt-1 text-muted">
                Privacy questions can be sent to
                <a href="mailto:{{ config('mail.reply_to.address') }}" class="font-semibold underline underline-offset-2">{{ config('mail.reply_to.address') }}</a>.
            </p>
        </section>
    </div>

    <a href="{{ route('legal.terms') }}" class="btn btn-secondary mt-8" wire:navigate>Read the Terms</a>
</div>
