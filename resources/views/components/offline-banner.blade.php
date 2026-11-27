<div
    x-data="{ offline: ! navigator.onLine }"
    x-on:online.window="offline = false"
    x-on:offline.window="offline = true"
    x-show="offline"
    x-cloak
    role="status"
    aria-live="polite"
    class="fixed inset-x-0 top-0 z-50 bg-ink px-4 pt-safe"
>
    <p class="py-2 text-center text-[13px] font-medium text-white">
        You're offline. Some actions are paused until you reconnect.
    </p>
</div>
