/**
 * Mostaql watch → Settings: <button data-push-enable data-config="{...}" data-endpoint="..."> asks the browser for
 * notification permission, registers public/firebase-messaging-sw.js, gets this device's FCM token and saves it.
 * The Firebase SDK loads from gstatic only when needed (allowed by the admin CSP). Once allowed, later visits
 * refresh the token silently, so a device keeps receiving pushes after Firebase rotates it.
 */
const SDK = 'https://www.gstatic.com/firebasejs/13.5.0';
const STORAGE_KEY = 'codefanz-push-token';

export function init() {
    const button = document.querySelector('[data-push-enable]');
    const status = document.querySelector('[data-push-status]');

    if (!button) {
        return;
    }

    const text = button.dataset;
    const say = (message, tone = 'text-fg-tertiary') => {
        if (status) {
            status.textContent = message;
            status.className = `text-xs ${tone}`;
        }
    };

    // Browsers expose push only on https (or localhost).
    if (!window.isSecureContext) {
        button.disabled = true;
        say(text.insecure, 'text-fg-warning');

        return;
    }

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        button.disabled = true;
        say(text.unsupported, 'text-fg-warning');

        return;
    }

    const register = async () => {
        const config = JSON.parse(text.config);
        const registration = await activeRegistration();
        const { initializeApp, getApps } = await import(/* @vite-ignore */ `${SDK}/firebase-app.js`);
        const { getMessaging, getToken } = await import(/* @vite-ignore */ `${SDK}/firebase-messaging.js`);
        const app = getApps()[0] ?? initializeApp({ apiKey: config.api_key, projectId: config.project_id, messagingSenderId: config.sender_id, appId: config.app_id });
        const token = await getToken(getMessaging(app), { vapidKey: config.vapid_key, serviceWorkerRegistration: registration });

        if (!token) {
            throw new Error('no token');
        }

        if (token !== localStorage.getItem(STORAGE_KEY)) {
            const response = await fetch(text.endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ token }),
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            localStorage.setItem(STORAGE_KEY, token);
        }
    };

    const showState = () => {
        if (Notification.permission === 'denied') {
            say(text.denied, 'text-fg-warning');
        } else if (Notification.permission === 'granted' && localStorage.getItem(STORAGE_KEY)) {
            say(text.enabled, 'text-fg-success');
        }
    };

    showState();

    if (Notification.permission === 'granted' && localStorage.getItem(STORAGE_KEY)) {
        register().catch((error) => console.error(error));
    }

    button.addEventListener('click', async () => {
        button.disabled = true;

        try {
            // Must run straight from the click, or the browser will not show its "Allow notifications" prompt.
            const permission = Notification.permission === 'granted' ? 'granted' : await requestPermission();

            if (permission === 'denied') {
                say(text.denied, 'text-fg-warning');

                return;
            }

            if (permission !== 'granted') {
                say(text.dismissed, 'text-fg-warning');

                return;
            }

            say(text.working);
            localStorage.removeItem(STORAGE_KEY);
            await register();
            say(text.enabled, 'text-fg-success');
        } catch (error) {
            console.error(error);
            say(`${text.failed} (${error.message})`, 'text-fg-danger');
        } finally {
            button.disabled = false;
        }
    });
}

/**
 * Older Safari only supports the callback form.
 */
function requestPermission() {
    return new Promise((resolve) => {
        const result = Notification.requestPermission(resolve);

        if (result) {
            result.then(resolve);
        }
    });
}

/**
 * The push subscription needs an active worker; a fresh registration is still installing.
 */
async function activeRegistration() {
    const registration = await navigator.serviceWorker.register('/firebase-messaging-sw.js', { scope: '/firebase-cloud-messaging-push-scope' });

    if (registration.active) {
        return registration;
    }

    const worker = registration.installing ?? registration.waiting;

    await new Promise((resolve) => {
        worker.addEventListener('statechange', () => {
            if (worker.state === 'activated') {
                resolve();
            }
        });
    });

    return registration;
}
