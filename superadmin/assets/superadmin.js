(function () {
    'use strict';

    const state = {
        page: 1,
        archived: 0,
        searchTimer: null,
        items: [],
        currentTenantId: 0
    };

    function csrfToken() {
        return window.SA_CSRF_TOKEN || '';
    }

    function esc(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function formatRp(num) {
        const n = Number(num || 0);
        return 'Rp ' + n.toLocaleString('id-ID', { maximumFractionDigits: 0 });
    }

    function statusBadge(status) {
        const s = String(status || '').toLowerCase();
        if (s === 'active' || s === 'grace') return `<span class="sa-badge sa-badge-active">${esc(s.toUpperCase())}</span>`;
        if (s === 'revoked') return `<span class="sa-badge sa-badge-revoked">DICABUT</span>`;
        if (s === 'expired') return `<span class="sa-badge sa-badge-expired">KEDALUWARSA</span>`;
        return `<span class="sa-badge sa-badge-suspended">${esc(s.toUpperCase())}</span>`;
    }

    function modeBadge(mode) {
        const m = String(mode || '').toLowerCase();
        return m === 'online'
            ? '<span class="sa-badge sa-badge-online">Online</span>'
            : '<span class="sa-badge sa-badge-offline">Offline</span>';
    }

    function showToast(msg, type = 'success') {
        const box = document.getElementById('saAlertContainer');
        if (!box) { alert(msg); return; }
        box.innerHTML = `<div class="alert alert-${type} alert-dismissible fade show shadow-sm" role="alert">
            ${esc(msg)}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>`;
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    async function postAction(action, data = {}) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('csrf_token', csrfToken());
        Object.keys(data).forEach(k => {
            if (data[k] !== undefined && data[k] !== null) fd.append(k, data[k]);
        });
        const res = await fetch('api_management.php', { method: 'POST', body: fd });
        return res.json();
    }

    window.saCopyKey = function (key, btn) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(key).then(() => {
                if (btn) {
                    const orig = btn.innerHTML;
                    btn.innerHTML = '<i class="fas fa-check text-success"></i>';
                    setTimeout(() => { btn.innerHTML = orig; }, 1200);
                }
            });
        } else {
            prompt('Salin License Key:', key);
        }
    };

    // =========================================================================
    // DAFTAR LISENSI (PAGINATION, SEARCH, FILTER, DESKTOP + MOBILE CARD)
    // =========================================================================
    window.saLoadLicenses = async function (page = 1) {
        state.page = page;
        const q = (document.getElementById('licSearch')?.value || '').trim();
        const status = document.getElementById('licFilterStatus')?.value || '';
        const mode = document.getElementById('licFilterMode')?.value || '';
        const planId = document.getElementById('licFilterPlan')?.value || '';
        const tenantId = document.getElementById('licFilterTenant')?.value || '';
        const perPage = document.getElementById('licPerPage')?.value || '15';

        const params = new URLSearchParams({
            action: 'list_licenses',
            page: String(page),
            per_page: perPage,
            archived: String(state.archived),
            q, status, mode, plan_id: planId, tenant_id: tenantId
        });

        try {
            const res = await fetch('api_management.php?' + params.toString());
            const json = await res.json();
            if (!json.success) {
                showToast(json.message || 'Gagal memuat lisensi', 'danger');
                return;
            }
            state.items = json.items || [];
            renderLicensesDesktop(state.items);
            renderLicensesMobile(state.items);
            renderLicensesPagination(json);
        } catch (e) {
            showToast('Gagal memuat daftar lisensi.', 'danger');
        }
    };

    window.saSwitchLicenseTab = function (archived) {
        state.archived = archived ? 1 : 0;
        document.getElementById('tabLicMain')?.classList.toggle('active', state.archived === 0);
        document.getElementById('tabLicArch')?.classList.toggle('active', state.archived === 1);
        window.saLoadLicenses(1);
    };

    function renderLicenseActions(item) {
        const isArch = Number(item.is_archived || 0) === 1;
        const canArchive = !isArch && (item.status === 'revoked' || item.status === 'expired');
        const canRevoke = item.status !== 'revoked';
        const id = Number(item.id);

        let html = `<li><a class="dropdown-item" href="licenses.php?download_poslic=${id}"><i class="fas fa-download me-2 text-primary"></i>Download .poslic</a></li>`;
        if (canRevoke) {
            html += `<li><button type="button" class="dropdown-item text-warning" onclick="saRevokeLicense(${id})"><i class="fas fa-ban me-2"></i>Cabut Lisensi</button></li>`;
        }
        if (canArchive) {
            html += `<li><button type="button" class="dropdown-item" onclick="saArchiveLicense(${id})"><i class="fas fa-archive me-2 text-secondary"></i>Arsipkan</button></li>`;
        }
        if (isArch) {
            html += `<li><button type="button" class="dropdown-item text-success" onclick="saRestoreLicense(${id})"><i class="fas fa-undo me-2"></i>Pulihkan dari Arsip</button></li>`;
        }
        html += `<li><hr class="dropdown-divider"></li>`;
        html += `<li><button type="button" class="dropdown-item text-danger" onclick="saOpenDeleteLicenseModal(${id})"><i class="fas fa-trash-alt me-2"></i>Hapus Permanen</button></li>`;
        return html;
    }

    function renderLicensesDesktop(items) {
        const tbody = document.getElementById('licDesktopBody');
        if (!tbody) return;
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data lisensi ditemukan.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(it => {
            const exp = it.license_type === 'perpetual'
                ? '<span class="text-success fw-semibold">Permanen</span>'
                : `${esc(it.starts_at || '-')} s/d ${esc(it.expires_at || '-')}`;
            const typeLabel = it.license_type === 'perpetual' ? 'Sekali Beli' : 'Berlangganan';
            return `<tr>
                <td>
                    <div class="sa-key-chip">
                        <span>${esc(it.license_key)}</span>
                        <button type="button" class="btn btn-sm p-0 border-0 text-muted" title="Salin Key" data-key="${esc(it.license_key)}" onclick="saCopyKey(this.dataset.key, this)"><i class="far fa-copy"></i></button>
                    </div>
                </td>
                <td>
                    <div class="fw-semibold">${esc(it.business_name)}</div>
                    <small class="text-muted">${esc(it.tenant_code || '')}</small>
                </td>
                <td>
                    <div>${modeBadge(it.deployment_type)} <span class="ms-1 small fw-semibold">${esc(typeLabel)}</span></div>
                    <small class="text-muted">${esc(it.plan_name || '-')} • ${it.max_devices} PC / ${it.max_stores} Toko</small>
                </td>
                <td class="small">${exp}</td>
                <td class="small fw-semibold">${formatRp(it.paid_amount)}</td>
                <td>${statusBadge(it.status)}</td>
                <td class="text-end">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                            Aksi
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">${renderLicenseActions(it)}</ul>
                    </div>
                </td>
            </tr>`;
        }).join('');
    }

    function renderLicensesMobile(items) {
        const list = document.getElementById('licMobileList');
        if (!list) return;
        if (!items.length) {
            list.innerHTML = '<div class="text-center text-muted py-4 small">Tidak ada data lisensi ditemukan.</div>';
            return;
        }
        list.innerHTML = items.map(it => {
            const exp = it.license_type === 'perpetual'
                ? 'Permanen'
                : `${esc(it.starts_at || '-')} s/d ${esc(it.expires_at || '-')}`;
            const typeLabel = it.license_type === 'perpetual' ? 'Sekali Beli' : 'Berlangganan';
            return `<div class="sa-mobile-item">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <div class="fw-bold">${esc(it.business_name)}</div>
                        <div class="mt-1">${statusBadge(it.status)} ${modeBadge(it.deployment_type)}</div>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-light border px-2 py-1" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-label="Menu Aksi">
                            <i class="fas fa-ellipsis-v"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">${renderLicenseActions(it)}</ul>
                    </div>
                </div>
                <div class="mb-2">
                    <div class="sa-key-chip w-100 justify-content-between">
                        <span>${esc(it.license_key)}</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" data-key="${esc(it.license_key)}" onclick="saCopyKey(this.dataset.key, this)"><i class="far fa-copy me-1"></i>Salin</button>
                    </div>
                </div>
                <div class="row g-1 small text-muted">
                    <div class="col-6">Jenis: <strong class="text-dark">${esc(typeLabel)}</strong></div>
                    <div class="col-6">Paket: <strong class="text-dark">${esc(it.plan_name || '-')}</strong></div>
                    <div class="col-12">Berlaku: <strong class="text-dark">${exp}</strong></div>
                    <div class="col-12">Pembayaran: <strong class="text-dark">${formatRp(it.paid_amount)}</strong></div>
                </div>
            </div>`;
        }).join('');
    }

    function renderLicensesPagination(meta) {
        const info = document.getElementById('licPaginationInfo');
        const nav = document.getElementById('licPaginationNav');
        if (info) {
            info.textContent = `Total ${meta.total} lisensi (Halaman ${meta.page} dari ${meta.total_pages})`;
        }
        if (!nav) return;
        const p = Number(meta.page || 1);
        const tp = Number(meta.total_pages || 1);
        let btns = '';
        btns += `<li class="page-item ${p <= 1 ? 'disabled' : ''}"><button class="page-link" onclick="saLoadLicenses(${p - 1})">&laquo;</button></li>`;
        const start = Math.max(1, p - 2);
        const end = Math.min(tp, p + 2);
        for (let i = start; i <= end; i++) {
            btns += `<li class="page-item ${i === p ? 'active' : ''}"><button class="page-link" onclick="saLoadLicenses(${i})">${i}</button></li>`;
        }
        btns += `<li class="page-item ${p >= tp ? 'disabled' : ''}"><button class="page-link" onclick="saLoadLicenses(${p + 1})">&raquo;</button></li>`;
        nav.innerHTML = btns;
    }

    window.saRevokeLicense = async function (id) {
        const item = state.items.find(x => Number(x.id) === Number(id));
        const key = item ? item.license_key : '#' + id;
        const reason = prompt(`Cabut lisensi ${key}?\nMasukkan alasan pencabutan:`, 'Dicabut oleh Super Admin');
        if (reason === null) return;
        const res = await postAction('revoke_license', { license_id: id, reason });
        showToast(res.message, res.success ? 'warning' : 'danger');
        if (res.success) window.saLoadLicenses(state.page);
    };

    window.saArchiveLicense = async function (id) {
        if (!confirm('Arsipkan lisensi ini? Lisensi akan disembunyikan dari daftar utama tetapi catatan tetap tersimpan.')) return;
        const res = await postAction('archive_license', { license_id: id });
        showToast(res.message, res.success ? 'success' : 'danger');
        if (res.success) window.saLoadLicenses(state.page);
    };

    window.saRestoreLicense = async function (id) {
        const res = await postAction('restore_license', { license_id: id });
        showToast(res.message, res.success ? 'success' : 'danger');
        if (res.success) window.saLoadLicenses(state.page);
    };

    window.saOpenDeleteLicenseModal = function (id) {
        const item = state.items.find(x => Number(x.id) === Number(id));
        if (!item) return;
        document.getElementById('delLicId').value = item.id;
        document.getElementById('delLicTenant').textContent = item.business_name;
        document.getElementById('delLicKey').textContent = item.license_key;
        document.getElementById('delLicType').textContent = item.license_type === 'perpetual' ? 'Perpetual (Sekali Beli)' : 'Subscription (Berlangganan)';
        document.getElementById('delLicStatus').textContent = String(item.status || '').toUpperCase();
        document.getElementById('delLicReason').value = '';
        document.getElementById('delLicConfirmText').value = '';

        const isActive = item.status === 'active' || item.status === 'grace';
        const activeWrap = document.getElementById('delLicActiveConfirmWrap');
        const activeChk = document.getElementById('delLicActiveConfirm');
        if (activeWrap && activeChk) {
            activeWrap.style.display = isActive ? 'block' : 'none';
            activeChk.checked = false;
        }
        const modal = new bootstrap.Modal(document.getElementById('deleteLicenseModal'));
        modal.show();
    };

    window.saSubmitDeleteLicense = async function (e) {
        e.preventDefault();
        const lid = document.getElementById('delLicId').value;
        const reason = document.getElementById('delLicReason').value.trim();
        const confirmText = document.getElementById('delLicConfirmText').value.trim();
        const activeWrap = document.getElementById('delLicActiveConfirmWrap');
        const activeChk = document.getElementById('delLicActiveConfirm');
        const needActive = activeWrap && activeWrap.style.display !== 'none';
        if (needActive && !activeChk.checked) {
            alert('Centang konfirmasi penghapusan lisensi aktif terlebih dahulu.');
            return;
        }
        const res = await postAction('delete_license_permanent', {
            license_id: lid,
            reason,
            confirm_text: confirmText,
            confirm_active: needActive && activeChk.checked ? '1' : '0'
        });
        if (res.success) {
            bootstrap.Modal.getInstance(document.getElementById('deleteLicenseModal'))?.hide();
            showToast(res.message, 'success');
            window.saLoadLicenses(state.page);
        } else {
            alert(res.message || 'Gagal menghapus lisensi.');
        }
    };

    // =========================================================================
    // MANAJEMEN TOKO / TENANT
    // =========================================================================
    window.saOpenTenantDetail = async function (tenantId) {
        state.currentTenantId = tenantId;
        const body = document.getElementById('tenantDetailBody');
        body.innerHTML = '<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Memuat detail toko...</div>';
        const modal = new bootstrap.Modal(document.getElementById('tenantDetailModal'));
        modal.show();

        try {
            const res = await fetch('api_management.php?action=get_tenant_detail&tenant_id=' + encodeURIComponent(tenantId));
            const json = await res.json();
            if (!json.success) {
                body.innerHTML = `<div class="alert alert-danger">${esc(json.message)}</div>`;
                return;
            }
            const t = json.tenant;
            const stores = json.stores || [];
            const sum = json.operational_summary || { total: 0, details: {} };

            const sumBadges = Object.values(sum.details || {})
                .filter(d => d.count > 0)
                .map(d => `<span class="badge bg-light text-dark border me-1 mb-1">${esc(d.label)}: <strong>${d.count}</strong></span>`)
                .join('') || '<span class="text-muted small">Belum ada transaksi / master operasional (0 data)</span>';

            const storesHtml = stores.map(s => {
                const ops = s.operational || { total: 0 };
                const isAct = Number(s.is_active) === 1;
                const isArch = Number(s.is_archived || 0) === 1;
                const stBadge = isArch
                    ? '<span class="sa-badge sa-badge-suspended">DIARSIPKAN</span>'
                    : (isAct ? '<span class="sa-badge sa-badge-active">AKTIF</span>' : '<span class="sa-badge sa-badge-revoked">NONAKTIF</span>');
                return `<div class="border rounded p-2 mb-2 bg-white">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <strong>${esc(s.store_name)}</strong> <code class="ms-1">${esc(s.store_code)}</code>
                            ${Number(s.is_pusat) === 1 ? '<span class="badge bg-info text-dark ms-1">Pusat</span>' : ''}
                            ${stBadge}
                            <div class="small text-muted mt-1">${esc(s.address || '-')} • Telp: ${esc(s.phone || '-')} • Data operasional: <strong>${ops.total}</strong></div>
                        </div>
                        <div class="d-flex flex-wrap gap-1">
                            ${!isArch ? `<button type="button" class="btn btn-sm btn-outline-${isAct ? 'warning' : 'success'}" onclick="saToggleStore(${t.id}, ${s.id}, ${isAct ? 0 : 1})">${isAct ? 'Nonaktifkan' : 'Aktifkan'}</button>` : ''}
                            ${!isArch ? `<button type="button" class="btn btn-sm btn-outline-secondary" onclick="saArchiveStore(${t.id}, ${s.id})">Arsipkan</button>`
                                      : `<button type="button" class="btn btn-sm btn-outline-success" onclick="saRestoreStore(${t.id}, ${s.id})">Pulihkan</button>`}
                            <button type="button" class="btn btn-sm btn-outline-danger" data-name="${esc(s.store_name)}" onclick="saDeleteStore(${t.id}, ${s.id}, this.dataset.name, ${ops.total})">Hapus</button>
                        </div>
                    </div>
                </div>`;
            }).join('');

            body.innerHTML = `
                <div class="mb-3 p-3 rounded bg-light border">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">${esc(t.business_name)} <code class="ms-1">${esc(t.tenant_code)}</code></h6>
                            <small class="text-muted">Owner: ${esc(t.owner_name || '-')} • Telp: ${esc(t.phone || '-')} • Terdaftar: ${esc(t.created_at || '-')}</small>
                        </div>
                        <div>${modeBadge(t.deployment_mode)} ${statusBadge(t.status)}</div>
                    </div>
                    <div class="mt-2 pt-2 border-top">
                        <div class="small fw-semibold mb-1">Ringkasan Data Terkait (Total: ${sum.total}):</div>
                        <div>${sumBadges}</div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold mb-0">Daftar Cabang / Toko (${stores.length})</h6>
                    <button type="button" class="btn btn-sm btn-sa-primary" onclick="document.getElementById('addStoreInlineBox').classList.toggle('d-none')">
                        <i class="fas fa-plus me-1"></i>Tambah Cabang
                    </button>
                </div>

                <form id="addStoreInlineBox" class="d-none border rounded p-3 mb-3 bg-light" onsubmit="saSubmitAddStore(event, ${t.id})">
                    <div class="row g-2">
                        <div class="col-md-5"><input type="text" id="newBranchName" class="form-control form-control-sm" placeholder="Nama Cabang Baru *" required></div>
                        <div class="col-md-3"><input type="text" id="newBranchCode" class="form-control form-control-sm" placeholder="Kode (CAB02) *" required></div>
                        <div class="col-md-4"><input type="text" id="newBranchPhone" class="form-control form-control-sm" placeholder="No. Telp"></div>
                        <div class="col-12"><input type="text" id="newBranchAddress" class="form-control form-control-sm" placeholder="Alamat cabang"></div>
                        <div class="col-12 text-end"><button type="submit" class="btn btn-sm btn-success">Simpan Cabang (Master Kosong)</button></div>
                    </div>
                </form>

                <div>${storesHtml || '<div class="text-muted small">Belum ada cabang.</div>'}</div>
            `;
        } catch (e) {
            body.innerHTML = '<div class="alert alert-danger">Gagal memuat detail tenant.</div>';
        }
    };

    window.saSubmitAddStore = async function (e, tenantId) {
        e.preventDefault();
        const res = await postAction('add_store', {
            tenant_id: tenantId,
            store_name: document.getElementById('newBranchName').value.trim(),
            store_code: document.getElementById('newBranchCode').value.trim(),
            phone: document.getElementById('newBranchPhone').value.trim(),
            address: document.getElementById('newBranchAddress').value.trim()
        });
        if (res.success) {
            showToast(res.message, 'success');
            window.saOpenTenantDetail(tenantId);
        } else {
            alert(res.message);
        }
    };

    window.saToggleStore = async function (tid, sid, isActive) {
        const res = await postAction('toggle_store_status', { tenant_id: tid, store_id: sid, is_active: isActive });
        if (res.success) window.saOpenTenantDetail(tid);
        else alert(res.message);
    };

    window.saArchiveStore = async function (tid, sid) {
        if (!confirm('Arsipkan cabang ini?')) return;
        const res = await postAction('archive_store', { tenant_id: tid, store_id: sid });
        if (res.success) window.saOpenTenantDetail(tid);
        else alert(res.message);
    };

    window.saRestoreStore = async function (tid, sid) {
        const res = await postAction('restore_store', { tenant_id: tid, store_id: sid });
        if (res.success) window.saOpenTenantDetail(tid);
        else alert(res.message);
    };

    window.saDeleteStore = async function (tid, sid, name, opsTotal) {
        if (Number(opsTotal) > 0) {
            alert(`Cabang "${name}" tidak dapat dihapus permanen karena masih memiliki ${opsTotal} data operasional/transaksi. Gunakan Nonaktifkan atau Arsipkan.`);
            return;
        }
        if (!confirm(`Hapus permanen cabang "${name}"? Cabang lain dan tenant tetap dipertahankan.`)) return;
        const res = await postAction('delete_store_permanent', { tenant_id: tid, store_id: sid });
        if (res.success) {
            showToast(res.message, 'success');
            window.saOpenTenantDetail(tid);
        } else {
            alert(res.message);
        }
    };

    window.saArchiveTenant = async function (tid, name) {
        if (!confirm(`Arsipkan toko/tenant "${name}"? Statusnya akan dinonaktifkan dan dipindahkan ke arsip.`)) return;
        const res = await postAction('archive_tenant', { tenant_id: tid });
        if (res.success) location.reload();
        else alert(res.message);
    };

    window.saRestoreTenant = async function (tid) {
        const res = await postAction('restore_tenant', { tenant_id: tid });
        if (res.success) location.reload();
        else alert(res.message);
    };

    window.saDeleteTenantPermanent = async function (tid, name) {
        const conf = prompt(`PERINGATAN: Penghapusan permanen hanya diizinkan jika tenant "${name}" tidak memiliki transaksi/data operasional.\nKetik HAPUS TOKO untuk melanjutkan:`);
        if (conf === null) return;
        const res = await postAction('delete_tenant_permanent', { tenant_id: tid, confirm_text: conf.trim() });
        if (res.success) location.reload();
        else alert(res.message);
    };

    window.saFilterTenantsTable = function () {
        const q = (document.getElementById('tenantSearchInput')?.value || '').toLowerCase().trim();
        document.querySelectorAll('.sa-tenant-row').forEach(el => {
            const hay = (el.getAttribute('data-search') || '').toLowerCase();
            el.style.display = (!q || hay.includes(q)) ? '' : 'none';
        });
    };

    document.addEventListener('DOMContentLoaded', function () {
        const searchEl = document.getElementById('licSearch');
        if (searchEl) {
            searchEl.addEventListener('input', () => {
                clearTimeout(state.searchTimer);
                state.searchTimer = setTimeout(() => window.saLoadLicenses(1), 280);
            });
        }
        ['licFilterStatus', 'licFilterMode', 'licFilterPlan', 'licFilterTenant', 'licPerPage'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', () => window.saLoadLicenses(1));
        });
        if (document.getElementById('licDesktopBody')) {
            window.saLoadLicenses(1);
        }
    });
})();
