/**
 * Offline Cashier Transaction Queue, IndexedDB Persistence & Sync History
 * - Stores offline POS sales in IndexedDB (with automatic legacy localStorage migration)
 * - Preserves unique clientTxId & offline_created_at timestamp across browser restarts
 * - Syncs safely via server-side idempotency & tracks per-tx sync history
 * - Exposes POSOfflineSnapshots for offline catalog, customers & active discounts
 */
(function () {
    'use strict';
    if (window.POSOfflineQueue && window.POSOfflineSnapshots) {
        return;
    }

    const DB_NAME = 'pos_offline_db_v1';
    const DB_VERSION = 1;
    const STORE_QUEUE = 'tx_queue';
    const STORE_HISTORY = 'sync_history';
    const STORE_SNAPSHOTS = 'snapshots';
    const LEGACY_STORAGE_KEY = 'pos_offline_tx_queue_v1';
    const FALLBACK_LS_QUEUE = 'pos_offline_tx_queue_idb_mirror_v1';
    const FALLBACK_LS_HISTORY = 'pos_offline_sync_history_v1';
    const SNAPSHOT_LS_PREFIX = 'pos_offline_snap_';

    let dbPromise = null;
    let memQueue = readLocalFallback(FALLBACK_LS_QUEUE);
    let memHistory = readLocalFallback(FALLBACK_LS_HISTORY);
    let isSyncing = false;
    let activeTab = 'queue';

    function readLocalFallback(key) {
        try {
            const raw = localStorage.getItem(key);
            if (!raw) return [];
            const parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function writeLocalFallback(key, list) {
        try {
            localStorage.setItem(key, JSON.stringify(list || []));
        } catch (e) {}
    }

    function openDb() {
        if (dbPromise) return dbPromise;
        if (typeof indexedDB === 'undefined') {
            dbPromise = Promise.resolve(null);
            return dbPromise;
        }
        dbPromise = new Promise((resolve) => {
            try {
                const req = indexedDB.open(DB_NAME, DB_VERSION);
                req.onupgradeneeded = function (e) {
                    const db = e.target.result;
                    if (!db.objectStoreNames.contains(STORE_QUEUE)) {
                        db.createObjectStore(STORE_QUEUE, { keyPath: 'clientTxId' });
                    }
                    if (!db.objectStoreNames.contains(STORE_HISTORY)) {
                        const hs = db.createObjectStore(STORE_HISTORY, { keyPath: 'id', autoIncrement: true });
                        hs.createIndex('by_syncedAt', 'syncedAt', { unique: false });
                    }
                    if (!db.objectStoreNames.contains(STORE_SNAPSHOTS)) {
                        db.createObjectStore(STORE_SNAPSHOTS, { keyPath: 'key' });
                    }
                };
                req.onsuccess = function () {
                    resolve(req.result);
                };
                req.onerror = function () {
                    resolve(null);
                };
            } catch (e) {
                resolve(null);
            }
        });
        return dbPromise;
    }

    async function idbGetAll(storeName) {
        const db = await openDb();
        if (!db) return null;
        return new Promise((resolve) => {
            try {
                const tx = db.transaction(storeName, 'readonly');
                const store = tx.objectStore(storeName);
                const req = store.getAll();
                req.onsuccess = () => resolve(Array.isArray(req.result) ? req.result : []);
                req.onerror = () => resolve(null);
            } catch (e) {
                resolve(null);
            }
        });
    }

    async function idbPut(storeName, obj) {
        const db = await openDb();
        if (!db) return false;
        return new Promise((resolve) => {
            try {
                const tx = db.transaction(storeName, 'readwrite');
                const store = tx.objectStore(storeName);
                store.put(obj);
                tx.oncomplete = () => resolve(true);
                tx.onerror = () => resolve(false);
            } catch (e) {
                resolve(false);
            }
        });
    }

    async function idbDelete(storeName, key) {
        const db = await openDb();
        if (!db) return false;
        return new Promise((resolve) => {
            try {
                const tx = db.transaction(storeName, 'readwrite');
                tx.objectStore(storeName).delete(key);
                tx.oncomplete = () => resolve(true);
                tx.onerror = () => resolve(false);
            } catch (e) {
                resolve(false);
            }
        });
    }

    async function idbGet(storeName, key) {
        const db = await openDb();
        if (!db) return null;
        return new Promise((resolve) => {
            try {
                const tx = db.transaction(storeName, 'readonly');
                const req = tx.objectStore(storeName).get(key);
                req.onsuccess = () => resolve(req.result || null);
                req.onerror = () => resolve(null);
            } catch (e) {
                resolve(null);
            }
        });
    }

    async function hydrateFromIdb() {
        // Migrate legacy v1 localStorage queue if present
        const legacy = readLocalFallback(LEGACY_STORAGE_KEY);
        if (legacy.length > 0) {
            for (const item of legacy) {
                if (item && item.clientTxId) {
                    if (!memQueue.some(m => m.clientTxId === item.clientTxId)) {
                        memQueue.push(item);
                    }
                    await idbPut(STORE_QUEUE, item);
                }
            }
            writeLocalFallback(FALLBACK_LS_QUEUE, memQueue);
            try { localStorage.removeItem(LEGACY_STORAGE_KEY); } catch (e) {}
        }

        const q = await idbGetAll(STORE_QUEUE);
        if (Array.isArray(q)) {
            q.sort((a, b) => new Date(a.createdAt || 0) - new Date(b.createdAt || 0));
            memQueue = q;
            writeLocalFallback(FALLBACK_LS_QUEUE, memQueue);
        }

        const h = await idbGetAll(STORE_HISTORY);
        if (Array.isArray(h)) {
            h.sort((a, b) => new Date(b.syncedAt || 0) - new Date(a.syncedAt || 0));
            memHistory = h.slice(0, 50);
            writeLocalFallback(FALLBACK_LS_HISTORY, memHistory);
        }

        renderQueueStatus();
        if (typeof navigator !== 'undefined' && navigator.onLine && memQueue.length > 0) {
            setTimeout(() => syncAll(false), 1400);
        }
    }

    function getProcessSaleEndpoint() {
        const basePath = (typeof window.POS_BASE_PATH === 'string') ? window.POS_BASE_PATH.replace(/\/$/, '') : '/pos';
        return basePath + '/modules/sales/process_sale.php';
    }

    function generateClientTxId() {
        const uid = (typeof window.POS_CURRENT_USER_ID !== 'undefined' && window.POS_CURRENT_USER_ID)
            ? ('u' + window.POS_CURRENT_USER_ID + '-')
            : '';
        return 'tx-' + uid + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
    }

    function formatRp(n) {
        try {
            return new Intl.NumberFormat('id-ID').format(Math.round(Number(n) || 0));
        } catch (e) {
            return String(Math.round(Number(n) || 0));
        }
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function serializeFormEntries(formEl) {
        const fd = new FormData(formEl);
        const entries = [];
        fd.forEach((value, key) => {
            if (typeof value === 'string') {
                entries.push([key, value]);
            }
        });
        return entries;
    }

    function setEntryValue(entries, key, val) {
        for (let i = 0; i < entries.length; i++) {
            if (entries[i][0] === key) {
                entries[i][1] = String(val);
                return;
            }
        }
        entries.push([key, String(val)]);
    }

    function entriesToFormData(entries) {
        const fd = new FormData();
        (entries || []).forEach(([k, v]) => fd.append(k, v));
        return fd;
    }

    async function appendHistoryRecord(record) {
        const entry = Object.assign({
            syncedAt: new Date().toISOString()
        }, record);
        memHistory.unshift(entry);
        if (memHistory.length > 50) memHistory = memHistory.slice(0, 50);
        writeLocalFallback(FALLBACK_LS_HISTORY, memHistory);
        await idbPut(STORE_HISTORY, entry);
    }

    async function persistQueueItem(item) {
        const idx = memQueue.findIndex(q => q.clientTxId === item.clientTxId);
        if (idx >= 0) memQueue[idx] = item;
        else memQueue.push(item);
        writeLocalFallback(FALLBACK_LS_QUEUE, memQueue);
        await idbPut(STORE_QUEUE, item);
        renderQueueStatus();
    }

    async function removeQueueItem(clientTxId) {
        memQueue = memQueue.filter(q => q.clientTxId !== clientTxId);
        writeLocalFallback(FALLBACK_LS_QUEUE, memQueue);
        await idbDelete(STORE_QUEUE, clientTxId);
        renderQueueStatus();
    }

    async function enqueueFromForm(formEl, meta) {
        if (!formEl) return null;
        const entries = serializeFormEntries(formEl);
        let clientTxId = '';
        for (let i = 0; i < entries.length; i++) {
            if (entries[i][0] === 'client_tx_id' && entries[i][1]) {
                clientTxId = entries[i][1];
                break;
            }
        }
        if (!clientTxId) {
            clientTxId = generateClientTxId();
            entries.push(['client_tx_id', clientTxId]);
        }

        const existing = memQueue.find((q) => q.clientTxId === clientTxId);
        if (existing) {
            return existing;
        }

        const createdIso = new Date().toISOString();
        setEntryValue(entries, 'is_offline_sync', '1');
        setEntryValue(entries, 'offline_created_at', createdIso);

        const item = {
            clientTxId,
            createdAt: createdIso,
            userId: Number(window.POS_CURRENT_USER_ID || 0),
            username: String(window.POS_CURRENT_USERNAME || ''),
            total: Number(meta && meta.total) || 0,
            customerName: (meta && meta.customerName) || 'Umum',
            method: (meta && meta.method) || 'cash',
            itemCount: Number(meta && meta.itemCount) || 0,
            status: 'pending',
            attempts: 0,
            lastAttemptAt: null,
            lastError: '',
            entries
        };

        await persistQueueItem(item);
        return item;
    }

    async function syncSingleItem(item) {
        item.status = 'syncing';
        item.lastAttemptAt = new Date().toISOString();
        renderQueueModalBody();

        const entries = Array.isArray(item.entries) ? item.entries.slice() : [];
        setEntryValue(entries, 'is_offline_sync', '1');
        if (item.createdAt) {
            setEntryValue(entries, 'offline_created_at', item.createdAt);
        }

        const resp = await fetch(getProcessSaleEndpoint(), {
            method: 'POST',
            body: entriesToFormData(entries)
        });

        if (resp.status === 401) {
            throw Object.assign(new Error('Sesi login habis. Silakan login kembali lalu klik Sinkronkan.'), { isAuthError: true });
        }

        const text = await resp.text();
        let data = null;
        try {
            data = JSON.parse(text);
        } catch (e) {
            throw new Error('Respon server tidak valid (HTTP ' + resp.status + ').');
        }

        if (data && data.success === true) {
            await removeQueueItem(item.clientTxId);
            await appendHistoryRecord({
                clientTxId: item.clientTxId,
                createdAt: item.createdAt,
                syncedAt: new Date().toISOString(),
                receiptNumber: data.receipt_number || '-',
                customerName: item.customerName || 'Umum',
                total: Number(data.total || item.total || 0),
                status: data.deduplicated ? 'deduplicated' : 'synced',
                needsStockOpname: !!data.needs_stock_opname,
                warning: data.needs_stock_opname
                    ? ('Stok server menjadi minus (' + ((data.negative_stock_items || []).join(', ') || 'cek opname') + ')')
                    : ''
            });
            return { ok: true, data };
        }

        const errMsg = (data && data.message) ? data.message : 'Gagal diproses server.';
        item.status = 'failed';
        item.attempts = (item.attempts || 0) + 1;
        item.lastError = errMsg;
        await persistQueueItem(item);
        return { ok: false, error: errMsg };
    }

    async function syncAll(manual, targetClientTxId) {
        if (isSyncing) return { synced: 0, remaining: memQueue.length };
        if (typeof navigator !== 'undefined' && !navigator.onLine) {
            if (manual && typeof showPosToast === 'function') {
                showPosToast('Masih dalam mode offline. Koneksi internet diperlukan untuk sinkronisasi.', 'warning');
            }
            renderQueueStatus();
            return { synced: 0, remaining: memQueue.length };
        }

        const list = targetClientTxId
            ? memQueue.filter(q => q.clientTxId === targetClientTxId)
            : memQueue.slice();

        if (!list.length) {
            renderQueueStatus();
            return { synced: 0, remaining: memQueue.length };
        }

        isSyncing = true;
        renderQueueStatus();

        let syncedCount = 0;
        let opnameWarnings = 0;
        let authStopped = false;

        for (let i = 0; i < list.length; i++) {
            const item = list[i];
            try {
                const res = await syncSingleItem(item);
                if (res.ok) {
                    syncedCount++;
                    if (res.data && res.data.needs_stock_opname) opnameWarnings++;
                }
            } catch (err) {
                item.status = err && err.isAuthError ? 'failed' : 'pending';
                item.attempts = (item.attempts || 0) + 1;
                item.lastError = (err && err.message) ? err.message : 'Koneksi terputus saat sinkronisasi.';
                await persistQueueItem(item);
                if (err && err.isAuthError) {
                    authStopped = true;
                }
                break;
            }
        }

        isSyncing = false;
        renderQueueStatus();

        if (authStopped && manual) {
            alert('Sesi Anda telah berakhir. Data transaksi tetap tersimpan aman di antrean lokal. Silakan login kembali untuk melanjutkan sinkronisasi.');
        } else if (syncedCount > 0) {
            let msg = syncedCount + ' transaksi offline tersinkron ke server.';
            if (opnameWarnings > 0) {
                msg += ' (' + opnameWarnings + ' transaksi menyebabkan stok minus — perlu stok opname!)';
            }
            if (typeof showPosToast === 'function') {
                showPosToast(msg, opnameWarnings > 0 ? 'warning' : 'success');
            } else if (manual) {
                alert(msg);
            }
        } else if (manual && memQueue.length > 0) {
            alert('Beberapa transaksi gagal disinkronkan. Periksa detail error di modal Antrean Offline.');
        }

        return { synced: syncedCount, remaining: memQueue.length };
    }

    function ensureUiElements() {
        if (!document.getElementById('posOfflineQueueModal')) {
            const modalHtml = `
                <div class="modal fade" id="posOfflineQueueModal" tabindex="-1" aria-labelledby="posOfflineQueueModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header bg-dark text-white">
                                <h5 class="modal-title fs-6" id="posOfflineQueueModalLabel">
                                    <i class="fas fa-cloud-arrow-up me-2"></i>Transaksi Offline &amp; Sinkronisasi
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body">
                                <ul class="nav nav-pills nav-fill mb-3" id="posOfflineTabs" role="tablist">
                                    <li class="nav-item" role="presentation">
                                        <button type="button" class="nav-link active py-1 small fw-semibold" data-offline-tab="queue">
                                            Antrean (<span id="posOffTabQueueCount">0</span>)
                                        </button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button type="button" class="nav-link py-1 small fw-semibold" data-offline-tab="history">
                                            Riwayat Sync (<span id="posOffTabHistCount">0</span>)
                                        </button>
                                    </li>
                                </ul>
                                <div id="posOfflineQueueBody"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                                <button type="button" class="btn btn-primary btn-sm" id="btnTriggerSyncOfflineQueue">
                                    <i class="fas fa-rotate me-1"></i> Sinkronkan Semua
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            document.body.insertAdjacentHTML('beforeend', modalHtml);

            document.querySelectorAll('#posOfflineTabs [data-offline-tab]').forEach(tabBtn => {
                tabBtn.addEventListener('click', function () {
                    activeTab = this.getAttribute('data-offline-tab') || 'queue';
                    document.querySelectorAll('#posOfflineTabs [data-offline-tab]').forEach(b => {
                        b.classList.toggle('active', b === this);
                    });
                    renderQueueModalBody();
                });
            });

            const syncBtn = document.getElementById('btnTriggerSyncOfflineQueue');
            if (syncBtn) {
                syncBtn.addEventListener('click', () => syncAll(true));
            }
        }

        if (!document.getElementById('posOfflineQueuePill')) {
            const pill = document.createElement('button');
            pill.type = 'button';
            pill.id = 'posOfflineQueuePill';
            pill.className = 'btn btn-warning btn-sm fw-bold shadow-sm d-none';
            pill.style.cssText = 'position:fixed;right:14px;bottom:86px;z-index:1060;border-radius:999px;min-height:40px;padding:6px 14px;display:inline-flex;align-items:center;gap:6px;';
            pill.addEventListener('click', () => {
                renderQueueModalBody();
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('posOfflineQueueModal')).show();
                }
            });
            document.body.appendChild(pill);
        }
    }

    function renderQueueModalBody() {
        const body = document.getElementById('posOfflineQueueBody');
        const qCountEl = document.getElementById('posOffTabQueueCount');
        const hCountEl = document.getElementById('posOffTabHistCount');
        if (qCountEl) qCountEl.textContent = String(memQueue.length);
        if (hCountEl) hCountEl.textContent = String(memHistory.length);
        if (!body) return;

        if (activeTab === 'history') {
            if (!memHistory.length) {
                body.innerHTML = '<div class="text-center text-muted py-4 small">Belum ada riwayat sinkronisasi.</div>';
                return;
            }
            body.innerHTML = memHistory.map(h => {
                const badge = h.status === 'deduplicated'
                    ? '<span class="badge bg-info text-dark">Duplikat Dicegah</span>'
                    : (h.needsStockOpname
                        ? '<span class="badge bg-warning text-dark">Tersinkron (Perlu Opname)</span>'
                        : '<span class="badge bg-success">Tersinkron</span>');
                const warnHtml = h.warning
                    ? `<div class="text-warning-emphasis small mt-1"><i class="fas fa-exclamation-triangle me-1"></i>${escapeHtml(h.warning)}</div>`
                    : '';
                return `
                    <div class="border rounded-3 p-2 mb-2 bg-white">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-bold small">${escapeHtml(h.receiptNumber || '-')} &bull; ${escapeHtml(h.customerName || 'Umum')}</div>
                                <div class="text-muted" style="font-size:0.74rem;">Offline: ${escapeHtml(new Date(h.createdAt).toLocaleString('id-ID'))}<br>Sync: ${escapeHtml(new Date(h.syncedAt).toLocaleString('id-ID'))}</div>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold text-dark small">Rp ${formatRp(h.total)}</div>
                                ${badge}
                            </div>
                        </div>
                        ${warnHtml}
                    </div>
                `;
            }).join('');
            return;
        }

        if (!memQueue.length) {
            body.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-circle-check text-success fs-3 mb-2 d-block"></i>Tidak ada transaksi offline yang tertunda.</div>';
            return;
        }

        body.innerHTML = memQueue.map((item) => {
            const statusBadge = item.status === 'failed'
                ? '<span class="badge bg-danger">Gagal</span>'
                : (item.status === 'syncing'
                    ? '<span class="badge bg-info text-dark">Mengirim...</span>'
                    : '<span class="badge bg-warning text-dark">Tersimpan Lokal</span>');
            const errHtml = item.lastError
                ? `<div class="text-danger small mt-1"><i class="fas fa-triangle-exclamation me-1"></i>${escapeHtml(item.lastError)}</div>`
                : '';
            const timeStr = new Date(item.createdAt).toLocaleString('id-ID');

            return `
                <div class="border rounded-3 p-2 mb-2 bg-light">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-bold small">${escapeHtml(item.customerName)} (${item.itemCount} item)</div>
                            <div class="text-muted" style="font-size:0.74rem;">ID: ${escapeHtml(item.clientTxId)}<br>${escapeHtml(timeStr)} &bull; ${escapeHtml(String(item.method).toUpperCase())}</div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold text-primary small">Rp ${formatRp(item.total)}</div>
                            ${statusBadge}
                        </div>
                    </div>
                    ${errHtml}
                    <div class="d-flex justify-content-end gap-2 mt-2">
                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" data-retry-tx="${escapeHtml(item.clientTxId)}">
                            <i class="fas fa-rotate me-1"></i>Coba Sync
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" data-remove-tx="${escapeHtml(item.clientTxId)}">
                            <i class="fas fa-trash me-1"></i>Hapus
                        </button>
                    </div>
                </div>
            `;
        }).join('');

        body.querySelectorAll('[data-retry-tx]').forEach((btn) => {
            btn.addEventListener('click', () => {
                syncAll(true, btn.getAttribute('data-retry-tx'));
            });
        });
        body.querySelectorAll('[data-remove-tx]').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (confirm('Hapus transaksi offline ini dari antrean lokal? Data yang dihapus tidak bisa dikirim ke server.')) {
                    removeQueueItem(btn.getAttribute('data-remove-tx'));
                }
            });
        });
    }

    function renderQueueStatus() {
        ensureUiElements();
        const pill = document.getElementById('posOfflineQueuePill');
        const syncBtn = document.getElementById('btnTriggerSyncOfflineQueue');
        if (syncBtn) syncBtn.disabled = isSyncing || !memQueue.length;

        if (pill) {
            if (memQueue.length > 0 || memHistory.length > 0) {
                const failedCount = memQueue.filter((q) => q.status === 'failed').length;
                pill.classList.remove('d-none', 'btn-warning', 'btn-danger', 'btn-info', 'btn-outline-secondary', 'bg-white');
                if (isSyncing) {
                    pill.classList.add('btn-info');
                    pill.innerHTML = '<i class="fas fa-rotate fa-spin"></i> Sinkron (' + memQueue.length + ')';
                } else if (memQueue.length === 0) {
                    // Keep compact sync history toggle on sales page or hide if empty pending on other pages
                    pill.classList.add('d-none');
                } else if (failedCount > 0) {
                    pill.classList.add('btn-danger');
                    pill.innerHTML = '<i class="fas fa-triangle-exclamation"></i> Antrean Offline (' + memQueue.length + ')';
                } else {
                    pill.classList.add('btn-warning');
                    pill.innerHTML = '<i class="fas fa-cloud-arrow-up"></i> Antrean Offline (' + memQueue.length + ')';
                }
            } else {
                pill.classList.add('d-none');
            }
        }
        renderQueueModalBody();
    }

    // Snapshot Store (Products / Customers / Discounts for offline cashier usability)
    const POSOfflineSnapshots = {
        save: async function (key, value) {
            const payload = { key, updatedAt: new Date().toISOString(), value };
            try {
                localStorage.setItem(SNAPSHOT_LS_PREFIX + key, JSON.stringify(payload));
            } catch (e) {}
            await idbPut(STORE_SNAPSHOTS, payload);
        },
        load: async function (key) {
            const rec = await idbGet(STORE_SNAPSHOTS, key);
            if (rec && rec.value !== undefined) return rec.value;
            try {
                const raw = localStorage.getItem(SNAPSHOT_LS_PREFIX + key);
                if (raw) {
                    const parsed = JSON.parse(raw);
                    return parsed ? parsed.value : null;
                }
            } catch (e) {}
            return null;
        },
        loadSync: function (key) {
            try {
                const raw = localStorage.getItem(SNAPSHOT_LS_PREFIX + key);
                if (raw) {
                    const parsed = JSON.parse(raw);
                    return parsed ? parsed.value : null;
                }
            } catch (e) {}
            return null;
        }
    };

    window.addEventListener('online', () => {
        if (memQueue.length > 0) {
            setTimeout(() => syncAll(false), 900);
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        hydrateFromIdb();
    });

    window.POSOfflineSnapshots = POSOfflineSnapshots;
    window.POSOfflineQueue = {
        generateClientTxId,
        enqueueFromForm,
        syncAll,
        getPendingCount: () => memQueue.length,
        getHistoryCount: () => memHistory.length,
        openModal: (tab) => {
            if (tab === 'history' || tab === 'queue') activeTab = tab;
            renderQueueStatus();
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('posOfflineQueueModal')).show();
            }
        }
    };
})();
