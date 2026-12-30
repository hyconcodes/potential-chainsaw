@php($configured = filled(config('webpush.vapid.public_key')))

<section
    class="card p-5"
    @if ($configured)
        x-data="{
            supported: window.BarneePush?.supported() ?? false,
            status: 'loading',
            busy: false,
            ios: /iphone|ipad|ipod/i.test(navigator.userAgent),
            installed:
                window.matchMedia('(display-mode: standalone)').matches ||
                window.navigator.standalone === true,
            get needsInstall() {
                return this.ios && ! this.installed;
            },
            async refresh() {
                this.status = await window.BarneePush.status();
            },
            async enable() {
                if (this.busy) {
                    return;
                }

                this.busy = true;

                try {
                    await window.BarneePush.enable();
                    this.status = 'subscribed';
                    window.dispatchEvent(
                        new CustomEvent('toast', { detail: { message: 'Notifications are on.' } }),
                    );
                } catch (error) {
                    this.status = error?.message === 'denied' ? 'denied' : await window.BarneePush.status();
                } finally {
                    this.busy = false;
                }
            },
            async disable() {
                if (this.busy) {
                    return;
                }

                this.busy = true;

                try {
                    await window.BarneePush.disable();
                    this.status = await window.BarneePush.status();
                    window.dispatchEvent(
                        new CustomEvent('toast', { detail: { message: 'Push notifications are off.' } }),
                    );
                } finally {
                    this.busy = false;
                }
            },
        }"
        x-init="refresh()"
    @endif
>
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="text-[18px] font-semibold text-ink">Notifications</h2>
            <p class="mt-1 text-[13px] leading-relaxed text-muted">
                Discreet alerts for messages, Crushes, likes and payments. Turn them on for this browser.
            </p>
        </div>

        @if ($configured)
            <span
                class="chip shrink-0"
                x-show="status === 'subscribed'"
                x-cloak
                x-bind:class="{ 'bg-success/10 text-success': status === 'subscribed' }"
            >On</span>
        @endif
    </div>

    @if (! $configured)
        <p class="mt-4 rounded-tile bg-surface p-4 text-[13px] leading-relaxed text-muted">
            Push notifications are not configured on this server yet. In-app notifications still work.
        </p>
    @else
        <p class="mt-4 rounded-tile bg-surface p-4 text-[13px] leading-relaxed text-muted" x-show="! supported" x-cloak>
            This browser cannot receive push notifications. You can still see everything on the Notifications page.
        </p>

        <div class="mt-4" x-show="supported" x-cloak>
            <p class="rounded-tile bg-brand-soft/60 p-4 text-[13px] leading-relaxed text-brand-soft-ink" x-show="needsInstall" x-cloak>
                On iPhone, add {{ config('app.name') }} to your Home Screen first: open the Share menu, then choose Add to Home Screen.
            </p>

            <p class="rounded-tile bg-danger/5 p-4 text-[13px] leading-relaxed text-danger" x-show="status === 'denied'" x-cloak>
                Notifications are blocked for {{ config('app.name') }} in this browser. Allow them in your browser settings, then reload.
            </p>

            <button
                type="button"
                class="btn btn-secondary h-11 w-auto px-5 text-[14px]"
                x-show="status === 'subscribed'"
                x-cloak
                x-on:click="disable()"
                x-bind:disabled="busy"
            >
                Turn off push
            </button>

            <button
                type="button"
                class="btn h-11 w-auto px-5 text-[14px]"
                x-show="status === 'default' || status === 'granted'"
                x-cloak
                x-on:click="enable()"
                x-bind:disabled="busy || needsInstall"
                x-bind:class="{ 'opacity-60': busy || needsInstall }"
            >
                <span x-show="! busy">Enable notifications</span>
                <span x-show="busy" x-cloak>Turning on&hellip;</span>
            </button>
        </div>
    @endif
</section>
