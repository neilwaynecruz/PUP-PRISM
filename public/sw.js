const CACHE_PREFIX = 'pup-prism-shell-';
const CACHE_NAME = `${CACHE_PREFIX}v8`;
const PRECACHE_URLS = [
    '/offline.html',
    '/manifest.webmanifest',
    '/favicon.ico',
    '/favicon.svg',
    '/icon.svg',
    '/Icons/prism-icon-192x192.png',
    '/Icons/prism-icon-512x512.png',
];

async function cacheFresh(cache, url) {
    const response = await fetch(new Request(url, { cache: 'reload' }));

    if (response.ok) {
        await cache.put(url, response);
    }
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then(async (cache) => {
            await cacheFresh(cache, '/offline.html');

            await Promise.allSettled(
                PRECACHE_URLS.filter((url) => url !== '/offline.html').map(
                    (url) => cacheFresh(cache, url),
                ),
            );
        }),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const keys = await caches.keys();

            await Promise.all(
                keys
                    .filter(
                        (key) =>
                            key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME,
                    )
                    .map((key) => caches.delete(key)),
            );

            await self.clients.claim();
        })(),
    );
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') {
        return;
    }

    const requestUrl = new URL(event.request.url);
    const isSameOrigin = requestUrl.origin === self.location.origin;

    if (event.request.mode === 'navigate' && isSameOrigin) {
        event.respondWith(
            fetch(event.request).catch(async () => {
                const cachedResponse = await caches.match('/offline.html');

                return cachedResponse || Response.error();
            }),
        );

        return;
    }

    if (!isSameOrigin) {
        return;
    }

    if (PRECACHE_URLS.includes(requestUrl.pathname)) {
        event.respondWith(
            fetch(new Request(event.request, { cache: 'no-cache' }))
                .then(async (networkResponse) => {
                    if (networkResponse.ok) {
                        const cache = await caches.open(CACHE_NAME);

                        await cache.put(
                            requestUrl.pathname,
                            networkResponse.clone(),
                        );
                    }

                    return networkResponse;
                })
                .catch(async () => {
                    const cachedResponse = await caches.match(
                        requestUrl.pathname,
                    );

                    return cachedResponse || Response.error();
                }),
        );
    }
});
