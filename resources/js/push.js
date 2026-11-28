/**
 * Web push helpers.
 *
 * The service worker is registered lazily so the permission prompt is never
 * requested on first load. Nothing here runs until a member asks for push or
 * finishes a meaningful action that opts them in.
 */

const supported = () =>
    typeof window !== 'undefined' &&
    'serviceWorker' in navigator &&
    'PushManager' in window &&
    'Notification' in window;

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const vapidPublicKey = () => document.querySelector('meta[name="vapid-public-key"]')?.content ?? '';

const urlBase64ToUint8Array = (value) => {
    const padding = '='.repeat((4 - (value.length % 4)) % 4);
    const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(base64);

    return Uint8Array.from(raw, (character) => character.charCodeAt(0));
};

const registerWorker = async () => {
    if (!('serviceWorker' in navigator)) {
        return null;
    }

    return (await navigator.serviceWorker.getRegistration()) ?? navigator.serviceWorker.register('/sw.js');
};

const currentSubscription = async () => {
    if (!supported()) {
        return null;
    }

    const registration = await navigator.serviceWorker.getRegistration();

    return registration ? registration.pushManager.getSubscription() : null;
};

const postSubscription = async (subscription) => {
    const response = await fetch('/push/subscriptions', {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify(subscription.toJSON()),
    });

    if (!response.ok) {
        throw new Error('The subscription could not be saved.');
    }
};

const status = async () => {
    if (!supported() || !vapidPublicKey()) {
        return 'unsupported';
    }

    if (Notification.permission === 'denied') {
        return 'denied';
    }

    if (Notification.permission !== 'granted') {
        return 'default';
    }

    return (await currentSubscription()) ? 'subscribed' : 'granted';
};

const enable = async () => {
    if (!supported()) {
        throw new Error('unsupported');
    }

    if (!vapidPublicKey()) {
        throw new Error('unsupported');
    }

    if (Notification.permission === 'denied') {
        throw new Error('denied');
    }

    const permission =
        Notification.permission === 'granted' ? 'granted' : await Notification.requestPermission();

    if (permission !== 'granted') {
        throw new Error('denied');
    }

    const registration = await registerWorker();

    if (!registration) {
        throw new Error('unsupported');
    }

    await navigator.serviceWorker.ready;

    let subscription = await registration.pushManager.getSubscription();

    if (!subscription) {
        subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(vapidPublicKey()),
        });
    }

    await postSubscription(subscription);

    return subscription;
};

const disable = async () => {
    const subscription = await currentSubscription();

    if (!subscription) {
        return;
    }

    await fetch('/push/subscriptions', {
        method: 'DELETE',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify({ endpoint: subscription.endpoint }),
    });

    await subscription.unsubscribe();
};

/**
 * If the browser already granted permission, quietly make sure the server has
 * the current subscription. Never prompts.
 */
const syncIfGranted = async () => {
    if (!supported() || !vapidPublicKey() || Notification.permission !== 'granted') {
        return;
    }

    try {
        const registration = await navigator.serviceWorker.getRegistration();

        if (!registration) {
            return;
        }

        const subscription = await registration.pushManager.getSubscription();

        if (subscription) {
            await postSubscription(subscription);
        }
    } catch {
        // Push is a progressive enhancement; a failed sync is harmless.
    }
};

window.BarneePush = { status, enable, disable, syncIfGranted, supported };

export { status, enable, disable, syncIfGranted, supported };
