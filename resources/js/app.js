import { syncIfGranted } from './push';

/**
 * Realtime (Laravel Echo + Pusher) is only bootstrapped when credentials exist,
 * so local development never needs a Pusher account to run the app.
 */
if (import.meta.env.VITE_PUSHER_APP_KEY) {
    Promise.all([import('laravel-echo'), import('pusher-js')]).then(([{ default: Echo }, { default: Pusher }]) => {
        window.Pusher = Pusher;

        window.Echo = new Echo({
            broadcaster: 'pusher',
            key: import.meta.env.VITE_PUSHER_APP_KEY,
            cluster: import.meta.env.VITE_PUSHER_CLUSTER,
            wsHost: import.meta.env.VITE_PUSHER_HOST || undefined,
            wsPort: Number(import.meta.env.VITE_PUSHER_PORT) || 443,
            wssPort: Number(import.meta.env.VITE_PUSHER_PORT) || 443,
            forceTLS: (import.meta.env.VITE_PUSHER_SCHEME ?? 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
        });
    });
}

/**
 * The service worker is production-only so it never caches Vite dev assets.
 * Once it is ready we quietly re-sync an existing push subscription.
 */
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js')
            .then(() => syncIfGranted())
            .catch(() => {
                // Registration is a progressive enhancement; ignore failures.
            });
    });
}
