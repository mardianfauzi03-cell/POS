/**
 * Root Service Worker - Kasir POS
 * Provides PWA app shell + static asset caching and offline cashier navigation
 * without caching sensitive API mutations.
 */

const CACHE_NAME = 'kasir-pos-v36';
const BASE_PATH = self.location.pathname.replace(/\/sw\.js$/, '') || '';
const OFFLINE_URL = BASE_PATH + '/offline.html';

const APP_SHELL_URLS = [
    BASE_PATH + '/',
    BASE_PATH + '/index.php',
    BASE_PATH + '/sales.php',
    BASE_PATH + '/modules/sales/sales.php'
];

const STATIC_ASSETS = [
    BASE_PATH + '/',
    BASE_PATH + '/offline.html',
    BASE_PATH + '/manifest.json',
    BASE_PATH + '/assets/css/common.css',
    BASE_PATH + '/assets/css/mobile-nav.css',
    BASE_PATH + '/assets/css/barcode-scanner.css',
    BASE_PATH + '/assets/css/modules/mobile-crud-list.css',
    BASE_PATH + '/assets/css/modules/mobile-pos-txn.css',
    BASE_PATH + '/assets/css/modules/sales-mobile.css',
    BASE_PATH + '/assets/css/modules/products/price-labels.css',
    BASE_PATH + '/assets/js/common.js',
    BASE_PATH + '/assets/js/mobile-ux.js',
    BASE_PATH + '/assets/js/modules/mobile-crud-list.js',
    BASE_PATH + '/assets/js/modules/sales/offline-queue.js',
    BASE_PATH + '/assets/js/barcode-scanner.js',
    BASE_PATH + '/assets/js/barcode-svg-generator.js',
    BASE_PATH + '/assets/js/print-service-client.js',
    BASE_PATH + '/assets/js/android-bluetooth-client.js',
    BASE_PATH + '/assets/vendor/bootstrap/css/bootstrap.min.css',
    BASE_PATH + '/assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
    BASE_PATH + '/assets/vendor/fontawesome/css/all.min.css',
    BASE_PATH + '/assets/vendor/jquery/jquery-3.6.0.min.js',
    BASE_PATH + '/assets/vendor/jquery-ui/jquery-ui.min.js',
    BASE_PATH + '/assets/vendor/jquery-ui/jquery-ui.css',
    BASE_PATH + '/assets/vendor/html5-qrcode/html5-qrcode.min.js',
    BASE_PATH + '/assets/icons/icon-192.png',
    BASE_PATH + '/assets/icons/icon-512.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            return Promise.allSettled(
                STATIC_ASSETS.map((url) =>
                    fetch(url, { cache: 'no-cache' })
                        .then((response) => {
                            if (response && response.ok) {
                                return cache.put(url, response);
                            }
                            return null;
                        })
                        .catch(() => null)
                )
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
    if (request.cache === 'only-if-cached' && request.mode !== 'same-origin') return true;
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
        url.searchParams.has('clear_session') ||
        url.searchParams.has('get_printer_config') ||
        url.searchParams.has('ajax')
    ) {
        return true;
    }
    // Jangan mencegat halaman PHP dinamis selain app shell (index.php, sales.php)
    // agar redirect, parameter query (?id=...), dan session berjalan normal tanpa error SW di Firefox.
    if (path.endsWith('.php') && !isCacheableAppShell(url)) {
        return true;
    }
    return false;
}

function isStaticAsset(url) {
    return /\.(css|js|png|jpg|jpeg|webp|svg|woff2?|ttf|eot|ico)$/i.test(url.pathname);
}

function isCacheableAppShell(url) {
    const cleanPath = url.pathname;
    if (url.search && url.search.length > 1) return false;
    return APP_SHELL_URLS.some((u) => cleanPath === u);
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
        event.respondWith(
            caches.match(event.request, { ignoreSearch: true }).then((cached) => {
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

    // Network-first for clean app shell routes (sales.php / index.php): updates shell cache online, opens usable shell offline!
    if (isCacheableAppShell(url)) {
        event.respondWith(
            fetch(event.request)
                .then((response) => {
                    if (response && response.ok && response.status === 200 && !response.redirected) {
                        const copy = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(event.request, copy));
                    }
                    return response;
                })
                .catch(() => {
                    return caches.match(event.request, { ignoreSearch: true }).then((cachedShell) => {
                        if (cachedShell) return cachedShell;
                        return caches.match(OFFLINE_URL).then((offlinePage) => {
                            return offlinePage || new Response('Offline', { status: 503, statusText: 'Offline' });
                        });
                    });
                })
        );
        return;
    }

    // Other dynamic HTML/PHP documents: network-first with offline.html fallback
    event.respondWith(
        fetch(event.request)
            .then((response) => response)
            .catch(() => {
                if (event.request.mode === 'navigate' || event.request.destination === 'document') {
                    return caches.match(OFFLINE_URL).then((offlinePage) => {
                        return offlinePage || new Response('Offline', { status: 503, statusText: 'Offline' });
                    });
                }
                return caches.match(event.request, { ignoreSearch: true }).then((cached) => {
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
