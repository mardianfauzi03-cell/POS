/**
 * Service Worker - POS Toko Beras
 * Enables offline functionality and caching
 */

const CACHE_NAME = 'pos-beras-v9';
const OFFLINE_URL = '/pos/offline.html';

// Files to cache on install
const STATIC_ASSETS = [
    '/pos/',
    '/pos/index.php',
    '/pos/assets/css/common.css',
    '/pos/assets/js/common.js',
    '/pos/assets/css/barcode-scanner.css',
    '/pos/assets/js/barcode-scanner.js',
    '/pos/assets/vendor/html5-qrcode/html5-qrcode.min.js',
    '/pos/assets/vendor/bootstrap/css/bootstrap.min.css',
    '/pos/assets/vendor/fontawesome/css/all.min.css',
    '/pos/templates/sidebar.php',
    '/pos/manifest.json'
];

// Install event
self.addEventListener('install', event => {
    console.log('Service Worker installing...');
    event.waitUntil(
        caches.open(CACHE_NAME).then(cache => {
            console.log('Caching static assets');
            return cache.addAll(STATIC_ASSETS).catch(err => {
                console.log('Some assets failed to cache:', err);
            });
        })
    );
    self.skipWaiting();
});

// Activate event - cleanup old caches
self.addEventListener('activate', event => {
    console.log('Service Worker activating...');
    event.waitUntil(
        caches.keys().then(cacheNames => {
            return Promise.all(
                cacheNames.map(cacheName => {
                    if (cacheName !== CACHE_NAME) {
                        console.log('Deleting old cache:', cacheName);
                        return caches.delete(cacheName);
                    }
                })
            );
        })
    );
    self.clients.claim();
});

// Fetch event - Network first, fallback to cache
self.addEventListener('fetch', event => {
    // Don't cache GET params or admin pages
    if (event.request.method !== 'GET' || event.request.url.includes('process_')) {
        return;
    }

    if (
        event.request.url.includes('/pos/') ||
        event.request.url.includes('/pos%20beras/') ||
        event.request.url.includes('/pos beras/')
    ) {
        event.respondWith(
            fetch(event.request)
                .then(response => {
                    // Clone dan cache successful responses
                    if (response.ok) {
                        const responseClone = response.clone();
                        caches.open(CACHE_NAME).then(cache => {
                            cache.put(event.request, responseClone);
                        });
                    }
                    return response;
                })
                .catch(() => {
                    // Network failed, try cache
                    return caches.match(event.request).then(cachedResponse => {
                        if (cachedResponse) {
                            return cachedResponse;
                        }
                        // Return offline page if available
                        if (event.request.destination === 'document') {
                            return caches.match(OFFLINE_URL);
                        }
                        return new Response('Offline - Resource not available', {
                            status: 503,
                            statusText: 'Service Unavailable',
                            headers: new Headers({
                                'Content-Type': 'text/plain'
                            })
                        });
                    });
                })
        );
    }
});

// Message event - for cache updates
self.addEventListener('message', event => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

// Background sync (untuk publish transaksi saat online)
self.addEventListener('sync', event => {
    if (event.tag === 'sync-transactions') {
        event.waitUntil(
            // Queue untuk sync pending transactions
            new Promise((resolve) => {
                console.log('Background sync: syncing transactions');
                resolve();
            })
        );
    }
});
