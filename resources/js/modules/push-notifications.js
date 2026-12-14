/**
 * Mostaql watch → Settings: <button data-push-enable data-config="{...}" data-endpoint="..."> asks for notification
 * permission, registers public/firebase-messaging-sw.js, gets this device's FCM token and saves it.
 * The Firebase SDK loads from gstatic only when the button is pressed (allowed by the admin CSP).
 */
const SDK = 'https://www.gstatic.com/firebasejs/13.5.0';

export function init() {
    const button = document.querySelector('[data-push-enable]');
    const status = document.querySelector('[data-push-status]');

    if (!button) {
        return;
    }

    const say = (text) => {
        if (status) {
            status.textContent = text;
        }
    };

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        button.disabled = true;
        say(button.dataset.unsupported);

        return;
    }

    button.addEventListener('click', async () => {
        button.disabled = true;

        try {
            if ((await Notification.requestPermission()) !== 'granted') {
                say(button.dataset.denied);

                return;
            }

            const config = JSON.parse(button.dataset.config);
            const registration = await navigator.serviceWorker.register('/firebase-messaging-sw.js', { scope: '/firebase-cloud-messaging-push-scope' });
            const { initializeApp } = await import(/* @vite-ignore */ `${SDK}/firebase-app.js`);
            const { getMessaging, getToken } = await import(/* @vite-ignore */ `${SDK}/firebase-messaging.js`);
            const app = initializeApp({ apiKey: config.api_key, projectId: config.project_id, messagingSenderId: config.sender_id, appId: config.app_id });
            const token = await getToken(getMessaging(app), { vapidKey: config.vapid_key, serviceWorkerRegistration: registration });

            const response = await fetch(button.dataset.endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ token }),
            });

            say(response.ok ? (await response.json()).message : button.dataset.failed);
        } catch (error) {
            console.error(error);
            say(`${button.dataset.failed} (${error.message})`);
        } finally {
            button.disabled = false;
        }
    });
}
