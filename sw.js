/**
 * Root Service Worker - Kasir POS
 * - Versi cache mengikuti parameter ?v= dari config/version.php
 * - Tidak pernah meng-cache POST, /auth/, /api/, atau halaman PHP dinamis
 * - Tidak memaksa skipWaiting() tanpa izin halaman agar transaksi aktif tetap aman
 */

const SW_URL = new URL(self.location.href);
const SW_VERSION = SW_URL.searchParams.get('v') || '2.5.0-2027010101';
const CACHE_NAME = 'kasir-pos-' + SW_VERSION;
const BASE_PATH = self.location.pathname.replace(/\/sw\.js$/, '') || '';
const OFFLINE_URL = BASE_PATH + '/offline.html';

const APP_SHELL_URLS = [
    BASE_PATH + '/',
    BASE_PATH + '/index.php',
    BASE_PATH + '/sales.php',
    BASE_PATH + '/modules/sales/sales.php'
];

const STATIC_ASSETS = [
    BASE_PATH + '/offline.html',
    BASE_PATH + '/manifest.json',
    BASE_PATH + '/assets/css/common.css?v=' + encodeURIComponent(SW_VERSION),
    BASE_PATH + '/assets/css/mobile-nav.css?v=' + encodeURIComponent(SW_VERSION),
    BASE_PATH + '/assets/js/common.js?v=' + encodeURIComponent(SW_VERSION),
    BASE_PATH + '/assets/js/mobile-ux.js?v=' + encodeURIComponent(SW_VERSION),
    BASE_PATH + '/assets/js/session-and-updater.js?v=' + encodeURIComponent(SW_VERSION),
    BASE_PATH + '/assets/js/modules/sales/offline-queue.js?v=20261214',
    BASE_PATH + '/assets/vendor/bootstrap/css/bootstrap.min.css',
    BASE_PATH + '/assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
    BASE_PATH + '/assets/vendor/fontawesome/css/all.min.css',
    BASE_PATH + '/assets/vendor/jquery/jquery-3.6.0.min.js',
    BASE_PATH + '/assets/icons/icon-192.png',
    BASE_PATH + '/assets/icons/icon-512.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            const staticPromises = STATIC_ASSETS.map((url) =>
                fetch(url, { cache: 'no-cache' })
                    .then((response) => {
                        if (response && response.ok && response.status === 200) {
                            return cache.put(url, response);
                        }
                        return null;
                    })
                    .catch(() => null)
            );
            const shellPromises = APP_SHELL_URLS.map((url) =>
                fetch(url, { cache: 'no-cache', credentials: 'same-origin' })
                    .then((response) => {
                        if (response && response.ok && response.status === 200 && !response.redirected) {
                            return cache.put(url, response);
                        }
                        return null;
                    })
                    .catch(() => null)
            );
            return Promise.allSettled(staticPromises.concat(shellPromises));
        })
    );
    // Jangan paksa skipWaiting() di install; tunggu pesan SKIP_WAITING dari aplikasi saat transaksi aman.
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames.map((name) => {
                    if (name !== CACHE_NAME && name.startsWith('kasir-pos-')) {
                        return caches.delete(name);
                    }
                    return Promise.resolve();
                })
            );
        }).then(() => self.clients.claim())
          .then(() => self.clients.matchAll({ type: 'window' }))
          .then((clients) => {
              clients.forEach((client) => {
                  client.postMessage({ type: 'SW_ACTIVATED', version: SW_VERSION });
              });
          })
    );
});

function isCacheableAppShell(url) {
    const cleanPath = url.pathname;
    if (url.search && url.search.length > 1) return false;
    return APP_SHELL_URLS.some((u) => cleanPath === u);
}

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
    if (path.endsWith('.php') && !isCacheableAppShell(url)) {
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

    // Aset statis: hormati query string versi (?v=...), JANGAN gunakan ignoreSearch:true
    if (isStaticAsset(url)) {
        const hasVersionParam = url.searchParams.has('v') || url.pathname.indexOf('/vendor/') !== -1;
        if (hasVersionParam) {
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
                    return cached || networkFetch.then((res) => res || caches.match(event.request, { ignoreSearch: true }));
                })
            );
        } else {
            // Aset tanpa ?v=: network-first agar perubahan langsung terlihat
            event.respondWith(
                fetch(event.request)
                    .then((response) => {
                        if (response && response.ok && response.status === 200) {
                            const copy = response.clone();
                            caches.open(CACHE_NAME).then((cache) => cache.put(event.request, copy));
                        }
                        return response;
                    })
                    .catch(() => caches.match(event.request).then((c) => c || caches.match(event.request, { ignoreSearch: true })))
            );
        }
        return;
    }

    // App shell (index.php / sales.php): network-first dengan fallback cache saat offline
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
                .catch(async () => {
                    let cachedShell = await caches.match(event.request);
                    if (!cachedShell) {
                        cachedShell = await caches.match(event.request, { ignoreSearch: true });
                    }
                    if (!cachedShell && (url.pathname === BASE_PATH + '/sales.php' || url.pathname === BASE_PATH + '/modules/sales/sales.php')) {
                        cachedShell = (await caches.match(BASE_PATH + '/sales.php')) || (await caches.match(BASE_PATH + '/modules/sales/sales.php'));
                    }
                    if (cachedShell) return cachedShell;
                    const offlinePage = await caches.match(OFFLINE_URL);
                    return offlinePage || new Response('Offline', { status: 503, statusText: 'Offline' });
                })
        );
        return;
    }

    // Dokumen lain: network-first dengan fallback offline.html
    event.respondWith(
        fetch(event.request)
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
    if (!event.data) return;
    if (event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    } else if (event.data.type === 'CLEAR_ASSET_CACHES') {
        event.waitUntil(
            caches.keys().then((names) =>
                Promise.all(
                    names.map((n) => (n.startsWith('kasir-pos-') && n !== CACHE_NAME) ? caches.delete(n) : Promise.resolve())
                )
            )
        );
    }
});
