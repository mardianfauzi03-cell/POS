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
    if (hargaEl) hargaEl.value = Math.round(parseFloat(info.harga || 0));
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

    const selectedOption = satuanSelect.options[satuanSelect.selectedIndex];
    const masterKonv = selectedOption ? parseFloat(selectedOption.getAttribute('data-konversi') || selectedOption.getAttribute('data-berat') || '0') : 0;
    const overrideInput = document.getElementById('konversiOverrideInput');
    if (overrideInput && selectedOption && selectedOption.value) {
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
            hargaJualInput.value = formattedPrice;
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

    // Debounced AJAX product search for #produkSelect (supports 3,000+ products)
    const msProdSearch = document.getElementById('multisatuanProductSearch');
    const msProdSelect = document.getElementById('produkSelect');
    if (msProdSearch && msProdSelect) {
        let msSearchTimer = null;
        msProdSearch.addEventListener('input', function () {
            const q = this.value.trim();
            clearTimeout(msSearchTimer);
            msSearchTimer = setTimeout(function () {
                const params = new URLSearchParams({
                    page: '1',
                    per_page: '50',
                    status_filter: '1',
                    sort: 'nama',
                    q: q
                });
                fetch('products_api.php?' + params.toString(), { cache: 'no-store' })
                    .then(r => r.json())
                    .then(data => {
                        if (!data || !data.success) return;
                        const prevVal = msProdSelect.value;
                        const items = Array.isArray(data.items) ? data.items : [];
                        msProdSelect.innerHTML = '<option value="">-- Pilih Produk --</option>';
                        items.forEach(item => {
                            const opt = document.createElement('option');
                            opt.value = String(item.id);
                            opt.textContent = item.nama + (item.kode ? ' (' + item.kode + ')' : '');
                            msProdSelect.appendChild(opt);
                        });
                        if (prevVal && items.some(it => String(it.id) === String(prevVal))) {
                            msProdSelect.value = prevVal;
                        } else if (items.length === 1 && q !== '') {
                            msProdSelect.value = String(items[0].id);
                            loadProductUnits();
                        }
                    })
                    .catch(err => console.warn('Gagal mencari produk:', err));
            }, 250);
        });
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
            fd.append('harga_jual', document.getElementById('epuHargaJual').value);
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
                    } else {
                        alert((res && res.message) || 'Gagal menyimpan perubahan satuan produk.');
                    }
                })
                .catch(err => alert('Gagal menyimpan: ' + err.message))
                .finally(() => { if (saveBtn) saveBtn.disabled = false; });
        });
    }
});
