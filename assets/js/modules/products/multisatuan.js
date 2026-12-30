/**
 * Multisatuan Module - Specific JavaScript Functions
 * POS System - Toko Beras
 */

let basePricePerKg = 0;
let autoCalculate = true;
let deleteConfirmModal = null;
let deleteUnitModal = null;
let setDefaultModal = null;
let pendingDeleteId = null;
let pendingDeleteUnitId = null;
let pendingSetDefaultId = null;

function getDeleteConfirmModal() {
    if (!deleteConfirmModal) {
        const el = document.getElementById('deleteConfirmModal');
        if (el && typeof bootstrap !== 'undefined') {
            deleteConfirmModal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
        }
    }
    return deleteConfirmModal;
}

function getDeleteUnitModal() {
    if (!deleteUnitModal) {
        const el = document.getElementById('deleteUnitModal');
        if (el && typeof bootstrap !== 'undefined') {
            deleteUnitModal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
        }
    }
    return deleteUnitModal;
}

function getSetDefaultModal() {
    if (!setDefaultModal) {
        const el = document.getElementById('setDefaultModal');
        if (el && typeof bootstrap !== 'undefined') {
            setDefaultModal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
        }
    }
    return setDefaultModal;
}

function editUnit(data) {
    const editUnitId = document.getElementById('editUnitId');
    const editNamaSatuan = document.getElementById('editNamaSatuan');
    const editUnitDeskripsi = document.getElementById('editUnitDeskripsi');
    const editKonversi = document.getElementById('editKonversi');

    if (editUnitId) editUnitId.value = data.id || '';
    if (editNamaSatuan) editNamaSatuan.value = data.nama_satuan || '';
    if (editUnitDeskripsi) editUnitDeskripsi.value = data.deskripsi || '';
    if (editKonversi) editKonversi.value = data.konversi || data.berat_kg || 1;

    const modalEl = document.getElementById('editUnitModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();
    }
}

function showDeleteConfirm(id) {
    pendingDeleteId = id;
    const modal = getDeleteConfirmModal();
    if (modal) {
        modal.show();
    } else if (confirm('Apakah Anda yakin ingin menghapus satuan ini?')) {
        confirmDelete();
    }
}

function confirmDelete() {
    if (pendingDeleteId) {
        window.location.href = 'process_satuan.php?action=delete&id=' + pendingDeleteId;
    }
}

function loadProductUnits() {
    const select = document.getElementById('produkSelect');
    const produkId = select ? select.value : null;
    const container = document.getElementById('productUnitsTable');

    if (produkId) {
        fetch(`get_produk_satuan.php?produk_id=${produkId}`)
            .then(response => response.text())
            .then(data => {
                if (container) {
                    container.innerHTML = data;
                }

                // Re-attach event listeners for dynamically loaded buttons
                attachProductUnitListeners();

                // Get base price per kg
                fetch(`get_produk_harga.php?id=${produkId}`)
                    .then(response => response.json())
                    .then(product => {
                        basePricePerKg = product.harga_jual ? (parseFloat(product.harga_jual) / 1) : 0;
                        calculatePrice();
                    })
                    .catch(err => console.error('Error fetching base price:', err));
            })
            .catch(err => {
                console.error('Error loading product units:', err);
                if (container) {
                    container.innerHTML = '<div class="alert alert-danger">Gagal memuat satuan produk.</div>';
                }
            });
    } else if (container) {
        container.innerHTML = '';
    }
}

function attachProductUnitListeners() {
    // Edit product unit buttons
    document.querySelectorAll('.btn-edit-product-unit').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            openEditProductUnitModal({
                psId: this.getAttribute('data-ps-id'),
                produkId: this.getAttribute('data-produk-id'),
                namaSatuan: this.getAttribute('data-nama-satuan'),
                harga: this.getAttribute('data-harga'),
                konversi: this.getAttribute('data-konversi'),
                barcode: this.getAttribute('data-barcode')
            });
        });
    });

    // Set default buttons
    document.querySelectorAll('.btn-set-default').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const id = this.getAttribute('data-id');
            setDefault(id);
        });
    });

    // Delete product unit buttons
    document.querySelectorAll('.btn-delete-product-unit').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const id = this.getAttribute('data-id');
            deleteProductUnit(id);
        });
    });
}

function openEditProductUnitModal(info) {
    const psIdEl = document.getElementById('epuPsId');
    const prodIdEl = document.getElementById('epuProdukId');
    const titleEl = document.getElementById('epuSatuanTitle');
    const konvEl = document.getElementById('epuKonversi');
    const hargaEl = document.getElementById('epuHargaJual');
    const barcodeEl = document.getElementById('epuBarcode');
    if (psIdEl) psIdEl.value = info.psId || '';
    if (prodIdEl) prodIdEl.value = info.produkId || '';
    if (titleEl) titleEl.textContent = info.namaSatuan || '';
    if (konvEl) konvEl.value = info.konversi || 1;
    if (hargaEl) {
        if (window.POSRupiah) window.POSRupiah.setValue(hargaEl, Math.round(parseFloat(info.harga || 0)));
        else hargaEl.value = Math.round(parseFloat(info.harga || 0));
    }
    if (barcodeEl) barcodeEl.value = info.barcode || '';

    const modalEl = document.getElementById('editProductUnitModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();
    }
}

function calculatePrice() {
    const satuanSelect = document.getElementById('satuanSelect');
    if (!satuanSelect) return;

    let masterKonv = 0;
    let hasUnit = false;
    if (satuanSelect.tagName === 'SELECT') {
        const selectedOption = satuanSelect.options[satuanSelect.selectedIndex];
        hasUnit = !!(selectedOption && selectedOption.value);
        masterKonv = selectedOption ? parseFloat(selectedOption.getAttribute('data-konversi') || selectedOption.getAttribute('data-berat') || '0') : 0;
    } else {
        hasUnit = !!(satuanSelect.value);
        masterKonv = parseFloat(satuanSelect.getAttribute('data-konversi') || '0');
    }
    const overrideInput = document.getElementById('konversiOverrideInput');
    if (overrideInput && hasUnit) {
        overrideInput.placeholder = masterKonv > 0 ? String(masterKonv) : '1';
    }
    const overrideVal = overrideInput && overrideInput.value !== '' ? parseFloat(overrideInput.value) : 0;
    const berat = overrideVal > 0 ? overrideVal : masterKonv;

    if (!autoCalculate) return;

    if (berat && basePricePerKg) {
        const calculatedPrice = basePricePerKg * berat;
        const formattedPrice = (calculatedPrice === Math.floor(calculatedPrice))
            ? Math.floor(calculatedPrice).toString()
            : calculatedPrice.toFixed(2).replace(/\.?0+$/, '');
        const hargaJualInput = document.getElementById('hargaJual');
        if (hargaJualInput) {
            if (window.POSRupiah) window.POSRupiah.setValue(hargaJualInput, formattedPrice);
            else hargaJualInput.value = formattedPrice;
        }
    }
}

function toggleAutoCalculate() {
    const chk = document.getElementById('autoCalculate');
    autoCalculate = chk ? chk.checked : true;
    if (autoCalculate) {
        calculatePrice();
    }
}

function deleteProductUnit(id) {
    pendingDeleteUnitId = id;
    const modal = getDeleteUnitModal();
    if (modal) {
        modal.show();
    } else if (confirm('Hapus satuan produk ini?')) {
        window.location.href = 'process_produk_satuan.php?action=delete&id=' + id;
    }
}

function setDefault(id) {
    pendingSetDefaultId = id;
    const modal = getSetDefaultModal();
    if (modal) {
        modal.show();
    } else if (confirm('Jadikan satuan ini sebagai default?')) {
        window.location.href = 'process_produk_satuan.php?action=set_default&id=' + id;
    }
}

// Global DOM Initialization
document.addEventListener('DOMContentLoaded', function () {
    // Edit buttons
    document.querySelectorAll('.btn-edit-unit').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            try {
                const data = JSON.parse(this.getAttribute('data-unit'));
                editUnit(data);
            } catch (err) {
                console.error('Error parsing unit data:', err);
            }
        });
    });

    // Delete buttons
    document.querySelectorAll('.btn-delete-unit').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const id = this.getAttribute('data-id');
            showDeleteConfirm(id);
        });
    });

    // Confirm delete button in modal
    const confirmDelBtn = document.getElementById('confirmDeleteBtn');
    if (confirmDelBtn) {
        confirmDelBtn.addEventListener('click', function () {
            confirmDelete();
        });
    }

    // Confirm delete unit button
    const confirmDelUnitBtn = document.getElementById('confirmDeleteUnitBtn');
    if (confirmDelUnitBtn) {
        confirmDelUnitBtn.addEventListener('click', function () {
            if (pendingDeleteUnitId) {
                window.location.href = 'process_produk_satuan.php?action=delete&id=' + pendingDeleteUnitId;
            }
        });
    }

    // Confirm set default button
    const confirmSetDefBtn = document.getElementById('confirmSetDefaultBtn');
    if (confirmSetDefBtn) {
        confirmSetDefBtn.addEventListener('click', function () {
            if (pendingSetDefaultId) {
                window.location.href = 'process_produk_satuan.php?action=set_default&id=' + pendingSetDefaultId;
            }
        });
    }

    // Recalculate price when konversi override input changes
    const konvOverrideInp = document.getElementById('konversiOverrideInput');
    if (konvOverrideInp) {
        konvOverrideInp.addEventListener('input', calculatePrice);
    }

    // Single searchable product selector (#multisatuanProductSearch -> #produkSelect hidden)
    const msProdSearch = document.getElementById('multisatuanProductSearch');
    const msProdSelect = document.getElementById('produkSelect');
    const msProdSug = document.getElementById('multisatuanProductSuggestions');
    if (msProdSearch && msProdSelect && msProdSug) {
        let msSearchTimer = null;
        const escHtml = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));

        const fetchMsProducts = (q) => {
            const params = new URLSearchParams({
                page: '1',
                per_page: '30',
                status_filter: '1',
                sort: 'nama',
                q: q
            });
            msProdSug.innerHTML = '<div class="list-group-item text-muted small py-2"><i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...</div>';
            msProdSug.style.display = 'block';
            fetch('products_api.php?' + params.toString(), { cache: 'no-store' })
                .then(r => {
                    if (!r.ok) {
                        throw new Error('HTTP ' + r.status);
                    }
                    return r.json();
                })
                .then(data => {
                    if (!data || !data.success) {
                        msProdSug.innerHTML = `<div class="list-group-item text-danger small py-2">${escHtml((data && data.message) || 'Gagal memuat daftar produk.')}</div>`;
                        msProdSug.style.display = 'block';
                        return;
                    }
                    const items = Array.isArray(data.items) ? data.items : [];
                    if (items.length === 0) {
                        msProdSug.innerHTML = '<div class="list-group-item text-muted small py-2">Produk tidak ditemukan</div>';
                        msProdSug.style.display = 'block';
                        return;
                    }
                    msProdSug.innerHTML = items.map(item => {
                        const label = item.nama + (item.kode ? ' (' + item.kode + ')' : '');
                        const sub = [item.kode || '-', item.satuan_default || 'pcs', 'Stok: ' + (item.stok ?? 0)].join(' • ');
                        return `<button type="button" class="list-group-item list-group-item-action py-2 px-3 small ms-prod-sug-item" data-id="${escHtml(item.id)}" data-label="${escHtml(label)}">
                            <div class="fw-semibold text-dark">${escHtml(item.nama)}</div>
                            <div class="text-muted" style="font-size:11px;">${escHtml(sub)}</div>
                        </button>`;
                    }).join('');
                    msProdSug.style.display = 'block';
                })
                .catch(err => {
                    console.warn('Gagal mencari produk:', err);
                    msProdSug.innerHTML = '<div class="list-group-item text-danger small py-2">Gagal memuat daftar produk. Coba ketik ulang.</div>';
                    msProdSug.style.display = 'block';
                });
        };

        msProdSearch.addEventListener('input', function () {
            const q = this.value.trim();
            msProdSelect.value = '';
            delete msProdSearch.dataset.selectedLabel;
            clearTimeout(msSearchTimer);
            msSearchTimer = setTimeout(() => fetchMsProducts(q), 250);
        });

        msProdSearch.addEventListener('focus', function () {
            // Bersihkan teks pencarian sebelumnya saat pengguna memilih produk lain
            if (msProdSelect.value) {
                this.value = '';
            }
            fetchMsProducts(this.value.trim());
        });

        msProdSug.addEventListener('click', function (e) {
            const btn = e.target.closest('.ms-prod-sug-item');
            if (!btn) return;
            const chosenLabel = btn.getAttribute('data-label') || '';
            msProdSelect.value = btn.getAttribute('data-id') || '';
            msProdSearch.value = chosenLabel;
            msProdSearch.dataset.selectedLabel = chosenLabel;
            msProdSug.style.display = 'none';
            // Bersihkan pencarian satuan sebelumnya saat berganti produk
            const unitSearchEl = document.getElementById('multisatuanUnitSearch');
            const unitValEl = document.getElementById('satuanSelect');
            const konvOvEl = document.getElementById('konversiOverrideInput');
            if (unitSearchEl) {
                unitSearchEl.value = '';
                delete unitSearchEl.dataset.selectedLabel;
            }
            if (unitValEl) {
                unitValEl.value = '';
                unitValEl.removeAttribute('data-konversi');
            }
            if (konvOvEl) {
                konvOvEl.value = '';
                konvOvEl.placeholder = 'Otomatis';
            }
            loadProductUnits();
        });

        document.addEventListener('click', function (e) {
            if (!msProdSearch.contains(e.target) && !msProdSug.contains(e.target)) {
                msProdSug.style.display = 'none';
                if (msProdSelect.value && !msProdSearch.value.trim() && msProdSearch.dataset.selectedLabel) {
                    msProdSearch.value = msProdSearch.dataset.selectedLabel;
                }
            }
        });

        // Searchable unit selector (#multisatuanUnitSearch -> #satuanSelect hidden)
        const msUnitSearch = document.getElementById('multisatuanUnitSearch');
        const msUnitSelect = document.getElementById('satuanSelect');
        const msUnitSug = document.getElementById('multisatuanUnitSuggestions');
        const unitOptions = Array.isArray(window.POS_SATUAN_OPTIONS) ? window.POS_SATUAN_OPTIONS : [];
        if (msUnitSearch && msUnitSelect && msUnitSug) {
            const renderUnitSuggestions = (query) => {
                const qLower = String(query || '').trim().toLowerCase();
                const filtered = qLower
                    ? unitOptions.filter(u => String(u.nama_satuan || '').toLowerCase().includes(qLower) || String(u.label || '').toLowerCase().includes(qLower))
                    : unitOptions;
                if (filtered.length === 0) {
                    msUnitSug.innerHTML = '<div class="list-group-item text-muted small py-2">Satuan tidak ditemukan</div>';
                    msUnitSug.style.display = 'block';
                    return;
                }
                msUnitSug.innerHTML = filtered.map(u => {
                    return `<button type="button" class="list-group-item list-group-item-action py-2 px-3 small ms-unit-sug-item" data-id="${escHtml(u.id)}" data-konversi="${escHtml(u.konversi)}" data-label="${escHtml(u.label)}">${escHtml(u.label)}</button>`;
                }).join('');
                msUnitSug.style.display = 'block';
            };

            msUnitSearch.addEventListener('input', function () {
                msUnitSelect.value = '';
                msUnitSelect.removeAttribute('data-konversi');
                delete msUnitSearch.dataset.selectedLabel;
                renderUnitSuggestions(this.value);
            });

            msUnitSearch.addEventListener('focus', function () {
                // Bersihkan hasil pencarian/pilihan satuan sebelumnya saat mengetik ulang
                if (msUnitSelect.value) {
                    this.value = '';
                }
                renderUnitSuggestions(this.value);
            });

            msUnitSug.addEventListener('click', function (e) {
                const btn = e.target.closest('.ms-unit-sug-item');
                if (!btn) return;
                const chosenLabel = btn.getAttribute('data-label') || '';
                msUnitSelect.value = btn.getAttribute('data-id') || '';
                msUnitSelect.setAttribute('data-konversi', btn.getAttribute('data-konversi') || '1');
                msUnitSearch.value = chosenLabel;
                msUnitSearch.dataset.selectedLabel = chosenLabel;
                msUnitSug.style.display = 'none';
                calculatePrice();
            });

            document.addEventListener('click', function (e) {
                if (!msUnitSearch.contains(e.target) && !msUnitSug.contains(e.target)) {
                    msUnitSug.style.display = 'none';
                    if (msUnitSelect.value && !msUnitSearch.value.trim() && msUnitSearch.dataset.selectedLabel) {
                        msUnitSearch.value = msUnitSearch.dataset.selectedLabel;
                    }
                }
            });
        }

        const puForm = document.getElementById('productUnitForm');
        if (puForm) {
            puForm.addEventListener('submit', function (e) {
                if (!msProdSelect.value) {
                    e.preventDefault();
                    if (typeof showAlertDialog === 'function') showAlertDialog('Silakan pilih produk terlebih dahulu dari daftar saran.', { tone: 'warning' });
                    else alert('Silakan pilih produk terlebih dahulu dari daftar saran.');
                    msProdSearch.focus();
                    return;
                }
                if (msUnitSelect && !msUnitSelect.value) {
                    e.preventDefault();
                    if (typeof showAlertDialog === 'function') showAlertDialog('Silakan pilih satuan terlebih dahulu dari daftar saran.', { tone: 'warning' });
                    else alert('Silakan pilih satuan terlebih dahulu dari daftar saran.');
                    if (msUnitSearch) msUnitSearch.focus();
                }
            });
        }
    }

    // Submit edit product unit modal via AJAX
    const editPuForm = document.getElementById('editProductUnitForm');
    if (editPuForm) {
        editPuForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const saveBtn = document.getElementById('epuSaveBtn');
            const fd = new FormData();
            fd.append('ps_id', document.getElementById('epuPsId').value);
            fd.append('produk_id', document.getElementById('epuProdukId').value);
            fd.append('konversi', document.getElementById('epuKonversi').value);
            const epuHarga = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('epuHargaJual').value) : document.getElementById('epuHargaJual').value;
            fd.append('harga_jual', String(epuHarga));
            fd.append('barcode', document.getElementById('epuBarcode').value);

            if (saveBtn) saveBtn.disabled = true;
            fetch('process_produk_satuan.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res && res.success) {
                        const modalEl = document.getElementById('editProductUnitModal');
                        if (modalEl && typeof bootstrap !== 'undefined') {
                            const m = bootstrap.Modal.getInstance(modalEl);
                            if (m) m.hide();
                        }
                        loadProductUnits();
                        if (typeof window.fetchMultisatuanPage === 'function') {
                            window.fetchMultisatuanPage({});
                        }
                    } else {
                        alert((res && res.message) || 'Gagal menyimpan perubahan satuan produk.');
                    }
                })
                .catch(err => alert('Gagal menyimpan: ' + err.message))
                .finally(() => { if (saveBtn) saveBtn.disabled = false; });
        });
    }

    // =========================================================================
    // Server-Side Pagination: Daftar Harga & Konversi Multisatuan Produk
    // =========================================================================
    let msListState = Object.assign({
        page: 1,
        per_page: 25,
        total: 0,
        total_all: 0,
        total_pages: 1,
        from: 0,
        to: 0,
        q: '',
        satuan_filter: 0,
        sort: 'nama_asc'
    }, window.POS_MULTISATUAN_STATE || {});

    let msListFetchSeq = 0;
    let msListSearchTimer = null;

    function msEscape(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function msFormatNum(num) {
        return (Math.round(Number(num) || 0)).toLocaleString('id-ID');
    }

    function msFormatKonv(val) {
        const n = Number(val) || 1;
        if (Math.floor(n) === n) return String(n);
        return n.toFixed(3).replace(/0+$/, '').replace(/\.$/, '');
    }

    function renderMultisatuanDesktopRows(items) {
        const tbody = document.getElementById('msDesktopTableBody');
        if (!tbody) return;
        if (!items || items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data multisatuan yang sesuai.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(it => {
            const konvFmt = msFormatKonv(it.konversi_aktif);
            const ovBadge = it.konversi_override !== null ? ' <span class="badge bg-info text-dark ms-1">Khusus</span>' : '';
            const defCell = it.is_default
                ? '<span class="badge bg-success">Default</span>'
                : '<a href="process_produk_satuan.php?action=set_default&id=' + it.id + '" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:0.75rem;">Jadikan Default</a>';
            return '<tr>'
                + '<td><div class="fw-semibold">' + msEscape(it.produk_nama) + '</div><small class="text-muted">' + msEscape(it.produk_kode) + '</small></td>'
                + '<td><span class="badge bg-light text-dark border">' + msEscape(it.nama_satuan) + '</span></td>'
                + '<td class="text-center">1 ' + msEscape(it.nama_satuan) + ' = ' + konvFmt + ' ' + msEscape(it.satuan_default) + ovBadge + '</td>'
                + '<td class="text-end fw-semibold text-primary">Rp ' + msFormatNum(it.harga_jual) + '</td>'
                + '<td><code>' + msEscape(it.barcode || '-') + '</code></td>'
                + '<td class="text-center">' + defCell + '</td>'
                + '<td class="text-end text-nowrap">'
                + '  <button type="button" class="btn btn-warning btn-sm py-0 px-2 btn-ms-edit" data-idx="' + it.id + '" title="Edit"><i class="fas fa-edit"></i></button> '
                + '  <a href="process_produk_satuan.php?action=delete&id=' + it.id + '" class="btn btn-danger btn-sm py-0 px-2" onclick="return confirm(\'Hapus satuan produk ini?\');" title="Hapus"><i class="fas fa-trash"></i></a>'
                + '</td>'
                + '</tr>';
        }).join('');

        tbody.querySelectorAll('.btn-ms-edit').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = parseInt(this.getAttribute('data-idx'), 10);
                const it = items.find(x => x.id === id);
                if (it && typeof openEditProductUnitModal === 'function') {
                    openEditProductUnitModal(it.id, it.produk_id, it.nama_satuan, msFormatKonv(it.konversi_aktif), it.harga_jual, it.barcode || '');
                }
            });
        });
    }

    function renderMultisatuanMobileCards(items) {
        const container = document.getElementById('msMobileList');
        if (!container) return;
        if (!items || items.length === 0) {
            container.innerHTML = '<div class="text-center text-muted py-4">Tidak ada data multisatuan yang sesuai.</div>';
            return;
        }
        container.innerHTML = items.map(it => {
            const konvFmt = msFormatKonv(it.konversi_aktif);
            const barHtml = it.barcode ? '<div class="small text-muted">Barcode: <code>' + msEscape(it.barcode) + '</code></div>' : '';
            const defBtn = !it.is_default ? '<a href="process_produk_satuan.php?action=set_default&id=' + it.id + '" class="btn btn-outline-secondary btn-sm flex-fill">Default</a>' : '';
            const defBadge = it.is_default ? '<span class="badge bg-success">Default</span>' : '';
            return '<div class="border rounded-3 p-2 bg-white shadow-sm">'
                + '<div class="d-flex justify-content-between align-items-start gap-2">'
                + '  <div class="min-w-0">'
                + '    <div class="fw-semibold text-truncate">' + msEscape(it.produk_nama) + '</div>'
                + '    <div class="small text-muted">' + msEscape(it.produk_kode) + ' &bull; ' + msEscape(it.nama_satuan) + ' (&times;' + konvFmt + ' ' + msEscape(it.satuan_default) + ')</div>'
                + barHtml
                + '  </div>'
                + '  <div class="text-end flex-shrink-0">'
                + '    <div class="fw-bold text-primary">Rp ' + msFormatNum(it.harga_jual) + '</div>'
                + defBadge
                + '  </div>'
                + '</div>'
                + '<div class="d-flex gap-2 mt-2 pt-2 border-top justify-content-end">'
                + defBtn
                + '  <button type="button" class="btn btn-warning btn-sm flex-fill btn-ms-mob-edit" data-idx="' + it.id + '"><i class="fas fa-edit me-1"></i>Edit</button>'
                + '  <a href="process_produk_satuan.php?action=delete&id=' + it.id + '" class="btn btn-outline-danger btn-sm" onclick="return confirm(\'Hapus satuan produk ini?\');"><i class="fas fa-trash"></i></a>'
                + '</div>'
                + '</div>';
        }).join('');

        container.querySelectorAll('.btn-ms-mob-edit').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = parseInt(this.getAttribute('data-idx'), 10);
                const it = items.find(x => x.id === id);
                if (it && typeof openEditProductUnitModal === 'function') {
                    openEditProductUnitModal(it.id, it.produk_id, it.nama_satuan, msFormatKonv(it.konversi_aktif), it.harga_jual, it.barcode || '');
                }
            });
        });
    }

    function renderMultisatuanPagination(p) {
        const countBadge = document.getElementById('msListCountBadge');
        const rangeInfo = document.getElementById('msListRangeInfo');
        const deskSummary = document.getElementById('msDesktopPageSummary');
        const deskList = document.getElementById('msDesktopPaginationList');
        const mobSummary = document.getElementById('msMobilePageSummary');
        const mobPrev = document.getElementById('msMobilePrevBtn');
        const mobNext = document.getElementById('msMobileNextBtn');

        if (countBadge) countBadge.textContent = 'Total: ' + msFormatNum(p.total_all) + ' data';
        if (rangeInfo) rangeInfo.textContent = 'Menampilkan ' + p.from + '–' + p.to + ' dari ' + msFormatNum(p.total) + ' data';
        if (deskSummary) deskSummary.textContent = 'Halaman ' + p.page + ' dari ' + p.total_pages;
        if (mobSummary) mobSummary.textContent = 'Hal ' + p.page + '/' + p.total_pages + ' (' + p.total + ')';
        if (mobPrev) mobPrev.disabled = p.page <= 1;
        if (mobNext) mobNext.disabled = p.page >= p.total_pages;

        if (deskList) {
            const pages = [];
            const startP = Math.max(1, p.page - 2);
            const endP = Math.min(p.total_pages, p.page + 2);
            if (startP > 1) pages.push(1);
            if (startP > 2) pages.push('...');
            for (let i = startP; i <= endP; i++) pages.push(i);
            if (endP < p.total_pages - 1) pages.push('...');
            if (endP < p.total_pages) pages.push(p.total_pages);

            let html = '<li class="page-item ' + (p.page <= 1 ? 'disabled' : '') + '"><a class="page-link" href="#" data-page="' + (p.page - 1) + '">&laquo; Prev</a></li>';
            pages.forEach(item => {
                if (item === '...') {
                    html += '<li class="page-item disabled"><span class="page-link">...</span></li>';
                } else {
                    html += '<li class="page-item ' + (item === p.page ? 'active' : '') + '"><a class="page-link" href="#" data-page="' + item + '">' + item + '</a></li>';
                }
            });
            html += '<li class="page-item ' + (p.page >= p.total_pages ? 'disabled' : '') + '"><a class="page-link" href="#" data-page="' + (p.page + 1) + '">Next &raquo;</a></li>';
            deskList.innerHTML = html;

            deskList.querySelectorAll('a.page-link[data-page]').forEach(a => {
                a.addEventListener('click', function (e) {
                    e.preventDefault();
                    const tp = parseInt(this.getAttribute('data-page'), 10);
                    if (!isNaN(tp) && tp >= 1 && tp <= p.total_pages && tp !== p.page) {
                        window.fetchMultisatuanPage({ page: tp });
                    }
                });
            });
        }
    }

    window.fetchMultisatuanPage = function (overrides) {
        msListState = Object.assign({}, msListState, overrides || {});
        const seq = ++msListFetchSeq;
        const params = new URLSearchParams({
            page: String(msListState.page || 1),
            per_page: String(msListState.per_page || 25),
            q: msListState.q || '',
            satuan_filter: String(msListState.satuan_filter || 0),
            sort: msListState.sort || 'nama_asc'
        });

        return fetch('multisatuan_api.php?' + params.toString(), { cache: 'no-store' })
            .then(r => r.json())
            .then(data => {
                if (seq !== msListFetchSeq || !data || !data.success) return null;
                msListState = Object.assign(msListState, data.pagination);
                renderMultisatuanDesktopRows(data.items);
                renderMultisatuanMobileCards(data.items);
                renderMultisatuanPagination(data.pagination);
                return data;
            })
            .catch(err => {
                console.warn('Gagal memuat multisatuan:', err);
                return null;
            });
    };

    const msSearchInp = document.getElementById('msListSearch');
    const msClearBtn = document.getElementById('msBtnClearSearch');
    const msSatFilter = document.getElementById('msListSatuanFilter');
    const msSortFilter = document.getElementById('msListSortFilter');
    const msPerPageSel = document.getElementById('msListPerPage');
    const msMobPrev = document.getElementById('msMobilePrevBtn');
    const msMobNext = document.getElementById('msMobileNextBtn');

    if (msSearchInp) {
        msSearchInp.addEventListener('input', function () {
            const val = this.value.trim();
            if (msClearBtn) msClearBtn.style.display = val ? 'inline-block' : 'none';
            clearTimeout(msListSearchTimer);
            msListSearchTimer = setTimeout(() => {
                window.fetchMultisatuanPage({ q: val, page: 1 });
            }, 300);
        });
    }
    if (msClearBtn && msSearchInp) {
        msClearBtn.addEventListener('click', function () {
            msSearchInp.value = '';
            this.style.display = 'none';
            window.fetchMultisatuanPage({ q: '', page: 1 });
        });
    }
    if (msSatFilter) {
        msSatFilter.addEventListener('change', function () {
            window.fetchMultisatuanPage({ satuan_filter: parseInt(this.value, 10) || 0, page: 1 });
        });
    }
    if (msSortFilter) {
        msSortFilter.addEventListener('change', function () {
            window.fetchMultisatuanPage({ sort: this.value || 'nama_asc', page: 1 });
        });
    }
    if (msPerPageSel) {
        msPerPageSel.addEventListener('change', function () {
            window.fetchMultisatuanPage({ per_page: parseInt(this.value, 10) || 25, page: 1 });
        });
    }
    if (msMobPrev) {
        msMobPrev.addEventListener('click', function () {
            if (msListState.page > 1) window.fetchMultisatuanPage({ page: msListState.page - 1 });
        });
    }
    if (msMobNext) {
        msMobNext.addEventListener('click', function () {
            if (msListState.page < msListState.total_pages) window.fetchMultisatuanPage({ page: msListState.page + 1 });
        });
    }

    renderMultisatuanPagination(msListState);
});
