/**
 * POS Session Timeout Monitor & Safe App Updater (Tanpa Hapus Cookies / Session / Offline Queue)
 */
(function (window, document) {
    'use strict';

    const BASE_URL = (window.POS_BASE_URL || '').replace(/\/$/, '');
    const INSTALLED_VERSION = window.POS_APP_VERSION_INFO || {
        app_version: '2.5.0',
        build_id: '2027010101',
        release_date: '2027-01-01',
        asset_version: '2.5.0-2027010101'
    };

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return window.CSRF_TOKEN || (meta ? meta.getAttribute('content') : '') || '';
    }

    /* ============================================================
     * 1. SESSION TIMEOUT MONITOR & WARNING COUNTDOWN
     * ============================================================ */
    let sessionCountdownTimer = null;
    let warnModalVisible = false;

    function formatMinSec(sec) {
        const s = Math.max(0, parseInt(sec, 10) || 0);
        const m = Math.floor(s / 60);
        const r = s % 60;
        return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }

    function ensureSessionWarnModal() {
        let el = document.getElementById('posSessionWarnOverlay');
        if (el) return el;
        el = document.createElement('div');
        el.id = 'posSessionWarnOverlay';
        el.style.cssText = 'position:fixed;inset:0;z-index:2050;background:rgba(15,23,42,0.58);backdrop-filter:blur(2px);display:none;align-items:center;justify-content:center;padding:16px;';
        el.innerHTML = `
            <div style="width:100%;max-width:380px;background:#fff;border-radius:16px;box-shadow:0 20px 44px rgba(15,23,42,.26);overflow:hidden;border:1px solid #e2e8f0;">
                <div style="padding:22px 20px 16px;text-align:center;">
                    <div style="width:52px;height:52px;margin:0 auto 12px;border-radius:50%;background:#fffbeb;color:#d97706;display:flex;align-items:center;justify-content:center;font-size:22px;">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h6 class="fw-bold mb-1 text-dark">Sesi Login Akan Berakhir</h6>
                    <p class="small text-muted mb-2">Tidak ada aktivitas terdeteksi. Anda akan logout otomatis dalam:</p>
                    <div id="posSessionCountdownVal" style="font-size:26px;font-weight:800;color:#dc2626;letter-spacing:1px;">02:00</div>
                </div>
                <div class="d-flex gap-2 px-3 pb-3">
                    <a href="${BASE_URL}/auth/logout.php" class="btn btn-outline-secondary flex-fill fw-semibold">Logout</a>
                    <button type="button" id="btnExtendPosSession" class="btn btn-primary flex-fill fw-bold">Lanjutkan Sesi</button>
                </div>
            </div>
        `;
        document.body.appendChild(el);
        document.getElementById('btnExtendPosSession')?.addEventListener('click', extendSessionNow);
        return el;
    }

    function hideSessionWarnModal() {
        warnModalVisible = false;
        if (sessionCountdownTimer) {
            clearInterval(sessionCountdownTimer);
            sessionCountdownTimer = null;
        }
        const el = document.getElementById('posSessionWarnOverlay');
        if (el) el.style.display = 'none';
    }

    function showSessionWarnModal(initialSec) {
        const el = ensureSessionWarnModal();
        const cdEl = document.getElementById('posSessionCountdownVal');
        let left = Math.max(1, parseInt(initialSec, 10) || 120);
        if (cdEl) cdEl.textContent = formatMinSec(left);
        el.style.display = 'flex';
        warnModalVisible = true;

        if (sessionCountdownTimer) clearInterval(sessionCountdownTimer);
        sessionCountdownTimer = setInterval(() => {
            left--;
            if (cdEl) cdEl.textContent = formatMinSec(left);
            if (left <= 0) {
                clearInterval(sessionCountdownTimer);
                window.location.href = BASE_URL + '/auth/login.php?expired=1&reason=idle_timeout';
            }
        }, 1000);
    }

    function extendSessionNow() {
        const fd = new FormData();
        fd.append('action', 'extend');
        fd.append('csrf_token', getCsrfToken());
        fetch(BASE_URL + '/api/session.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': getCsrfToken() },
            body: fd
        })
            .then((r) => r.json())
            .then((res) => {
                if (res && res.success) {
                    hideSessionWarnModal();
                } else if (res && res.session_expired) {
                    window.location.href = BASE_URL + '/auth/login.php?expired=1';
                }
            })
            .catch(() => {});
    }

    function checkSessionStatus() {
        if (!navigator.onLine) return;
        fetch(BASE_URL + '/api/session.php?action=status', {
            credentials: 'same-origin',
            cache: 'no-store'
        })
            .then((r) => r.json())
            .then((res) => {
                if (!res) return;
                if (res.session_expired || res.loggedin === false) {
                    window.location.href = BASE_URL + '/auth/login.php?expired=1';
                    return;
                }
                const remIdle = typeof res.remaining_idle_sec === 'number' ? res.remaining_idle_sec : 99999;
                const remAbs = typeof res.remaining_abs_sec === 'number' ? res.remaining_abs_sec : 99999;
                const remMin = Math.min(remIdle, remAbs);
                const warnSec = res.warn_before_sec || 120;
                if (remMin <= warnSec && !warnModalVisible) {
                    showSessionWarnModal(remMin);
                } else if (remMin > warnSec && warnModalVisible) {
                    hideSessionWarnModal();
                }
            })
            .catch(() => {});
    }

    /* ============================================================
     * 2. SERVICE WORKER & SAFE APP UPDATER
     * ============================================================ */
    let swRegistration = null;
    let latestServerVersion = null;
    let updateStatus = 'up_to_date'; // up_to_date | update_available | downloading | ready | updated | failed

    function setUpdateStatus(status, extra) {
        updateStatus = status;
        window.dispatchEvent(new CustomEvent('pos:app-update-status', {
            detail: Object.assign({ status: status, installed: INSTALLED_VERSION, server: latestServerVersion }, extra || {})
        }));
    }

    function isSafeToAutoUpdate() {
        if (Array.isArray(window.cart) && window.cart.length > 0) return false;
        if (Array.isArray(window.purchaseCart) && window.purchaseCart.length > 0) return false;
        if (Array.isArray(window.deliveryCart) && window.deliveryCart.length > 0) return false;
        if (Array.isArray(window.poCart) && window.poCart.length > 0) return false;
        if (document.querySelector('.modal.show')) return false;
        if (window.__posOfflineSyncRunning) return false;
        try {
            const qRaw = localStorage.getItem('pos_offline_sales_queue') || localStorage.getItem('offline_sales_queue');
            if (qRaw && JSON.parse(qRaw).length > 0) return false;
        } catch (e) {}
        return true;
    }

    function showUpdateToast(serverInfo) {
        if (document.getElementById('posAppUpdateBanner')) return;
        const bar = document.createElement('div');
        bar.id = 'posAppUpdateBanner';
        bar.style.cssText = 'position:fixed;bottom:16px;right:16px;z-index:2040;max-width:360px;background:#0f172a;color:#fff;border-radius:14px;padding:12px 14px;box-shadow:0 12px 30px rgba(15,23,42,.35);display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:13px;';
        bar.innerHTML = `
            <div>
                <div class="fw-bold"><i class="fas fa-sync-alt text-info me-1"></i>Pembaruan POS Tersedia</div>
                <div style="font-size:11.5px;color:#cbd5e1;">Versi ${serverInfo ? serverInfo.app_version : 'baru'} siap diterapkan tanpa menghapus sesi atau data offline.</div>
            </div>
            <div class="d-flex gap-1 flex-shrink-0">
                <button type="button" class="btn btn-sm btn-outline-light" id="btnDismissPosUpdate">Nanti</button>
                <button type="button" class="btn btn-sm btn-info fw-bold" id="btnApplyPosUpdateNow">Perbarui</button>
            </div>
        `;
        document.body.appendChild(bar);
        document.getElementById('btnDismissPosUpdate')?.addEventListener('click', () => bar.remove());
        document.getElementById('btnApplyPosUpdateNow')?.addEventListener('click', () => {
            bar.remove();
            POSAppUpdater.applyUpdateNow();
        });
    }

    const POSAppUpdater = {
        getInstalledVersion: function () {
            return INSTALLED_VERSION;
        },

        getStatus: function () {
            return updateStatus;
        },

        registerServiceWorker: function () {
            if (!('serviceWorker' in navigator)) return Promise.resolve(null);
            const swUrl = BASE_URL + '/sw.js?v=' + encodeURIComponent(INSTALLED_VERSION.asset_version);
            return navigator.serviceWorker.register(swUrl)
                .then((reg) => {
                    swRegistration = reg;
                    if (reg.waiting) {
                        setUpdateStatus('ready');
                    }
                    reg.addEventListener('updatefound', () => {
                        setUpdateStatus('downloading');
                        const nw = reg.installing;
                        if (!nw) return;
                        nw.addEventListener('statechange', () => {
                            if (nw.state === 'installed' && navigator.serviceWorker.controller) {
                                setUpdateStatus('ready');
                            }
                        });
                    });
                    return reg;
                })
                .catch(() => null);
        },

        checkForUpdate: async function (options) {
            const opts = options || {};
            if (!navigator.onLine) {
                return { success: false, offline: true, status: updateStatus };
            }
            try {
                const r = await fetch(BASE_URL + '/api/app-version.php?_t=' + Date.now(), { cache: 'no-store' });
                if (!r.ok) throw new Error('HTTP ' + r.status);
                const serverInfo = await r.json();
                latestServerVersion = serverInfo;

                const hasNewBuild = serverInfo && serverInfo.asset_version && serverInfo.asset_version !== INSTALLED_VERSION.asset_version;
                if (!hasNewBuild) {
                    setUpdateStatus('up_to_date');
                    return { success: true, has_update: false, server: serverInfo, installed: INSTALLED_VERSION };
                }

                setUpdateStatus('update_available');
                if (swRegistration) {
                    await swRegistration.update().catch(() => {});
                }

                const alreadyReloaded = sessionStorage.getItem('pos_reloaded_for_build') === serverInfo.asset_version;
                if (!alreadyReloaded && opts.autoPrompt !== false) {
                    if (opts.autoReloadIfSafe && isSafeToAutoUpdate()) {
                        await this.applyUpdateNow();
                    } else {
                        showUpdateToast(serverInfo);
                    }
                }
                return { success: true, has_update: true, server: serverInfo, installed: INSTALLED_VERSION };
            } catch (err) {
                setUpdateStatus('failed', { error: err.message });
                return { success: false, error: err.message };
            }
        },

        applyUpdateNow: async function () {
            try {
                setUpdateStatus('downloading');
                if ('serviceWorker' in navigator) {
                    const reg = swRegistration || await navigator.serviceWorker.getRegistration();
                    if (reg) {
                        await reg.update().catch(() => {});
                        if (reg.waiting) {
                            reg.waiting.postMessage({ type: 'SKIP_WAITING' });
                        }
                    }
                }
                // Hapus HANYA cache aset statis SW (kasir-pos-*), JANGAN hapus cookies, session, localStorage, atau IndexedDB
                if ('caches' in window) {
                    const keys = await caches.keys();
                    await Promise.all(
                        keys.filter((k) => k.startsWith('kasir-pos-')).map((k) => caches.delete(k))
                    );
                }
                if (latestServerVersion && latestServerVersion.asset_version) {
                    sessionStorage.setItem('pos_reloaded_for_build', latestServerVersion.asset_version);
                }
                setUpdateStatus('updated');
                window.location.reload();
                return true;
            } catch (err) {
                setUpdateStatus('failed', { error: err.message });
                return false;
            }
        }
    };

    window.POSAppUpdater = POSAppUpdater;

    document.addEventListener('DOMContentLoaded', function () {
        POSAppUpdater.registerServiceWorker();
        setTimeout(() => POSAppUpdater.checkForUpdate({ autoPrompt: true, autoReloadIfSafe: false }), 3000);
        setInterval(() => POSAppUpdater.checkForUpdate({ autoPrompt: true, autoReloadIfSafe: false }), 600000);
        setInterval(checkSessionStatus, 60000);
    });
})(window, document);
