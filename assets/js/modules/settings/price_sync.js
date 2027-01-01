/**
 * Sinkronisasi Harga Antar Toko (Manual & Otomatis)
 */
(function () {
    'use strict';

    const BOOT = window.PRICE_SYNC_BOOT || { csrfToken: '', tablesReady: false, activeStoreId: 0, stores: [] };
    const API_URL = 'price_sync_api.php';

    const manualSelectedIds = new Set();
    const autoSelectedIds = new Set();
    const manualCategoryIds = new Set();
    const autoCategoryIds = new Set();
    let manualPage = 1;
    let manualTimer = null;
    let autoTimer = null;

    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
    const fmtRp = (v) => (v === null || v === undefined || v === '') ? '-' : ('Rp ' + Math.round(Number(v) || 0).toLocaleString('id-ID'));

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return BOOT.csrfToken || window.CSRF_TOKEN || (meta ? meta.getAttribute('content') : '') || '';
    }

    function postApi(fd) {
        const tok = getCsrfToken();
        if (!fd.has('csrf_token')) fd.append('csrf_token', tok);
        return fetch(API_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': tok },
            body: fd
        }).then((r) => r.json());
    }

    function popup(msg, tone) {
        if (typeof showAlertDialog === 'function') return showAlertDialog(msg, { tone: tone || 'info' });
        alert(msg);
        return Promise.resolve(true);
    }

    function renderTargetChips(containerId, sourceStoreId, clsName) {
        const wrap = document.getElementById(containerId);
        if (!wrap) return;
        const srcId = parseInt(sourceStoreId, 10) || 0;
        const targets = (BOOT.stores || []).filter((s) => parseInt(s.id, 10) !== srcId);
        if (targets.length === 0) {
            wrap.innerHTML = '<div class="text-muted small">Tidak ada toko cabang/tujuan lain yang aktif.</div>';
            return;
        }
        wrap.innerHTML = targets.map((s) => `
            <label class="ps-store-chip">
                <input type="checkbox" class="form-check-input mt-0 ${clsName}" value="${esc(s.id)}">
                <span>${esc(s.store_name)}${s.is_pusat ? ' (PUSAT)' : ''}</span>
            </label>
        `).join('');
    }

    function loadProducts(opts) {
        const listEl = document.getElementById(opts.listId);
        if (!listEl) return;
        const q = (document.getElementById(opts.searchId)?.value || '').trim();
        const srcId = parseInt(document.getElementById(opts.sourceId)?.value || '0', 10) || 0;
        const page = opts.page || 1;

        listEl.innerHTML = '<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i>Memuat produk...</div>';
        const params = new URLSearchParams({
            action: 'search_products',
            source_store_id: String(srcId),
            q: q,
            page: String(page),
            limit: '20'
        });

        fetch(API_URL + '?' + params.toString(), { cache: 'no-store' })
            .then((r) => r.json())
            .then((res) => {
                if (!res || !res.success) {
                    listEl.innerHTML = `<div class="text-center text-danger small py-3">${esc((res && res.message) || 'Gagal memuat produk')}</div>`;
                    return;
                }
                const items = Array.isArray(res.items) ? res.items : [];
                if (items.length === 0) {
                    listEl.innerHTML = '<div class="text-center text-muted small py-3">Produk tidak ditemukan.</div>';
                } else {
                    listEl.innerHTML = items.map((p) => {
                        const pid = parseInt(p.id, 10);
                        const checked = opts.selectedSet.has(pid) ? 'checked' : '';
                        return `
                            <label class="ps-prod-row">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <input type="checkbox" class="form-check-input flex-shrink-0 ${opts.chkClass}" value="${pid}" ${checked}>
                                    <div class="text-truncate">
                                        <div class="fw-semibold small text-truncate">${esc(p.nama)}</div>
                                        <div class="text-muted" style="font-size:11px;">${esc(p.kode || p.kode_bar || '-')} &bull; Modal ${fmtRp(p.harga_beli)} &bull; Jual ${fmtRp(p.harga_jual)}</div>
                                    </div>
                                </div>
                            </label>
                        `;
                    }).join('');
                }
                if (opts.pageInfoId) {
                    const infoEl = document.getElementById(opts.pageInfoId);
                    if (infoEl) infoEl.textContent = `Hal ${res.page || 1} (${res.total || 0} produk)`;
                }
                if (opts.prevBtnId) {
                    const prevBtn = document.getElementById(opts.prevBtnId);
                    if (prevBtn) prevBtn.disabled = (page <= 1);
                }
                if (opts.nextBtnId) {
                    const nextBtn = document.getElementById(opts.nextBtnId);
                    if (nextBtn) nextBtn.disabled = !res.has_more;
                }
            })
            .catch(() => {
                listEl.innerHTML = '<div class="text-center text-danger small py-3">Gagal menghubungi server.</div>';
            });
    }

    function updateSelectedCount(setObj, countId) {
        const el = document.getElementById(countId);
        if (el) el.textContent = String(setObj.size);
    }

    function loadCategories(opts) {
        const listEl = document.getElementById(opts.listId);
        if (!listEl) return;
        const srcId = parseInt(document.getElementById(opts.sourceId)?.value || '0', 10) || 0;
        listEl.innerHTML = '<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i>Memuat kategori...</div>';

        fetch(API_URL + '?action=list_categories&source_store_id=' + encodeURIComponent(srcId), { cache: 'no-store' })
            .then((r) => r.json())
            .then((res) => {
                if (!res || !res.success) {
                    listEl.innerHTML = `<div class="text-center text-danger small py-3">${esc((res && res.message) || 'Gagal memuat kategori')}</div>`;
                    return;
                }
                const cats = Array.isArray(res.categories) ? res.categories : [];
                if (cats.length === 0) {
                    listEl.innerHTML = '<div class="text-center text-muted small py-3">Belum ada kategori pada toko ini.</div>';
                    return;
                }
                listEl.innerHTML = cats.map((c) => {
                    const cid = parseInt(c.id, 10);
                    const checked = opts.selectedSet.has(cid) ? 'checked' : '';
                    return `
                        <label class="ps-prod-row">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <input type="checkbox" class="form-check-input flex-shrink-0 ${opts.chkClass}" value="${cid}" ${checked}>
                                <span class="fw-semibold small text-truncate">${esc(c.nama)}</span>
                            </div>
                            <span class="badge bg-light text-dark border">${esc(c.product_count || 0)} produk</span>
                        </label>
                    `;
                }).join('');
            })
            .catch(() => {
                listEl.innerHTML = '<div class="text-center text-danger small py-3">Gagal menghubungi server.</div>';
            });
    }

    function getCheckedValues(clsName) {
        return Array.from(document.querySelectorAll('.' + clsName + ':checked')).map((el) => el.value);
    }

    function statusBadge(st, label) {
        const map = {
            will_update: 'bg-primary',
            updated: 'bg-success',
            unchanged: 'bg-secondary',
            not_found: 'bg-danger',
            unit_mismatch: 'bg-warning text-dark',
            conflict: 'bg-warning text-dark',
            failed: 'bg-danger'
        };
        return `<span class="badge ${map[st] || 'bg-secondary'}">${esc(label || st)}</span>`;
    }

    function runManualPreview() {
        const srcStoreId = document.getElementById('manualSourceStore')?.value || '';
        const targets = getCheckedValues('manual-target-chk').map(Number);
        const priceTypes = getCheckedValues('manual-price-type');
        const scope = document.getElementById('manualProductScope')?.value || 'category';
        const categoryIds = Array.from(manualCategoryIds);
        const productIds = Array.from(manualSelectedIds);

        if (targets.length === 0) return popup('Pilih minimal satu toko tujuan.', 'warning');
        if (priceTypes.length === 0) return popup('Pilih minimal satu jenis harga.', 'warning');
        if (scope === 'category' && categoryIds.length === 0) return popup('Pilih minimal satu kategori produk.', 'warning');
        if (scope === 'selected' && productIds.length === 0) return popup('Pilih minimal satu produk.', 'warning');

        const tbody = document.getElementById('manualPreviewTbody');
        const execBtn = document.getElementById('btnExecuteManualSync');
        if (execBtn) execBtn.disabled = true;
        if (tbody) tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Menghitung perbandingan harga...</td></tr>';

        const fd = new FormData();
        fd.append('action', 'preview_manual');
        fd.append('source_store_id', srcStoreId);
        fd.append('target_store_ids', JSON.stringify(targets));
        fd.append('product_scope', scope);
        fd.append('category_ids', JSON.stringify(categoryIds));
        fd.append('product_ids', JSON.stringify(productIds));
        fd.append('price_types', JSON.stringify(priceTypes));

        postApi(fd)
            .then((res) => {
                if (!res || !res.success) {
                    if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center text-danger py-4">${esc((res && res.message) || 'Gagal pratinjau')}</td></tr>`;
                    return;
                }
                const rows = Array.isArray(res.rows) ? res.rows : [];
                if (rows.length === 0) {
                    if (tbody) tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data untuk dipratinjau.</td></tr>';
                    return;
                }
                const hasUpdatable = rows.some((r) => r.status === 'will_update');
                if (execBtn) execBtn.disabled = !hasUpdatable;
                if (tbody) {
                    let html = rows.map((r) => `
                        <tr>
                            <td class="small">${esc(r.target_store_name)}</td>
                            <td>
                                <div class="fw-semibold small">${esc(r.produk_nama)}</div>
                                <div class="text-muted" style="font-size:11px;">${esc(r.kode)}</div>
                            </td>
                            <td class="small">${esc(r.kategori_nama || '-')}</td>
                            <td class="small">${esc(r.price_label)}</td>
                            <td class="text-end small">${fmtRp(r.old_value)}</td>
                            <td class="text-end small fw-bold text-primary">${fmtRp(r.new_value)}</td>
                            <td>${statusBadge(r.status, r.status_label)}</td>
                        </tr>
                    `).join('');
                    if (res.preview_truncated) {
                        html += `<tr><td colspan="7" class="text-center small text-info bg-light py-2">Menampilkan pratinjau 150 produk pertama dari total ${esc(res.total_products)} produk. Saat konfirmasi, seluruh ${esc(res.total_products)} produk akan diproses.</td></tr>`;
                    }
                    tbody.innerHTML = html;
                }
            })
            .catch(() => {
                if (tbody) tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger py-4">Terjadi kesalahan jaringan.</td></tr>';
            });
    }

    function executeManualSync() {
        const srcStoreId = document.getElementById('manualSourceStore')?.value || '';
        const targets = getCheckedValues('manual-target-chk').map(Number);
        const priceTypes = getCheckedValues('manual-price-type');
        const scope = document.getElementById('manualProductScope')?.value || 'category';
        const categoryIds = Array.from(manualCategoryIds);
        const productIds = Array.from(manualSelectedIds);

        const scopeLabel = scope === 'all' ? 'semua produk' : (scope === 'category' ? `${categoryIds.length} kategori` : `${productIds.length} produk`);
        const ask = (typeof showConfirmDialog === 'function')
            ? showConfirmDialog(`Terapkan sinkronisasi harga (${scopeLabel}) ke ${targets.length} toko tujuan?`, {
                title: 'Konfirmasi Sinkronisasi Harga',
                confirmText: 'Ya, Sinkronkan Sekarang',
                tone: 'primary'
            })
            : Promise.resolve(confirm(`Terapkan sinkronisasi harga ke ${targets.length} toko tujuan?`));

        ask.then((ok) => {
            if (!ok) return;
            const execBtn = document.getElementById('btnExecuteManualSync');
            if (execBtn) execBtn.disabled = true;

            const fd = new FormData();
            fd.append('action', 'execute_manual');
            fd.append('source_store_id', srcStoreId);
            fd.append('target_store_ids', JSON.stringify(targets));
            fd.append('product_scope', scope);
            fd.append('category_ids', JSON.stringify(categoryIds));
            fd.append('product_ids', JSON.stringify(productIds));
            fd.append('price_types', JSON.stringify(priceTypes));

            postApi(fd)
                .then((res) => {
                    if (!res || !res.success) {
                        popup((res && res.message) || 'Gagal menjalankan sinkronisasi.', 'error');
                        if (execBtn) execBtn.disabled = false;
                        return;
                    }
                    const batches = Array.isArray(res.batches) ? res.batches : [];
                    const summary = batches.map((b) => `${b.target_store_name}: ${b.updated || 0} diperbarui, ${b.unchanged || 0} sama, ${b.skipped || 0} dilewati`).join('\n');
                    popup('Sinkronisasi selesai!\n' + summary, 'success').then(() => runManualPreview());
                })
                .catch(() => {
                    popup('Terjadi kesalahan saat mengeksekusi sinkronisasi.', 'error');
                    if (execBtn) execBtn.disabled = false;
                });
        });
    }

    function loadAutoRules() {
        const wrap = document.getElementById('autoRulesListWrap');
        if (!wrap) return;
        fetch(API_URL + '?action=list_rules', { cache: 'no-store' })
            .then((r) => r.json())
            .then((res) => {
                if (!res || !res.success) {
                    wrap.innerHTML = `<div class="text-danger small py-3">${esc((res && res.message) || 'Gagal memuat aturan')}</div>`;
                    return;
                }
                const rules = Array.isArray(res.rules) ? res.rules : [];
                if (rules.length === 0) {
                    wrap.innerHTML = '<div class="text-center text-muted small py-4">Belum ada aturan sinkronisasi otomatis.</div>';
                    return;
                }
                wrap.innerHTML = rules.map((r) => {
                    const types = [];
                    if (Number(r.sync_modal) === 1) types.push('Modal');
                    if (Number(r.sync_jual) === 1) types.push('Jual');
                    if (Number(r.sync_grosir) === 1) types.push('Grosir');
                    if (Number(r.sync_multisatuan) === 1) types.push('Multisatuan');
                    if (Number(r.sync_promo) === 1) types.push('Promo');
                    const isAct = Number(r.is_active) === 1;
                    return `
                        <div class="border rounded-3 p-3 mb-2 ${isAct ? 'bg-white' : 'bg-light'}">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-bold">${esc(r.rule_name)} <span class="badge ${isAct ? 'bg-success' : 'bg-secondary'} ms-1">${isAct ? 'Aktif' : 'Dijeda'}</span></div>
                                    <div class="small text-muted mt-1">
                                        <strong>${esc(r.source_store_name)}</strong> &rarr; ${esc((r.target_store_names || []).join(', '))}
                                    </div>
                                    <div class="small text-muted">
                                        Harga: ${esc(types.join(', '))} &bull; Cakupan: ${r.product_scope === 'all' ? 'Semua Produk' : (r.product_scope === 'category' ? ('Kategori: ' + ((r.category_names && r.category_names.length) ? r.category_names.join(', ') : '-')) : (r.product_count + ' Produk Terpilih'))}
                                    </div>
                                </div>
                                <div class="d-flex gap-1">
                                    <button type="button" class="btn btn-sm ${isAct ? 'btn-outline-warning' : 'btn-outline-success'}" onclick="window.togglePriceSyncRule(${r.id}, ${isAct ? 0 : 1})">
                                        <i class="fas ${isAct ? 'fa-pause' : 'fa-play'} me-1"></i>${isAct ? 'Jeda' : 'Aktifkan'}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="window.deletePriceSyncRule(${r.id})">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            });
    }

    function saveAutoRule() {
        const ruleName = (document.getElementById('autoRuleName')?.value || '').trim();
        const srcStoreId = document.getElementById('autoSourceStore')?.value || '';
        const targets = getCheckedValues('auto-target-chk').map(Number);
        const priceTypes = getCheckedValues('auto-price-type');
        const scope = document.getElementById('autoProductScope')?.value || 'category';
        const categoryIds = Array.from(autoCategoryIds);
        const productIds = Array.from(autoSelectedIds);

        if (!ruleName) return popup('Nama aturan wajib diisi.', 'warning');
        if (targets.length === 0) return popup('Pilih minimal satu toko tujuan.', 'warning');
        if (priceTypes.length === 0) return popup('Pilih minimal satu jenis harga.', 'warning');
        if (scope === 'category' && categoryIds.length === 0) return popup('Pilih minimal satu kategori.', 'warning');
        if (scope === 'selected' && productIds.length === 0) return popup('Pilih minimal satu produk.', 'warning');

        const fd = new FormData();
        fd.append('action', 'save_rule');
        fd.append('rule_name', ruleName);
        fd.append('source_store_id', srcStoreId);
        fd.append('target_store_ids', JSON.stringify(targets));
        fd.append('price_types', JSON.stringify(priceTypes));
        fd.append('product_scope', scope);
        fd.append('category_ids', JSON.stringify(categoryIds));
        fd.append('product_ids', JSON.stringify(productIds));

        postApi(fd)
            .then((res) => {
                if (!res || !res.success) return popup((res && res.message) || 'Gagal menyimpan aturan.', 'error');
                document.getElementById('autoRuleName').value = '';
                autoSelectedIds.clear();
                autoCategoryIds.clear();
                updateSelectedCount(autoSelectedIds, 'autoSelectedCount');
                updateSelectedCount(autoCategoryIds, 'autoCatCount');
                loadAutoRules();
                popup(res.message, 'success');
            });
    }

    window.togglePriceSyncRule = function (ruleId, nextState) {
        const fd = new FormData();
        fd.append('action', 'toggle_rule');
        fd.append('rule_id', String(ruleId));
        fd.append('is_active', String(nextState));
        postApi(fd)
            .then((res) => {
                if (res && res.success) loadAutoRules();
                else popup((res && res.message) || 'Gagal mengubah status aturan.', 'error');
            });
    };

    window.deletePriceSyncRule = function (ruleId) {
        const ask = (typeof showConfirmDialog === 'function')
            ? showConfirmDialog('Hapus aturan sinkronisasi otomatis ini? Riwayat sinkronisasi sebelumnya tetap tersimpan.', { title: 'Hapus Aturan', tone: 'danger', confirmText: 'Hapus' })
            : Promise.resolve(confirm('Hapus aturan ini?'));
        ask.then((ok) => {
            if (!ok) return;
            const fd = new FormData();
            fd.append('action', 'delete_rule');
            fd.append('rule_id', String(ruleId));
            postApi(fd)
                .then((res) => {
                    if (res && res.success) loadAutoRules();
                    else popup((res && res.message) || 'Gagal menghapus aturan.', 'error');
                });
        });
    };

    function loadConflicts() {
        const wrap = document.getElementById('conflictsListWrap');
        const badge = document.getElementById('conflictCountBadge');
        if (!wrap) return;
        fetch(API_URL + '?action=list_conflicts', { cache: 'no-store' })
            .then((r) => r.json())
            .then((res) => {
                if (!res || !res.success) return;
                const list = Array.isArray(res.conflicts) ? res.conflicts : [];
                if (badge) {
                    badge.textContent = String(list.length);
                    badge.style.display = list.length > 0 ? 'inline-block' : 'none';
                }
                if (list.length === 0) {
                    wrap.innerHTML = '<div class="text-center text-muted small py-4">Tidak ada konflik harga pending.</div>';
                    return;
                }
                wrap.innerHTML = list.map((c) => `
                    <div class="border border-warning rounded-3 p-3 mb-2 bg-light">
                        <div class="fw-bold">${esc(c.produk_nama)} <span class="badge bg-warning text-dark">${esc(c.price_type)}</span></div>
                        <div class="small text-muted mt-1">
                            Sumber: <strong>${esc(c.source_store_name)}</strong> (${fmtRp(c.source_new_value)}) vs Tujuan: <strong>${esc(c.target_store_name)}</strong> (${fmtRp(c.target_current_value)})
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <button type="button" class="btn btn-sm btn-primary" onclick="window.resolvePriceConflict(${c.id}, 'resolved_source')">Gunakan Harga Sumber (${fmtRp(c.source_new_value)})</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.resolvePriceConflict(${c.id}, 'resolved_target')">Pertahankan Harga Tujuan (${fmtRp(c.target_current_value)})</button>
                        </div>
                    </div>
                `).join('');
            });
    }

    window.resolvePriceConflict = function (conflictId, resolution) {
        const fd = new FormData();
        fd.append('action', 'resolve_conflict');
        fd.append('conflict_id', String(conflictId));
        fd.append('resolution', resolution);
        postApi(fd)
            .then((res) => {
                if (res && res.success) {
                    popup(res.message, 'success');
                    loadConflicts();
                } else {
                    popup((res && res.message) || 'Gagal menyelesaikan konflik.', 'error');
                }
            });
    };

    function loadHistory() {
        const tbody = document.getElementById('historyBatchesTbody');
        if (!tbody) return;
        const params = new URLSearchParams({
            action: 'list_history',
            store_id: document.getElementById('histFilterStore')?.value || '0',
            method: document.getElementById('histFilterMethod')?.value || '',
            status: document.getElementById('histFilterStatus')?.value || '',
            date: document.getElementById('histFilterDate')?.value || '',
            q: (document.getElementById('histFilterProduct')?.value || '').trim()
        });
        tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Memuat riwayat...</td></tr>';
        fetch(API_URL + '?' + params.toString(), { cache: 'no-store' })
            .then((r) => r.json())
            .then((res) => {
                if (!res || !res.success) {
                    tbody.innerHTML = `<tr><td colspan="9" class="text-center text-danger py-4">${esc((res && res.message) || 'Gagal memuat riwayat')}</td></tr>`;
                    return;
                }
                const list = Array.isArray(res.batches) ? res.batches : [];
                if (list.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">Belum ada riwayat sinkronisasi.</td></tr>';
                    return;
                }
                tbody.innerHTML = list.map((b) => `
                    <tr>
                        <td class="small fw-semibold">${esc(b.sync_no)}</td>
                        <td class="small">${esc(b.created_at)}</td>
                        <td class="small">${esc(b.source_store_name)} &rarr; ${esc(b.target_store_name)}</td>
                        <td class="small">${esc(b.category_summary || '-')}</td>
                        <td><span class="badge ${b.method === 'auto' ? 'bg-info text-dark' : 'bg-secondary'}">${b.method === 'auto' ? 'Otomatis' : 'Manual'}</span></td>
                        <td class="small">${esc(b.executed_by_name || '-')}</td>
                        <td class="small">${b.success_count} update / ${b.unchanged_count} sama / ${b.skipped_count} skip</td>
                        <td>${statusBadge(b.status, b.status)}</td>
                        <td><button type="button" class="btn btn-sm btn-outline-primary" onclick="window.viewPriceSyncBatch(${b.id})"><i class="fas fa-eye"></i></button></td>
                    </tr>
                `).join('');
            });
    }

    window.viewPriceSyncBatch = function (batchId) {
        const body = document.getElementById('batchDetailBody');
        const modalEl = document.getElementById('batchDetailModal');
        if (!body || !modalEl) return;
        body.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Memuat detail...</div>';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        fetch(API_URL + '?action=get_batch_detail&batch_id=' + encodeURIComponent(batchId), { cache: 'no-store' })
            .then((r) => r.json())
            .then((res) => {
                if (!res || !res.success || !res.batch) {
                    body.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat detail batch.</div>';
                    return;
                }
                const items = Array.isArray(res.items) ? res.items : [];
                body.innerHTML = `
                    <div class="small mb-2"><strong>${esc(res.batch.sync_no)}</strong> &bull; ${esc(res.batch.source_store_name)} &rarr; ${esc(res.batch.target_store_name)}</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="table-light">
                                <tr><th>Produk</th><th>Jenis</th><th>Satuan</th><th class="text-end">Lama</th><th class="text-end">Baru</th><th>Status</th><th>Keterangan</th></tr>
                            </thead>
                            <tbody>
                                ${items.map((it) => `
                                    <tr>
                                        <td class="small">${esc(it.produk_nama)}</td>
                                        <td class="small">${esc(it.price_type)}</td>
                                        <td class="small">${esc(it.satuan_nama || '-')}</td>
                                        <td class="text-end small">${fmtRp(it.old_value)}</td>
                                        <td class="text-end small fw-bold">${fmtRp(it.new_value)}</td>
                                        <td>${statusBadge(it.status, it.status)}</td>
                                        <td class="small text-muted">${esc(it.message || '')}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                `;
            });
    };

    document.addEventListener('DOMContentLoaded', function () {
        // Sinkronkan CSRF token terbaru dari session server (anti-cache)
        fetch(API_URL + '?action=init_data', { cache: 'no-store', credentials: 'same-origin' })
            .then((r) => r.json())
            .then((d) => {
                if (d && d.csrf_token) {
                    BOOT.csrfToken = d.csrf_token;
                    window.CSRF_TOKEN = d.csrf_token;
                }
            })
            .catch(() => {});

        if (!BOOT.tablesReady) return;

        const manualOpts = {
            listId: 'manualProdList',
            searchId: 'manualProdSearch',
            sourceId: 'manualSourceStore',
            pageInfoId: 'manualProdPageInfo',
            prevBtnId: 'btnManualPrevPage',
            nextBtnId: 'btnManualNextPage',
            chkClass: 'manual-prod-chk',
            selectedSet: manualSelectedIds,
            page: 1
        };

        const autoOpts = {
            listId: 'autoProdList',
            searchId: 'autoProdSearch',
            sourceId: 'autoSourceStore',
            chkClass: 'auto-prod-chk',
            selectedSet: autoSelectedIds,
            page: 1
        };

        const manualCatOpts = {
            listId: 'manualCategoryList',
            sourceId: 'manualSourceStore',
            chkClass: 'manual-cat-chk',
            selectedSet: manualCategoryIds
        };
        const autoCatOpts = {
            listId: 'autoCategoryList',
            sourceId: 'autoSourceStore',
            chkClass: 'auto-cat-chk',
            selectedSet: autoCategoryIds
        };

        renderTargetChips('manualTargetStoresWrap', document.getElementById('manualSourceStore')?.value, 'manual-target-chk');
        renderTargetChips('autoTargetStoresWrap', document.getElementById('autoSourceStore')?.value, 'auto-target-chk');
        loadCategories(manualCatOpts);
        loadCategories(autoCatOpts);
        loadProducts(manualOpts);
        loadProducts(autoOpts);
        loadConflicts();

        document.getElementById('manualSourceStore')?.addEventListener('change', function () {
            manualSelectedIds.clear();
            manualCategoryIds.clear();
            updateSelectedCount(manualSelectedIds, 'manualSelectedCount');
            updateSelectedCount(manualCategoryIds, 'manualCatCount');
            renderTargetChips('manualTargetStoresWrap', this.value, 'manual-target-chk');
            loadCategories(manualCatOpts);
            manualPage = 1;
            manualOpts.page = 1;
            loadProducts(manualOpts);
        });

        document.getElementById('autoSourceStore')?.addEventListener('change', function () {
            autoSelectedIds.clear();
            autoCategoryIds.clear();
            updateSelectedCount(autoSelectedIds, 'autoSelectedCount');
            updateSelectedCount(autoCategoryIds, 'autoCatCount');
            renderTargetChips('autoTargetStoresWrap', this.value, 'auto-target-chk');
            loadCategories(autoCatOpts);
            loadProducts(autoOpts);
        });

        document.getElementById('manualProductScope')?.addEventListener('change', function () {
            const catBox = document.getElementById('manualCategoryBox');
            const prodBox = document.getElementById('manualSelectedProductsBox');
            if (catBox) catBox.style.display = (this.value === 'category') ? 'block' : 'none';
            if (prodBox) prodBox.style.display = (this.value === 'selected') ? 'block' : 'none';
        });

        document.getElementById('manualCategoryList')?.addEventListener('change', function (e) {
            if (e.target.classList.contains('manual-cat-chk')) {
                const cid = parseInt(e.target.value, 10);
                if (e.target.checked) manualCategoryIds.add(cid);
                else manualCategoryIds.delete(cid);
                updateSelectedCount(manualCategoryIds, 'manualCatCount');
            }
        });

        document.getElementById('autoCategoryList')?.addEventListener('change', function (e) {
            if (e.target.classList.contains('auto-cat-chk')) {
                const cid = parseInt(e.target.value, 10);
                if (e.target.checked) autoCategoryIds.add(cid);
                else autoCategoryIds.delete(cid);
                updateSelectedCount(autoCategoryIds, 'autoCatCount');
            }
        });

        document.getElementById('btnSelectAllManualCats')?.addEventListener('click', function () {
            document.querySelectorAll('.manual-cat-chk').forEach((c) => {
                c.checked = true;
                manualCategoryIds.add(parseInt(c.value, 10));
            });
            updateSelectedCount(manualCategoryIds, 'manualCatCount');
        });

        document.getElementById('manualProdSearch')?.addEventListener('input', function () {
            clearTimeout(manualTimer);
            manualTimer = setTimeout(() => {
                manualPage = 1;
                manualOpts.page = 1;
                loadProducts(manualOpts);
            }, 250);
        });

        document.getElementById('autoProdSearch')?.addEventListener('input', function () {
            clearTimeout(autoTimer);
            autoTimer = setTimeout(() => loadProducts(autoOpts), 250);
        });

        document.getElementById('btnManualPrevPage')?.addEventListener('click', function () {
            if (manualPage > 1) {
                manualPage--;
                manualOpts.page = manualPage;
                loadProducts(manualOpts);
            }
        });

        document.getElementById('btnManualNextPage')?.addEventListener('click', function () {
            manualPage++;
            manualOpts.page = manualPage;
            loadProducts(manualOpts);
        });

        document.getElementById('manualProdList')?.addEventListener('change', function (e) {
            if (e.target.classList.contains('manual-prod-chk')) {
                const pid = parseInt(e.target.value, 10);
                if (e.target.checked) manualSelectedIds.add(pid);
                else manualSelectedIds.delete(pid);
                updateSelectedCount(manualSelectedIds, 'manualSelectedCount');
            }
        });

        document.getElementById('autoProdList')?.addEventListener('change', function (e) {
            if (e.target.classList.contains('auto-prod-chk')) {
                const pid = parseInt(e.target.value, 10);
                if (e.target.checked) autoSelectedIds.add(pid);
                else autoSelectedIds.delete(pid);
                updateSelectedCount(autoSelectedIds, 'autoSelectedCount');
            }
        });

        document.getElementById('btnClearManualProducts')?.addEventListener('click', function () {
            manualSelectedIds.clear();
            updateSelectedCount(manualSelectedIds, 'manualSelectedCount');
            document.querySelectorAll('.manual-prod-chk').forEach((c) => { c.checked = false; });
        });

        document.getElementById('autoProductScope')?.addEventListener('change', function () {
            const catBox = document.getElementById('autoCategoryBox');
            const prodBox = document.getElementById('autoSelectedProductsBox');
            if (catBox) catBox.style.display = (this.value === 'category') ? 'block' : 'none';
            if (prodBox) prodBox.style.display = (this.value === 'selected') ? 'block' : 'none';
        });

        document.getElementById('btnPreviewManualSync')?.addEventListener('click', runManualPreview);
        document.getElementById('btnExecuteManualSync')?.addEventListener('click', executeManualSync);
        document.getElementById('btnSaveAutoRule')?.addEventListener('click', saveAutoRule);
        document.getElementById('btnTabAutoRules')?.addEventListener('shown.bs.tab', loadAutoRules);
        document.getElementById('btnTabConflicts')?.addEventListener('shown.bs.tab', loadConflicts);
        document.getElementById('btnTabHistory')?.addEventListener('shown.bs.tab', loadHistory);
        document.getElementById('btnRefreshConflicts')?.addEventListener('click', loadConflicts);
        document.getElementById('btnFilterHistory')?.addEventListener('click', loadHistory);
    });
})();
