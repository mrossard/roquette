const CACHE_NAME = 'roquette-v2';

self.addEventListener('install', (event) => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames
                    .filter((name) => name !== CACHE_NAME)
                    .map((name) => caches.delete(name))
            );
        }).then(() => self.clients.claim())
    );
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'CLEAR_CACHE') {
        event.waitUntil(
            caches.keys().then((cacheNames) => Promise.all(cacheNames.map((name) => caches.delete(name))))
        );
    }
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    if (
        event.request.method !== 'GET' ||
        url.origin !== self.location.origin
    ) {
        return;
    }

    // Only cache public static assets; never cache authenticated pages, channels, DMs, or user files
    const isPublicStaticAsset =
        url.pathname.startsWith('/assets/') ||
        url.pathname.startsWith('/icons/') ||
        url.pathname.startsWith('/favicon') ||
        url.pathname === '/manifest.webmanifest';

    if (!isPublicStaticAsset) {
        return;
    }

    event.respondWith(
        fetch(event.request)
            .then((response) => {
                if (response.ok) {
                    const cloned = response.clone();
                    caches.open(CACHE_NAME).then((cache) => {
                        cache.put(event.request, cloned);
                    });
                }
                return response;
            })
            .catch(() => {
                return caches.match(event.request).then((cached) => {
                    return cached || Response.error();
                });
            })
    );
});

self.addEventListener('push', (event) => {
    let data = { title: 'Roquette', body: '', url: '/' };
    if (event.data) {
        try {
            data = event.data.json();
        } catch (e) {
            data.body = event.data.text();
        }
    }

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            const hasFocusedClient = clientList.some(
                (client) => client.focused && client.visibilityState === 'visible'
            );
            if (hasFocusedClient) {
                return;
            }

            return self.registration.showNotification(data.title, {
                body: data.body,
                icon: '/favicon.ico',
                badge: '/favicon.ico',
                data: { url: data.url },
                tag: data.tag || 'roquette-default',
                renotify: false,
                vibrate: [200, 100, 200],
            });
        })
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const url = event.notification.data?.url || '/';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            for (const client of clientList) {
                if (client.url === url && 'focus' in client) {
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(url);
            }
        })
    );
});
