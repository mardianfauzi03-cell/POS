/**
 * Mobile UX, Viewport Safe-Area, Bottom Nav & Global PWA Bootstrap
 */
(function () {
    'use strict';

    const basePath = (function () {
        if (window.POS_BASE_PATH !== undefined) return window.POS_BASE_PATH;
        if (window.POS_BASE_URL) {
            try {
                return new URL(window.POS_BASE_URL).pathname.replace(/\/+$/, '');
            } catch (e) {}
        }
        const m = window.location.pathname.match(/^(.*?)\/(?:modules|app|auth|api)\//);
        return m ? m[1] : '';
    })();

    // 1. Ensure viewport-fit=cover & valid zoom support for iPhone safe area
    function ensureViewportCover() {
        let meta = document.querySelector('meta[name="viewport"]');
        if (!meta) {
            meta = document.createElement('meta');
            meta.name = 'viewport';
            meta.content = 'width=device-width, initial-scale=1.0, viewport-fit=cover';
            document.head.appendChild(meta);
            return;
        }
        let content = meta.getAttribute('content') || 'width=device-width, initial-scale=1.0';
        if (!/viewport-fit\s*=/.test(content)) {
            content += ', viewport-fit=cover';
            meta.setAttribute('content', content);
        }
    }

    // 2. Ensure PWA Manifest & Service Worker registration on every page
    function ensurePwaMetaAndSw() {
        if (!document.querySelector('link[rel="manifest"]')) {
            const manifestLink = document.createElement('link');
            manifestLink.rel = 'manifest';
            manifestLink.href = basePath + '/manifest.json';
            document.head.appendChild(manifestLink);
        }
        if (!document.querySelector('link[rel="apple-touch-icon"]')) {
            const appleIcon = document.createElement('link');
            appleIcon.rel = 'apple-touch-icon';
            appleIcon.href = basePath + '/assets/icons/icon-192.png';
            document.head.appendChild(appleIcon);
        }
        if ('serviceWorker' in navigator && !window._posSwRegistered) {
            window._posSwRegistered = true;
            window.addEventListener('load', function () {
                navigator.serviceWorker.register(basePath + '/sw.js', {
                    scope: (basePath || '') + '/'
                }).catch(function (err) {
                    console.warn('SW registration skipped:', err && err.message ? err.message : err);
                });
            });
        }
    }

    // 3. Fallback sidebar/dropdown handler if a page forgot to load common.js
    function ensureSidebarFallbackControls() {
        const sidebar = document.getElementById('sidebar');
        if (!sidebar) return;

        let overlay = document.querySelector('.sidebar-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.className = 'sidebar-overlay';
            document.body.appendChild(overlay);
        }

        function setSidebarState(show) {
            if (window.POSSidebar && typeof window.POSSidebar.toggleDrawer === 'function') {
                window.POSSidebar.toggleDrawer(show);
                return;
            }
            if (show) {
                sidebar.classList.add('show');
                overlay.classList.add('show');
            } else {
                sidebar.classList.remove('show');
                overlay.classList.remove('show');
            }
        }

        // Bottom nav "Lainnya" button opens drawer
        const bottomMoreBtn = document.getElementById('mobileBottomMoreBtn');
        if (bottomMoreBtn) {
            bottomMoreBtn.addEventListener('click', function (e) {
                e.preventDefault();
                setSidebarState(!sidebar.classList.contains('show'));
            });
        }

        // Close drawer when a modal opens so layers never collide
        document.addEventListener('show.bs.modal', function () {
            setSidebarState(false);
        });

        // If common.js wasn't loaded, attach fallback toggle & independent accordion controls
        if (!window.dropdownListenersAttached && !(window.POSSidebar && typeof window.POSSidebar.init === 'function')) {
            document.addEventListener('click', function (e) {
                if (window.dropdownListenersAttached || (window.POSSidebar && window.POSSidebar._initialized)) return;
                const toggleBtn = e.target.closest('#menuToggle, .menu-toggle, .menu-toggle-mobile, [data-toggle="sidebar"]');
                if (toggleBtn) {
                    e.preventDefault();
                    setSidebarState(!sidebar.classList.contains('show'));
                    return;
                }
                if (e.target.closest('#sidebarCloseBtn') || e.target === overlay) {
                    e.preventDefault();
                    setSidebarState(false);
                    return;
                }
                const navLink = e.target.closest('.sidebar-menu a[href]:not(.dropdown-toggle)');
                if (navLink && window.innerWidth <= 1024) {
                    setSidebarState(false);
                    return;
                }
                const ddToggle = e.target.closest('.sidebar-menu .dropdown-toggle');
                if (ddToggle) {
                    e.preventDefault();
                    e.stopPropagation();
                    const dd = ddToggle.closest('.dropdown');
                    if (dd) {
                        const nextOpen = !dd.classList.contains('open');
                        dd.classList.toggle('open', nextOpen);
                        ddToggle.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
                    }
                }
            });
        }
    }

    // 4. Detect virtual keyboard open on touch devices to avoid bottom-nav overlap
    function setupVirtualKeyboardGuard() {
        const isSmallViewport = function () {
            return window.innerWidth <= 1024;
        };

        document.addEventListener('focusin', function (e) {
            if (!isSmallViewport()) return;
            const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
            if (tag === 'input' || tag === 'textarea' || tag === 'select') {
                const type = (e.target.type || '').toLowerCase();
                if (type !== 'checkbox' && type !== 'radio' && type !== 'button' && type !== 'submit') {
                    document.body.classList.add('pos-keyboard-open');
                }
            }
        });

        document.addEventListener('focusout', function () {
            setTimeout(function () {
                const active = document.activeElement;
                const tag = (active && active.tagName) ? active.tagName.toLowerCase() : '';
                if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
                    document.body.classList.remove('pos-keyboard-open');
                }
            }, 120);
        });

        if (window.visualViewport) {
            let baseHeight = window.innerHeight;
            const refreshBaseline = function () {
                const active = document.activeElement;
                const tag = (active && active.tagName) ? active.tagName.toLowerCase() : '';
                if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
                    baseHeight = Math.max(window.innerHeight || 0, window.visualViewport.height || 0);
                    document.body.classList.remove('pos-keyboard-open');
                }
            };
            window.addEventListener('orientationchange', function () {
                setTimeout(function () {
                    baseHeight = Math.max(window.innerHeight || 0, window.visualViewport.height || 0);
                    document.body.classList.remove('pos-keyboard-open');
                }, 250);
            });
            window.visualViewport.addEventListener('resize', function () {
                if (!isSmallViewport()) {
                    document.body.classList.remove('pos-keyboard-open');
                    return;
                }
                const curH = window.visualViewport.height;
                if (curH > baseHeight) {
                    baseHeight = curH;
                }
                if (curH < baseHeight * 0.78) {
                    document.body.classList.add('pos-keyboard-open');
                } else {
                    document.body.classList.remove('pos-keyboard-open');
                    refreshBaseline();
                }
            });
        }
    }

    // 5. Global Online/Offline UI Indicator
    function setupNetworkIndicator() {
        function updateStatus() {
            const online = navigator.onLine;
            const bar = document.getElementById('posGlobalOfflineBar');
            const drawerPill = document.getElementById('sidebarNetPill');

            if (bar) {
                if (!online) {
                    bar.className = 'pos-global-offline-bar is-offline';
                    bar.innerHTML = '<i class="fas fa-wifi"></i> <span>Mode Offline — Koneksi server terputus. Transaksi kasir disimpan ke antrean lokal.</span>';
                } else if (!bar.dataset.syncing) {
                    bar.className = 'pos-global-offline-bar';
                    bar.innerHTML = '';
                }
            }

            if (drawerPill) {
                if (online) {
                    drawerPill.className = 'pos-net-pill is-online';
                    drawerPill.innerHTML = '<i class="fas fa-circle" style="font-size:7px;"></i> Online';
                } else {
                    drawerPill.className = 'pos-net-pill is-offline';
                    drawerPill.innerHTML = '<i class="fas fa-circle" style="font-size:7px;"></i> Offline';
                }
            }
        }

        window.addEventListener('online', updateStatus);
        window.addEventListener('offline', updateStatus);
        updateStatus();
    }

    ensureViewportCover();
    ensurePwaMetaAndSw();

    document.addEventListener('DOMContentLoaded', function () {
        if (window.location.pathname.toLowerCase().indexOf('sales.php') !== -1) {
            document.body.classList.add('pos-sales-page');
        }
        ensureSidebarFallbackControls();
        setupVirtualKeyboardGuard();
        setupNetworkIndicator();
    });
})();
