<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Terms')] class extends Component {};
?>

<div class="flex flex-1 flex-col py-6">
    <a href="{{ url()->previous() }}" class="icon-btn" aria-label="Go back">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m15 5-7 7 7 7" />
        </svg>
    </a>

    <span class="chip mt-6 self-start">Working draft</span>
    <h1 class="mt-3 text-[30px] font-bold leading-tight tracking-tight text-ink">Terms of use</h1>
    <p class="mt-2 text-[14px] text-muted">
        Last updated {{ \Illuminate\Support\Carbon::parse(config('legal.terms_updated_at'))->format('F j, Y') }}.
        This copy will be reviewed by a lawyer before launch.
    </p>

    <div class="mt-6 space-y-5 text-[15px] leading-relaxed text-ink">
        <section>
            <h2 class="text-[18px] font-semibold">1. Who can join</h2>
            <p class="mt-1 text-muted">You must be at least 18 years old and use your own account. One account per person.</p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">2. Your profile is public</h2>
            <p class="mt-1 text-muted">
                Your profile, photos, posts and comments are visible to signed-in members by default. There are no locked profiles or paid unlocks.
                Incognito hides you from the Discover grid only; it does not hide your profile from the feed, comments, chats or direct links.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">3. Behaviour</h2>
            <p class="mt-1 text-muted">
                No sexual content or solicitation, harassment, threats, scams, impersonation or fake accounts. Content that breaks these rules can be removed and the account suspended or banned.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">4. Coins and Crushes</h2>
            <p class="mt-1 text-muted">
                Coins are prepaid credit. Crushes are charged when sent. If the recipient declines a Crush, the coins are not refunded.
                Chat messages are charged per message at the price shown in the app. Prices and Crush types can change.
            </p>
        </section>

        @if (app(\App\Services\SettingsService::class)->get('withdraw_enabled'))
            <section>
                <h2 class="text-[18px] font-semibold">5. Withdrawals</h2>
                <p class="mt-1 text-muted">
                    Only earned coins may be withdrawn. We may ask for identity verification before paying out.
                    @if (app(\App\Services\SettingsService::class)->get('campus_verification_enabled'))
                        Campus email verification may also be required while that check is on.
                    @endif
                </p>
            </section>
        @endif

        <section>
            <h2 class="text-[18px] font-semibold">6. Your content</h2>
            <p class="mt-1 text-muted">
                You keep ownership of what you post. You give {{ config('app.name') }} permission to store and show it inside the app. Do not upload anyone else's private images or content you do not have the right to share.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">7. Safety and reporting</h2>
            <p class="mt-1 text-muted">
                Use the Report button on any profile, post, comment or message. Reports are reviewed by the team. Meet people in public places and never send money outside the app.
            </p>
        </section>

        <section>
            <h2 class="text-[18px] font-semibold">8. Contact</h2>
            <p class="mt-1 text-muted">
                Questions about these Terms can be sent to
                <a href="mailto:{{ config('mail.reply_to.address') }}" class="font-semibold underline underline-offset-2">{{ config('mail.reply_to.address') }}</a>.
            </p>
        </section>
    </div>

    <a href="{{ route('legal.privacy') }}" class="btn btn-secondary mt-8" wire:navigate>Read the Privacy Policy</a>
</div>
