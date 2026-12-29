/**
 * Paket Bundling (Paket Promo) Management Client Logic
 */
(function () {
    'use strict';

    let selectedProductForAdd = null;
    let bundleComponents = [];

    function fmtRp(n) {
        return 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function findMasterProduct(id) {
        const list = window.POS_REGULAR_PRODUCTS || [];
        return list.find((p) => Number(p.id) === Number(id)) || null;
    }

    function bindProductSearch() {
        const input = document.getElementById('compProductSearch');
        const dropdown = document.getElementById('compSearchDropdown');
        if (!input || !dropdown) return;

        input.addEventListener('input', () => {
            const term = input.value.trim().toLowerCase();
            if (!term) {
                dropdown.style.display = 'none';
                return;
            }
            const matches = (window.POS_REGULAR_PRODUCTS || []).filter((p) =>
                (p.nama || '').toLowerCase().includes(term) ||
                (p.kode || '').toLowerCase().includes(term) ||
                (p.kode_bar || '').toLowerCase().includes(term)
            ).slice(0, 15);

            if (!matches.length) {
                dropdown.innerHTML = '<div class="list-group-item small text-muted">Produk tidak ditemukan</div>';
            } else {
                dropdown.innerHTML = matches.map((p) => `
                    <button type="button" class="list-group-item list-group-item-action py-2" data-comp-pick="${p.id}">
                        <div class="d-flex justify-content-between">
                            <strong class="small">${escapeHtml(p.nama)}</strong>
                            <span class="badge bg-light text-dark border">Stok: ${p.stok} ${escapeHtml(p.satuan_default || 'pcs')}</span>
                        </div>
                        <small class="text-muted">${escapeHtml(p.kode)} &bull; Modal: ${fmtRp(p.harga_beli)} &bull; Jual: ${fmtRp(p.harga_jual)}</small>
                    </button>
                `).join('');
            }
            dropdown.style.display = 'block';

            dropdown.querySelectorAll('[data-comp-pick]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const prod = findMasterProduct(btn.getAttribute('data-comp-pick'));
                    if (prod) {
                        selectMasterProductForComp(prod);
                    }
                    dropdown.style.display = 'none';
                });
            });
        });

        document.addEventListener('click', (e) => {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.style.display = 'none';
            }
        });
    }

    function selectMasterProductForComp(prod) {
        selectedProductForAdd = prod;
        const input = document.getElementById('compProductSearch');
        const unitSel = document.getElementById('compUnitSelect');
        if (input) input.value = `${prod.nama} (${prod.kode})`;
        if (unitSel) {
            const units = Array.isArray(prod.units) && prod.units.length ? prod.units : [{
                satuan_id: null,
                nama_satuan: prod.satuan_default || 'pcs',
                konversi: 1,
                harga_jual: prod.harga_jual
            }];
            unitSel.innerHTML = units.map((u, idx) =>
                `<option value="${idx}" data-satuan-id="${u.satuan_id || ''}" data-satuan-nama="${escapeHtml(u.nama_satuan)}" data-konversi="${u.konversi}" data-harga="${u.harga_jual}">${escapeHtml(u.nama_satuan)} (x${u.konversi})</option>`
            ).join('');
        }
    }

    window.addSelectedComponentRow = function () {
        if (!selectedProductForAdd) {
            alert('Pilih produk penyusun terlebih dahulu dari daftar pencarian.');
            return;
        }
        const qty = Math.max(0.001, parseFloat(document.getElementById('compQtyInput')?.value || '1') || 1);
        const unitSel = document.getElementById('compUnitSelect');
        const opt = unitSel ? unitSel.options[unitSel.selectedIndex] : null;
        const satuanId = opt && opt.dataset.satuanId ? parseInt(opt.dataset.satuanId, 10) : null;
        const satuanNama = opt ? opt.dataset.satuanNama : (selectedProductForAdd.satuan_default || 'pcs');
        const konversi = opt ? (parseFloat(opt.dataset.konversi) || 1) : 1;
        const hargaUnit = opt ? (parseFloat(opt.dataset.harga) || Number(selectedProductForAdd.harga_jual) * konversi) : Number(selectedProductForAdd.harga_jual);

        const dupIdx = bundleComponents.findIndex((c) => Number(c.component_product_id) === Number(selectedProductForAdd.id));
        if (dupIdx !== -1) {
            bundleComponents[dupIdx].quantity = Number(bundleComponents[dupIdx].quantity) + qty;
        } else {
            bundleComponents.push({
                component_product_id: Number(selectedProductForAdd.id),
                nama: selectedProductForAdd.nama,
                kode: selectedProductForAdd.kode,
                stok_base: Number(selectedProductForAdd.stok) || 0,
                harga_beli_base: Number(selectedProductForAdd.harga_beli) || 0,
                harga_jual_unit: hargaUnit,
                quantity: qty,
                satuan_id: satuanId,
                satuan_nama: satuanNama,
                konversi: konversi
            });
        }

        selectedProductForAdd = null;
        const searchEl = document.getElementById('compProductSearch');
        if (searchEl) searchEl.value = '';
        const unitEl = document.getElementById('compUnitSelect');
        if (unitEl) unitEl.innerHTML = '';
        renderComponentsTable();
    };

    window.removeCompRow = function (idx) {
        bundleComponents.splice(idx, 1);
        renderComponentsTable();
    };

    window.updateCompRowQty = function (idx, val) {
        const q = parseFloat(val);
        if (q > 0) {
            bundleComponents[idx].quantity = q;
        }
        renderComponentsTable();
    };

    function renderComponentsTable() {
        const tbody = document.getElementById('bundleCompTableBody');
        if (!tbody) return;

        if (!bundleComponents.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Belum ada produk penyusun dipilih.</td></tr>';
            recalcBundleSummary();
            return;
        }

        tbody.innerHTML = bundleComponents.map((c, idx) => {
            const baseNeed = Number(c.quantity) * Number(c.konversi || 1);
            const modalLine = Number(c.harga_beli_base) * baseNeed;
            const normalLine = Number(c.harga_jual_unit) * Number(c.quantity);
            return `
                <tr>
                    <td>
                        <strong class="small">${escapeHtml(c.nama)}</strong>
                        <small class="d-block text-muted">${escapeHtml(c.kode)} &bull; Stok: ${c.stok_base}</small>
                    </td>
                    <td>
                        <input type="number" step="0.001" min="0.001" class="form-control form-control-sm text-center" value="${c.quantity}" onchange="updateCompRowQty(${idx}, this.value)">
                    </td>
                    <td><small>${escapeHtml(c.satuan_nama)} (x${c.konversi})</small></td>
                    <td class="text-end small">${fmtRp(modalLine)}</td>
                    <td class="text-end small fw-semibold">${fmtRp(normalLine)}</td>
                    <td class="text-center">
                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeCompRow(${idx})"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
            `;
        }).join('');

        recalcBundleSummary();
    }

    window.recalcBundleSummary = function () {
        let totalNormal = 0;
        let totalModal = 0;
        let minAvail = bundleComponents.length ? Infinity : 0;

        bundleComponents.forEach((c) => {
            const baseNeed = Math.max(0.0001, Number(c.quantity) * Number(c.konversi || 1));
            totalModal += Number(c.harga_beli_base) * baseNeed;
            totalNormal += Number(c.harga_jual_unit) * Number(c.quantity);
            const canMake = Math.floor((Number(c.stok_base) || 0) / baseNeed);
            if (canMake < minAvail) minAvail = canMake;
        });
        if (!Number.isFinite(minAvail)) minAvail = 0;

        const promoEl = document.getElementById('bundlePromoPrice');
        const promo = window.POSRupiah ? window.POSRupiah.parse(promoEl?.value || '0') : (parseFloat(promoEl?.value || '0') || 0);
        const hemat = Math.max(0, totalNormal - promo);
        const pct = totalNormal > 0 ? ((hemat / totalNormal) * 100) : 0;
        const laba = promo - totalModal;

        document.getElementById('calcNormalTotal').textContent = fmtRp(totalNormal);
        document.getElementById('calcSavings').textContent = `${fmtRp(hemat)} (${pct.toFixed(1)}%)`;
        document.getElementById('calcModalTotal').textContent = fmtRp(totalModal);
        const labaEl = document.getElementById('calcGrossProfit');
        labaEl.textContent = fmtRp(laba);
        labaEl.className = laba >= 0 ? 'text-success fw-bold' : 'text-danger fw-bold';
        document.getElementById('calcAvailStock').textContent = `${minAvail} paket`;
        document.getElementById('bundleComponentsJson').value = JSON.stringify(bundleComponents);
    };

    window.openBundleFormModal = function () {
        document.getElementById('bundleForm').reset();
        document.getElementById('bundleId').value = '0';
        document.getElementById('bundleExistingFoto').value = '';
        document.getElementById('bundleFormTitle').innerHTML = '<i class="fas fa-boxes-stacked me-2"></i>Buat Paket Bundling Baru';
        bundleComponents = [];
        renderComponentsTable();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bundleFormModal')).show();
    };

    window.editBundle = async function (id) {
        const resp = await fetch(`process_bundle.php?action=get_detail&id=${encodeURIComponent(id)}`);
        const data = await resp.json();
        if (!data.success || !data.bundle) {
            alert(data.message || 'Gagal memuat detail paket');
            return;
        }
        const b = data.bundle;
        document.getElementById('bundleId').value = b.id;
        document.getElementById('bundleKode').value = b.kode || '';
        document.getElementById('bundleBarcode').value = b.kode_bar || '';
        document.getElementById('bundleNama').value = b.nama || '';
        document.getElementById('bundleKategori').value = b.kategori_id || '';
        document.getElementById('bundleTaxMode').value = b.pajak_penjualan_mode || 'inherit';
        document.getElementById('bundleTaxPersen').value = b.pajak_penjualan_persen ?? '';
        document.getElementById('bundleTglMulai').value = b.bundle_tgl_mulai || '';
        document.getElementById('bundleTglBerakhir').value = b.bundle_tgl_berakhir || '';
        document.getElementById('bundleDeskripsi').value = b.deskripsi || '';
        document.getElementById('bundleIsActive').value = String(b.is_active ?? 1);
        const promoSetEl = document.getElementById('bundlePromoPrice');
        if (promoSetEl) {
            if (window.POSRupiah) window.POSRupiah.setValue(promoSetEl, b.harga_jual || '');
            else promoSetEl.value = b.harga_jual || '';
        }
        document.getElementById('bundleExistingFoto').value = b.bundle_foto || '';
        document.getElementById('bundleFormTitle').innerHTML = `<i class="fas fa-edit me-2"></i>Edit Paket: ${escapeHtml(b.nama)}`;

        bundleComponents = (b.components || []).map((c) => {
            const master = findMasterProduct(c.component_product_id);
            let unitPrice = Number(c.component_harga_jual) * Number(c.konversi || 1);
            if (master && Array.isArray(master.units)) {
                const matched = master.units.find((u) => Number(u.satuan_id) === Number(c.satuan_id) || String(u.nama_satuan).toLowerCase() === String(c.satuan_nama).toLowerCase());
                if (matched && Number(matched.harga_jual) > 0) unitPrice = Number(matched.harga_jual);
            }
            return {
                component_product_id: Number(c.component_product_id),
                nama: c.component_nama,
                kode: c.component_kode,
                stok_base: Number(c.component_stok) || 0,
                harga_beli_base: Number(c.component_harga_beli) || 0,
                harga_jual_unit: unitPrice,
                quantity: Number(c.quantity) || 1,
                satuan_id: c.satuan_id ? Number(c.satuan_id) : null,
                satuan_nama: c.satuan_nama || c.component_satuan_default || 'pcs',
                konversi: Number(c.konversi) || 1
            };
        });
        renderComponentsTable();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bundleFormModal')).show();
    };

    window.viewBundleDetail = async function (id) {
        const resp = await fetch(`process_bundle.php?action=get_detail&id=${encodeURIComponent(id)}`);
        const data = await resp.json();
        if (!data.success) {
            alert(data.message || 'Gagal memuat detail paket');
            return;
        }
        const b = data.bundle;
        document.getElementById('bundleInfoTitle').textContent = `Komposisi Paket: ${b.nama}`;
        const rows = (b.components || []).map((c) => `
            <tr>
                <td><strong>${escapeHtml(c.component_nama)}</strong> <small class="text-muted">(${escapeHtml(c.component_kode)})</small></td>
                <td class="text-center">${c.quantity} ${escapeHtml(c.satuan_nama)}</td>
                <td class="text-center">${c.base_qty_per_bundle} ${escapeHtml(c.component_satuan_default || 'pcs')}</td>
                <td class="text-center">${c.component_stok}</td>
                <td class="text-center"><span class="badge ${c.max_bundles_from_component > 0 ? 'bg-success' : 'bg-danger'}">${c.max_bundles_from_component} paket</span></td>
            </tr>
        `).join('');
        document.getElementById('bundleInfoBody').innerHTML = `
            <p class="small text-muted mb-2">${escapeHtml(b.deskripsi || 'Tidak ada deskripsi.')}</p>
            <div class="table-responsive"><table class="table table-sm table-bordered mb-0">
                <thead class="table-light"><tr><th>Produk</th><th class="text-center">Qty / Paket</th><th class="text-center">Konversi Dasar</th><th class="text-center">Stok Komponen</th><th class="text-center">Maks Paket</th></tr></thead>
                <tbody>${rows}</tbody>
            </table></div>
        `;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bundleInfoModal')).show();
    };

    window.viewBundleHistory = async function (id, name) {
        const resp = await fetch(`process_bundle.php?action=get_history&id=${encodeURIComponent(id)}`);
        const data = await resp.json();
        document.getElementById('bundleInfoTitle').textContent = `Riwayat Penjualan: ${name}`;
        const list = data.history || [];
        if (!list.length) {
            document.getElementById('bundleInfoBody').innerHTML = '<div class="text-center text-muted py-4">Belum ada penjualan untuk paket ini.</div>';
        } else {
            const rows = list.map((h) => `
                <tr>
                    <td><code>${escapeHtml(h.nomor_struk)}</code></td>
                    <td>${escapeHtml(h.tanggal_transaksi)}</td>
                    <td>${escapeHtml(h.nama_pelanggan || 'Umum')}</td>
                    <td class="text-center fw-bold">${h.jumlah}</td>
                    <td class="text-end">${fmtRp(h.subtotal)}</td>
                    <td class="text-end text-success">${fmtRp(h.keuntungan)}</td>
                </tr>
            `).join('');
            document.getElementById('bundleInfoBody').innerHTML = `<div class="table-responsive"><table class="table table-sm table-striped mb-0"><thead class="table-light"><tr><th>Struk</th><th>Tanggal</th><th>Pelanggan</th><th class="text-center">Qty</th><th class="text-end">Subtotal (DPP)</th><th class="text-end">Laba</th></tr></thead><tbody>${rows}</tbody></table></div>`;
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bundleInfoModal')).show();
    };

    async function postBundleAction(payload) {
        const fd = new FormData();
        Object.keys(payload).forEach((k) => fd.append(k, payload[k]));
        const resp = await fetch('process_bundle.php', { method: 'POST', body: fd });
        return resp.json();
    }

    window.toggleBundleStatus = async function (id) {
        const res = await postBundleAction({ action: 'toggle_status', id });
        if (res.success) window.location.reload();
        else alert(res.message || 'Gagal mengubah status');
    };

    window.duplicateBundle = async function (id) {
        const res = await postBundleAction({ action: 'duplicate', id });
        if (res.success) {
            alert(res.message);
            window.location.reload();
        } else alert(res.message || 'Gagal duplikasi');
    };

    window.deleteBundle = async function (id, name) {
        const ok = (typeof showConfirmDialog === 'function')
            ? await showConfirmDialog(`Hapus / nonaktifkan paket "${name}"?`, { title: 'Konfirmasi Paket', tone: 'danger' })
            : confirm(`Hapus / nonaktifkan paket "${name}"?`);
        if (!ok) return;
        const res = await postBundleAction({ action: 'delete', id });
        if (res.success) {
            alert(res.message);
            window.location.reload();
        } else alert(res.message || 'Gagal menghapus');
    };

    document.addEventListener('DOMContentLoaded', () => {
        bindProductSearch();
        const form = document.getElementById('bundleForm');
        if (form) {
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!bundleComponents.length) {
                    alert('Tambahkan minimal 1 produk penyusun ke dalam paket.');
                    return;
                }
                recalcBundleSummary();
                const btn = document.getElementById('btnSaveBundle');
                if (btn) btn.disabled = true;
                try {
                    const resp = await fetch('process_bundle.php', {
                        method: 'POST',
                        body: new FormData(form)
                    });
                    const data = await resp.json();
                    if (data.success) {
                        window.location.reload();
                    } else {
                        alert(data.message || 'Gagal menyimpan paket');
                    }
                } catch (err) {
                    alert('Terjadi kesalahan: ' + err.message);
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }
    });
})();
