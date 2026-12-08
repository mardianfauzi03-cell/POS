/**
 * Root Service Worker - POS Toko Beras
 * Provides PWA app shell caching and offline navigation fallback
 * without intercepting dynamic form submissions or API mutations.
 */

const CACHE_NAME = 'pos-beras-v21';
const BASE_PATH = self.location.pathname.replace(/\/sw\.js$/, '') || '';
const OFFLINE_URL = BASE_PATH + '/offline.html';

const STATIC_ASSETS = [
    BASE_PATH + '/',
    BASE_PATH + '/offline.html',
    BASE_PATH + '/manifest.json',
    BASE_PATH + '/assets/css/common.css',
    BASE_PATH + '/assets/css/mobile-nav.css',
    BASE_PATH + '/assets/css/modules/mobile-crud-list.css',
    BASE_PATH + '/assets/css/modules/mobile-pos-txn.css',
    BASE_PATH + '/assets/css/modules/sales-mobile.css',
    BASE_PATH + '/assets/js/common.js',
    BASE_PATH + '/assets/js/mobile-ux.js',
    BASE_PATH + '/assets/js/modules/mobile-crud-list.js',
    BASE_PATH + '/assets/js/modules/sales/offline-queue.js',
    BASE_PATH + '/assets/vendor/bootstrap/css/bootstrap.min.css',
    BASE_PATH + '/assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
    BASE_PATH + '/assets/vendor/fontawesome/css/all.min.css',
    BASE_PATH + '/assets/icons/icon-192.png',
    BASE_PATH + '/assets/icons/icon-512.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            return Promise.allSettled(
                STATIC_ASSETS.map((url) => cache.add(url))
            );
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames.map((name) => {
                    if (name !== CACHE_NAME) {
                        return caches.delete(name);
                    }
                    return Promise.resolve();
                })
            );
        })
    );
    self.clients.claim();
});

function shouldBypassRequest(request) {
    if (request.method !== 'GET') return true;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return true;
    const path = url.pathname;
    if (
        path.includes('process_') ||
        path.includes('/auth/') ||
        path.includes('/api/') ||
        path.includes('get_products') ||
        path.includes('get_customers') ||
        path.endsWith('/logout.php') ||
        url.searchParams.has('get_receipt') ||
        url.searchParams.has('ajax')
    ) {
        return true;
    }
    return false;
}

function isStaticAsset(url) {
    return /\.(css|js|png|jpg|jpeg|webp|svg|woff2?|ttf|eot|ico)$/i.test(url.pathname);
}

self.addEventListener('fetch', (event) => {
    if (shouldBypassRequest(event.request)) {
        return;
    }

    const url = new URL(event.request.url);
    if (BASE_PATH && !url.pathname.startsWith(BASE_PATH)) {
        return;
    }

    if (isStaticAsset(url)) {
        // Stale-while-revalidate for static CSS/JS/icons/vendor files
        event.respondWith(
            caches.match(event.request).then((cached) => {
                const networkFetch = fetch(event.request)
                    .then((response) => {
                        if (response && response.ok && response.status === 200) {
                            const copy = response.clone();
                            caches.open(CACHE_NAME).then((cache) => cache.put(event.request, copy));
                        }
                        return response;
                    })
                    .catch(() => cached);
                return cached || networkFetch;
            })
        );
        return;
    }

    // Network-first for HTML/PHP documents; offline.html fallback only on network error
    event.respondWith(
        fetch(event.request)
            .then((response) => response)
            .catch(() => {
                if (event.request.mode === 'navigate' || event.request.destination === 'document') {
                    return caches.match(OFFLINE_URL).then((offlinePage) => {
                        return offlinePage || new Response('Offline', { status: 503, statusText: 'Offline' });
                    });
                }
                return caches.match(event.request).then((cached) => {
                    return cached || new Response('Offline', { status: 503, statusText: 'Offline' });
                });
            })
    );
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});
