/*
 * Firebase Cloud Messaging service worker for Mostaql watch pushes (App\Services\ProjectWatch\FirebasePush).
 * Messages are data-only: { title, body, url, tag }. Tapping one focuses a tab already on that page or opens it.
 * No Firebase SDK is needed here; the admin page registers this worker and passes it to getToken().
 */
self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = {};
    }

    const data = payload.data || {};
    const notification = payload.notification || {};

    event.waitUntil(self.registration.showNotification(data.title || notification.title || 'CodeFanz', {
        body: data.body || notification.body || '',
        tag: data.tag || undefined,
        icon: '/apple-touch-icon.png',
        badge: '/apple-touch-icon.png',
        data: { url: data.url || '/admin/project-watch' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/admin/project-watch', self.location.origin).href;

    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        const open = windows.find((client) => client.url === url);

        return open ? open.focus() : self.clients.openWindow(url);
    }));
});
