<div
    x-data="{
        open: false,
        message: '',
        actionLabel: '',
        actionUrl: '',
        timer: null,
        show(detail) {
            this.message = detail?.message ?? '';
            this.actionLabel = detail?.actionLabel ?? '';
            this.actionUrl = detail?.actionUrl ?? '';
            this.open = this.message !== '';

            clearTimeout(this.timer);

            if (this.open) {
                this.timer = setTimeout(() => (this.open = false), this.actionLabel ? 6000 : 4000);
            }
        },
    }"
    x-on:toast.window="show($event.detail)"
    x-show="open"
    x-cloak
    x-transition.opacity.duration.200ms
    class="fixed inset-x-0 top-0 z-50 pt-safe"
    role="status"
    aria-live="polite"
>
    <div class="mx-auto mt-3 flex max-w-[448px] items-center gap-3 rounded-pill bg-ink px-5 py-3 text-[14px] font-medium text-white shadow-lift">
        <p class="min-w-0 flex-1" x-text="message"></p>

        <template x-if="actionUrl">
            <a :href="actionUrl" class="shrink-0 font-semibold text-brand-soft" x-text="actionLabel"></a>
        </template>

        <button type="button" class="shrink-0 text-white/70 transition hover:text-white" x-on:click="open = false" aria-label="Dismiss">
            <span aria-hidden="true" class="text-lg leading-none">&times;</span>
        </button>
    </div>
</div>
