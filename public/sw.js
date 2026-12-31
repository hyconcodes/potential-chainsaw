const CACHE_NAME = 'app-shell-v2';
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/icons/icon-192.png', '/icons/icon-512.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

/**
 * Auth, admin and Livewire endpoints are never cached or served from cache.
 */
const isPrivate = (url) =>
    url.pathname.startsWith('/livewire') ||
    url.pathname.startsWith('/admin') ||
    url.pathname.startsWith('/notifications') ||
    url.pathname.startsWith('/build/hot') ||
    ['/login', '/register', '/forgot-password', '/reset-password', '/logout'].some(
        (path) => url.pathname === path || url.pathname.startsWith(path + '/'),
    );

self.addEventListener('fetch', (event) => {
    const { request } = event;

    // Only same-origin GETs are handled. POSTs (Livewire, forms) always go to the network.
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin || isPrivate(url)) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/') || url.pathname.startsWith('/fonts/')) {
        event.respondWith(
            caches.match(request).then((cached) => {
                if (cached) {
                    return cached;
                }

                return fetch(request).then((response) => {
                    if (response.ok) {
                        const copy = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                    }

                    return response;
                });
            }),
        );
    }
});

/**
 * Web push. The payload copy is already discreet: no names, message text or
 * other detail is placed on the lock screen.
 */
self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = {};
    }

    const target = payload.data?.url || payload.url || '/notifications';

    event.waitUntil(
        self.registration.showNotification(payload.title || 'New notification', {
            body: payload.body || 'Open the app to see more.',
            icon: payload.icon || '/icons/icon-192.png',
            badge: payload.badge || '/logo/barnee-mark-transparent.png',
            tag: payload.tag || 'barnee',
            data: { url: target },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Only ever open a page on this origin. A malformed or unexpected payload
    // must never turn a tap into an external redirect.
    const requested = new URL(event.notification.data?.url || '/notifications', self.location.origin);
    const target =
        requested.origin === self.location.origin
            ? requested.href
            : new URL('/notifications', self.location.origin).href;

    event.waitUntil(
        (async () => {
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

            for (const client of windows) {
                if (client.url === target) {
                    await client.focus();

                    return;
                }
            }

            const sameOrigin = windows.find((client) => {
                try {
                    return new URL(client.url).origin === self.location.origin;
                } catch {
                    return false;
                }
            });

            if (sameOrigin) {
                await sameOrigin.navigate(target);
                await sameOrigin.focus();

                return;
            }

            if (self.clients.openWindow) {
                await self.clients.openWindow(target);
            }
        })(),
    );
});
