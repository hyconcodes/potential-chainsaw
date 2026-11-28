@props(['auto' => false])

@if (filled(config('webpush.vapid.public_key')))
    <div
        x-data="{
            open: false,
            busy: false,
            ios: /iphone|ipad|ipod/i.test(navigator.userAgent),
            installed:
                window.matchMedia('(display-mode: standalone)').matches ||
                window.navigator.standalone === true,
            get needsInstall() {
                return this.ios && ! this.installed;
            },
            init() {
                if (@js((bool) $auto)) {
                    window.setTimeout(() => this.offer(), 800);
                }

                window.addEventListener('push-prompt', () => this.offer());
            },
            offer() {
                if (
                    ! window.BarneePush?.supported() ||
                    Notification.permission !== 'default' ||
                    localStorage.getItem('barnee.push.dismissed') === '1'
                ) {
                    return;
                }

                this.open = true;
            },
            later() {
                localStorage.setItem('barnee.push.dismissed', '1');
                this.open = false;
            },
            async enable() {
                if (this.busy) {
                    return;
                }

                this.busy = true;

                try {
                    await window.BarneePush.enable();
                    this.open = false;
                    window.dispatchEvent(
                        new CustomEvent('toast', { detail: { message: 'Notifications are on.' } }),
                    );
                } catch {
                    this.open = false;
                } finally {
                    this.busy = false;
                }
            },
        }"
        x-on:keydown.escape.window="open = false"
        x-show="open"
        x-cloak
        class="fixed inset-0 z-50"
    >
        <div class="absolute inset-0 bg-ink/40" x-on:click="later()"></div>

        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="push-prompt-title"
            class="sheet absolute inset-x-0 bottom-0 z-10"
        >
            <div class="sheet-handle"></div>

            <div class="flex items-start gap-4">
                <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 9a6 6 0 1 0-12 0c0 5-2 6-2 6h16s-2-1-2-6" />
                        <path d="M10.5 19a2 2 0 0 0 3 0" />
                    </svg>
                </div>

                <div class="min-w-0">
                    <h2 id="push-prompt-title" class="text-[22px] font-bold tracking-tight text-ink">Get notified</h2>
                    <p class="mt-1 text-[14px] leading-relaxed text-muted">
                        When someone replies, unlocks your profile or sends coins. No names on your lock screen.
                    </p>
                </div>
            </div>

            <p x-show="needsInstall" x-cloak class="mt-4 rounded-tile bg-brand-soft/60 p-4 text-[13px] leading-relaxed text-brand-soft-ink">
                On iPhone, add {{ config('app.name') }} to your Home Screen first: open the Share menu, then choose Add to Home Screen.
            </p>

            <div class="mt-5 space-y-2">
                <button
                    type="button"
                    class="btn"
                    x-show="! needsInstall"
                    x-on:click="enable()"
                    x-bind:disabled="busy"
                    x-bind:class="{ 'opacity-60': busy }"
                >
                    <span x-show="! busy">Turn on notifications</span>
                    <span x-show="busy" x-cloak>Turning on&hellip;</span>
                </button>

                <button type="button" class="btn btn-secondary" x-on:click="later()">Not now</button>
            </div>
        </div>
    </div>
@endif
