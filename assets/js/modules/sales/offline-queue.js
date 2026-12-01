/**
 * Offline Cashier Transaction Queue & Idempotency Sync
 * Queues failed/offline POS sales locally and syncs safely once online.
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'pos_offline_tx_queue_v1';
    let isSyncing = false;
    let lastSyncMessage = '';

    function readQueue() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            if (!raw) return [];
            const parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function writeQueue(items) {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
        } catch (e) {
            console.warn('[POSOfflineQueue] Storage write failed:', e);
        }
        renderQueueStatus();
    }

    function generateClientTxId() {
        return 'tx-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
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

    function entriesToFormData(entries) {
        const fd = new FormData();
        (entries || []).forEach(([k, v]) => fd.append(k, v));
        return fd;
    }

    function enqueueFromForm(formEl, meta) {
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

        const queue = readQueue();
        const existing = queue.find((q) => q.clientTxId === clientTxId);
        if (existing) {
            return existing;
        }

        const item = {
            clientTxId,
            createdAt: new Date().toISOString(),
            total: Number(meta && meta.total) || 0,
            customerName: (meta && meta.customerName) || 'Umum',
            method: (meta && meta.method) || 'cash',
            itemCount: Number(meta && meta.itemCount) || 0,
            status: 'pending',
            attempts: 0,
            lastError: '',
            entries
        };

        queue.push(item);
        writeQueue(queue);
        return item;
    }

    async function syncAll(manual) {
        if (isSyncing) return { synced: 0, remaining: readQueue().length };
        if (typeof navigator !== 'undefined' && !navigator.onLine) {
            if (manual && typeof showPosToast === 'function') {
                showPosToast('Masih dalam mode offline. Koneksi diperlukan untuk sinkronisasi.', 'warning');
            }
            renderQueueStatus();
            return { synced: 0, remaining: readQueue().length };
        }

        const queue = readQueue();
        if (!queue.length) {
            renderQueueStatus();
            return { synced: 0, remaining: 0 };
        }

        isSyncing = true;
        renderQueueStatus();

        let syncedCount = 0;
        const remaining = [];

        for (let i = 0; i < queue.length; i++) {
            const item = queue[i];
            item.status = 'syncing';
            renderQueueModalBody();

            try {
                const resp = await fetch('process_sale.php', {
                    method: 'POST',
                    body: entriesToFormData(item.entries)
                });
                const text = await resp.text();
                let data = null;
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    throw new Error('Respon server tidak valid saat sinkronisasi.');
                }

                if (data && data.success === true) {
                    syncedCount++;
                } else {
                    item.status = 'failed';
                    item.attempts = (item.attempts || 0) + 1;
                    item.lastError = (data && data.message) ? data.message : 'Gagal diproses server.';
                    remaining.push(item);
                }
            } catch (err) {
                item.status = 'pending';
                item.attempts = (item.attempts || 0) + 1;
                item.lastError = err && err.message ? err.message : 'Koneksi terputus saat sinkronisasi.';
                remaining.push(item);
                // Put untouched remaining items back too
                for (let j = i + 1; j < queue.length; j++) {
                    remaining.push(queue[j]);
                }
                break;
            }
        }

        isSyncing = false;
        if (syncedCount > 0) {
            lastSyncMessage = syncedCount + ' transaksi offline tersinkron.';
            if (typeof showPosToast === 'function') {
                showPosToast(lastSyncMessage, 'success');
            }
        }
        writeQueue(remaining);
        return { synced: syncedCount, remaining: remaining.length };
    }

    function removeDraft(clientTxId) {
        const next = readQueue().filter((item) => item.clientTxId !== clientTxId);
        writeQueue(next);
    }

    function ensureUiElements() {
        if (!document.getElementById('posOfflineQueueModal')) {
            const modalHtml = `
                <div class="modal fade" id="posOfflineQueueModal" tabindex="-1" aria-labelledby="posOfflineQueueModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header bg-dark text-white">
                                <h5 class="modal-title fs-6" id="posOfflineQueueModalLabel">
                                    <i class="fas fa-cloud-arrow-up me-2"></i>Antrean Transaksi Offline
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body" id="posOfflineQueueBody"></div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                                <button type="button" class="btn btn-primary btn-sm" id="btnTriggerSyncOfflineQueue">
                                    <i class="fas fa-rotate me-1"></i> Sinkronkan Sekarang
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            document.body.insertAdjacentHTML('beforeend', modalHtml);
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
        if (!body) return;
        const queue = readQueue();

        if (!queue.length) {
            body.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-circle-check text-success fs-3 mb-2 d-block"></i>Tidak ada transaksi yang tertunda.</div>';
            return;
        }

        body.innerHTML = queue.map((item) => {
            const statusBadge = item.status === 'failed'
                ? '<span class="badge bg-danger">Gagal</span>'
                : (item.status === 'syncing'
                    ? '<span class="badge bg-info text-dark">Mengirim...</span>'
                    : '<span class="badge bg-warning text-dark">Menunggu Online</span>');
            const errHtml = item.lastError
                ? `<div class="text-danger small mt-1"><i class="fas fa-triangle-exclamation me-1"></i>${escapeHtml(item.lastError)}</div>`
                : '';
            const timeStr = new Date(item.createdAt).toLocaleString('id-ID');

            return `
                <div class="border rounded-3 p-2 mb-2 bg-light">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-bold small">${escapeHtml(item.customerName)} (${item.itemCount} item)</div>
                            <div class="text-muted" style="font-size:0.75rem;">${escapeHtml(timeStr)} &bull; ${escapeHtml(String(item.method).toUpperCase())}</div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold text-primary small">Rp ${formatRp(item.total)}</div>
                            ${statusBadge}
                        </div>
                    </div>
                    ${errHtml}
                    <div class="d-flex justify-content-end gap-2 mt-2">
                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" data-remove-tx="${escapeHtml(item.clientTxId)}">
                            <i class="fas fa-trash me-1"></i>Hapus
                        </button>
                    </div>
                </div>
            `;
        }).join('');

        body.querySelectorAll('[data-remove-tx]').forEach((btn) => {
            btn.addEventListener('click', () => {
                removeDraft(btn.getAttribute('data-remove-tx'));
            });
        });
    }

    function renderQueueStatus() {
        ensureUiElements();
        const queue = readQueue();
        const pill = document.getElementById('posOfflineQueuePill');
        if (pill) {
            if (queue.length > 0) {
                const failedCount = queue.filter((q) => q.status === 'failed').length;
                pill.classList.remove('d-none', 'btn-warning', 'btn-danger', 'btn-info');
                if (isSyncing) {
                    pill.classList.add('btn-info');
                    pill.innerHTML = '<i class="fas fa-rotate fa-spin"></i> Sinkron (' + queue.length + ')';
                } else if (failedCount > 0) {
                    pill.classList.add('btn-danger');
                    pill.innerHTML = '<i class="fas fa-triangle-exclamation"></i> Antrean (' + queue.length + ')';
                } else {
                    pill.classList.add('btn-warning');
                    pill.innerHTML = '<i class="fas fa-cloud-arrow-up"></i> Antrean Offline (' + queue.length + ')';
                }
            } else {
                pill.classList.add('d-none');
            }
        }
        renderQueueModalBody();
    }

    window.addEventListener('online', () => {
        if (readQueue().length > 0) {
            setTimeout(() => syncAll(false), 1000);
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        renderQueueStatus();
        if (navigator.onLine && readQueue().length > 0) {
            setTimeout(() => syncAll(false), 1800);
        }
    });

    window.POSOfflineQueue = {
        generateClientTxId,
        enqueueFromForm,
        syncAll,
        getPendingCount: () => readQueue().length,
        openModal: () => {
            renderQueueStatus();
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('posOfflineQueueModal')).show();
            }
        }
    };
})();
