/**
 * Shared Admin Cancel Transaction Modal & Audit History Viewer
 */
(function (global) {
    'use strict';
    if (global.POSCancelTx) return;

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function ensureModals() {
        if (!document.getElementById('posCancelTxModal')) {
            document.body.insertAdjacentHTML('beforeend', `
                <div class="modal fade" id="posCancelTxModal" tabindex="-1" aria-hidden="true" style="z-index: 1090;">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header bg-danger text-white">
                                <h5 class="modal-title fs-6" id="posCancelTxTitle">
                                    <i class="fas fa-ban me-2"></i>Batalkan Transaksi (Admin)
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body">
                                <div class="alert alert-warning small py-2 mb-3" id="posCancelTxNotice"></div>
                                <div class="mb-2">
                                    <label class="form-label fw-semibold small" for="posCancelTxReason">Alasan Pembatalan <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="posCancelTxReason" rows="3" placeholder="Tuliskan alasan pembatalan secara jelas (minimal 3 karakter)..." required></textarea>
                                </div>
                                <div class="text-danger small d-none" id="posCancelTxError"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                                <button type="button" class="btn btn-danger btn-sm fw-bold" id="posCancelTxSubmitBtn">
                                    <i class="fas fa-check me-1"></i>Ya, Batalkan Transaksi
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `);
        }

        if (!document.getElementById('posCancelHistoryModal')) {
            document.body.insertAdjacentHTML('beforeend', `
                <div class="modal fade" id="posCancelHistoryModal" tabindex="-1" aria-hidden="true" style="z-index: 1085;">
                    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header bg-dark text-white">
                                <h5 class="modal-title fs-6">
                                    <i class="fas fa-history me-2"></i>Riwayat Pembatalan Transaksi
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body" id="posCancelHistoryBody">
                                <div class="text-center py-4 text-muted small">Memuat riwayat...</div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                            </div>
                        </div>
                    </div>
                </div>
            `);
        }
    }

    function promptCancel(options) {
        ensureModals();
        const role = String(global.POS_CURRENT_ROLE || '').toLowerCase();
        if (role !== 'admin') {
            alert('Hanya Admin yang dapat membatalkan transaksi.');
            return;
        }

        const modalEl = document.getElementById('posCancelTxModal');
        const titleEl = document.getElementById('posCancelTxTitle');
        const noticeEl = document.getElementById('posCancelTxNotice');
        const reasonEl = document.getElementById('posCancelTxReason');
        const errEl = document.getElementById('posCancelTxError');
        const submitBtn = document.getElementById('posCancelTxSubmitBtn');

        titleEl.innerHTML = '<i class="fas fa-ban me-2"></i>' + escapeHtml(options.title || 'Batalkan Transaksi (Admin)');
        noticeEl.innerHTML = 'Yakin membatalkan <strong>' + escapeHtml(options.docLabel || 'transaksi ini') + '</strong>? Stok, piutang, dan laporan terkait akan dibalikkan secara otomatis.';
        reasonEl.value = '';
        errEl.classList.add('d-none');
        errEl.textContent = '';

        const freshBtn = submitBtn.cloneNode(true);
        submitBtn.parentNode.replaceChild(freshBtn, submitBtn);

        freshBtn.addEventListener('click', async function () {
            const reason = String(reasonEl.value || '').trim();
            if (reason.length < 3) {
                errEl.textContent = 'Alasan pembatalan wajib diisi minimal 3 karakter.';
                errEl.classList.remove('d-none');
                reasonEl.focus();
                return;
            }
            errEl.classList.add('d-none');
            const origHtml = freshBtn.innerHTML;
            freshBtn.disabled = true;
            freshBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Memproses...';

            try {
                const payload = Object.assign({}, options.payload || {}, { cancel_reason: reason });
                const resp = await fetch(options.endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const rawText = await resp.text();
                let data = null;
                try {
                    data = rawText ? JSON.parse(rawText) : null;
                } catch (e) {
                    throw new Error('Respon server tidak valid (HTTP ' + resp.status + ').');
                }
                if (!resp.ok || !data || !data.success) {
                    throw new Error((data && data.message) || ('HTTP ' + resp.status));
                }
                const bsModal = bootstrap.Modal.getInstance(modalEl);
                if (bsModal) bsModal.hide();
                alert(data.message || 'Transaksi berhasil dibatalkan.');
                if (typeof options.onSuccess === 'function') {
                    options.onSuccess(data);
                } else {
                    window.location.reload();
                }
            } catch (err) {
                errEl.textContent = err.message || 'Gagal membatalkan transaksi.';
                errEl.classList.remove('d-none');
            } finally {
                freshBtn.disabled = false;
                freshBtn.innerHTML = origHtml;
            }
        });

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        setTimeout(() => reasonEl.focus(), 250);
    }

    async function openHistoryModal(typeFilter) {
        ensureModals();
        const modalEl = document.getElementById('posCancelHistoryModal');
        const bodyEl = document.getElementById('posCancelHistoryBody');
        bodyEl.innerHTML = '<div class="text-center py-4 text-muted small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat riwayat pembatalan...</div>';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        try {
            const basePath = (typeof global.POS_BASE_PATH === 'string') ? global.POS_BASE_PATH.replace(/\/$/, '') : '/pos';
            const url = basePath + '/modules/reports/get_cancellations_api.php' + (typeFilter ? ('?type=' + encodeURIComponent(typeFilter)) : '');
            const resp = await fetch(url, { cache: 'no-store' });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                throw new Error((data && data.message) || 'Gagal memuat riwayat');
            }
            const items = data.items || [];
            if (!items.length) {
                bodyEl.innerHTML = '<div class="text-center py-4 text-muted small">Belum ada transaksi yang dibatalkan.</div>';
                return;
            }
            bodyEl.innerHTML = items.map(it => {
                const nominal = Math.round(Number(it.total_amount) || 0).toLocaleString('id-ID');
                return `
                    <div class="border rounded-3 p-2 mb-2 bg-light">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <span class="badge bg-danger text-uppercase me-1">${escapeHtml(it.transaction_type)}</span>
                                <strong>${escapeHtml(it.document_ref)}</strong>
                            </div>
                            <strong class="text-danger">Rp ${nominal}</strong>
                        </div>
                        <div class="small text-dark mt-1"><strong>Alasan:</strong> ${escapeHtml(it.cancel_reason)}</div>
                        ${it.reversal_summary ? `<div class="small text-muted mt-1"><i class="fas fa-undo me-1"></i>${escapeHtml(it.reversal_summary)}</div>` : ''}
                        <div class="text-muted mt-1" style="font-size:11.5px;">
                            Dibatalkan oleh <strong>${escapeHtml(it.cancelled_by_name)}</strong> pada ${escapeHtml(new Date(it.cancelled_at).toLocaleString('id-ID'))}
                        </div>
                    </div>
                `;
            }).join('');
        } catch (err) {
            bodyEl.innerHTML = '<div class="alert alert-danger small mb-0">' + escapeHtml(err.message || 'Gagal memuat riwayat pembatalan.') + '</div>';
        }
    }

    global.POSCancelTx = {
        prompt: promptCancel,
        openHistoryModal: openHistoryModal
    };
})(window);
