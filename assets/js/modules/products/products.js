/**
 * Products Module - Specific JavaScript Functions
 * POS System - Toko Beras
 */

// Global state & modal references
let deleteConfirmModal = null;
let priceErrorModal = null;
let toggleStatusConfirmModal = null;
let pendingDeleteId = null;
let pendingToggleData = null;

// ==========================================================================
// 1. DELETE & TOGGLE STATUS HANDLERS
// ==========================================================================

function getDeleteConfirmModal() {
    if (!deleteConfirmModal) {
        const el = document.getElementById('deleteConfirmModal');
        if (el && typeof bootstrap !== 'undefined') {
            deleteConfirmModal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
        }
    }
    return deleteConfirmModal;
}

function getPriceErrorModal() {
    if (!priceErrorModal) {
        const el = document.getElementById('priceErrorModal');
        if (el && typeof bootstrap !== 'undefined') {
            priceErrorModal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
        }
    }
    return priceErrorModal;
}

function getToggleStatusConfirmModal() {
    if (!toggleStatusConfirmModal) {
        const el = document.getElementById('toggleStatusConfirmModal');
        if (el && typeof bootstrap !== 'undefined') {
            toggleStatusConfirmModal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
        }
    }
    return toggleStatusConfirmModal;
}

function hapusProduk(id) {
    pendingDeleteId = id;
    const modal = getDeleteConfirmModal();
    if (modal) {
        modal.show();
    } else if (confirm('Apakah Anda yakin ingin menghapus produk ini?')) {
        confirmDelete();
    }
}

function confirmDelete() {
    if (pendingDeleteId) {
        var token = window.CSRF_TOKEN ? '&csrf_token=' + encodeURIComponent(window.CSRF_TOKEN) : '';
        window.location.href = 'delete_product.php?id=' + pendingDeleteId + token;
    }
}

function confirmToggleStatus() {
    if (!pendingToggleData) {
        return;
    }

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'toggle_product_status.php';

    const idInput = document.createElement('input');
    idInput.type = 'hidden';
    idInput.name = 'id';
    idInput.value = pendingToggleData.id;

    const statusInput = document.createElement('input');
    statusInput.type = 'hidden';
    statusInput.name = 'status';
    statusInput.value = pendingToggleData.statusBaru;

    form.appendChild(idInput);
    form.appendChild(statusInput);
    document.body.appendChild(form);
    form.submit();
}

function toggleStatusProduk(id, statusBaru, namaProduk) {
    const labelAksi = statusBaru === 1 ? 'mengaktifkan' : 'menonaktifkan';
    const messageEl = document.getElementById('toggleStatusMessage');
    if (messageEl) {
        messageEl.textContent = 'Yakin ingin ' + labelAksi + ' produk "' + namaProduk + '"?';
    }

    pendingToggleData = { id, statusBaru };
    const modal = getToggleStatusConfirmModal();
    if (modal) {
        modal.show();
    } else if (confirm('Yakin ingin ' + labelAksi + ' produk "' + namaProduk + '"?')) {
        confirmToggleStatus();
    }
}

function toggleEdit(id) {
    console.log('Toggle edit for ID:', id);
    var displayRow = document.getElementById('row-' + id);
    var editRow = document.getElementById('edit-row-' + id);
    
    if (!editRow) {
        console.error('Edit row not found for id:', id);
        alert('Error: Form edit tidak ditemukan');
        return;
    }
    
    // Toggle visibility
    editRow.classList.toggle('d-none');
    
    // Log status
    var isVisible = !editRow.classList.contains('d-none');
    console.log('Edit form is now ' + (isVisible ? 'visible' : 'hidden'));
}

// ==========================================================================
// 2. KASIR PINTAR STYLE MULTISATUAN (MODAL TAMBAH PRODUK)
// ==========================================================================
let satuanListTambah = [];

function getSatuanTerkecilNama() {
    const select = document.getElementById('satuanTerkecilSelect');
    return (select && select.value) ? select.value : (document.getElementById('hiddenSatuanTerkecilNama')?.value || 'pcs');
}

function getNumericInputValue(el) {
    if (!el) return 0;
    if (window.POSRupiah) return window.POSRupiah.parse(el.value);
    const raw = String(el.value || '').replace(/[^0-9.-]/g, '');
    const parsed = parseFloat(raw);
    return Number.isFinite(parsed) ? parsed : 0;
}

function autoCalculateHargaInline() {
    const jumlah = parseFloat(document.getElementById('inputJumlahKonversi')?.value) || 0;
    const hargaJualTerkecil = getNumericInputValue(document.getElementById('hargaJualTambah'));
    const hargaInput = document.getElementById('inputHargaSatuan');
    const manual = hargaInput?.getAttribute('data-manual') === '1';
    
    if (!manual && jumlah > 0 && hargaJualTerkecil > 0) {
        const hargaHitung = jumlah * hargaJualTerkecil;
        if (hargaInput) {
            if (window.POSRupiah) window.POSRupiah.setValue(hargaInput, Math.round(hargaHitung));
            else hargaInput.value = hargaHitung.toFixed(0);
        }
    } else if (!manual && hargaInput) {
        hargaInput.value = '';
    }
}

function simpanSatuanKonversiInline() {
    const inputNama = document.getElementById('inputNamaSatuan');
    const inputJumlah = document.getElementById('inputJumlahKonversi');
    const inputHarga = document.getElementById('inputHargaSatuan');
    const inputBarcode = document.getElementById('inputBarcodeSatuan');

    if (!inputNama || !inputJumlah || !inputHarga) return;

    const namaSatuan = inputNama.value.trim();
    const jumlahKonversi = parseFloat(inputJumlah.value);
    const hargaJual = getNumericInputValue(inputHarga);
    const barcode = inputBarcode ? inputBarcode.value.trim() : '';
    
    // Validasi
    if (!namaSatuan) {
        alert('Masukkan nama satuan');
        inputNama.focus();
        return;
    }
    
    if (!jumlahKonversi || jumlahKonversi <= 0) {
        alert('Masukkan jumlah yang valid');
        inputJumlah.focus();
        return;
    }
    
    if (!hargaJual || hargaJual <= 0) {
        alert('Harga tidak valid. Pastikan Harga Jual produk sudah diisi');
        return;
    }
    
    // Check duplikat nama
    if (satuanListTambah.find(s => s.nama_satuan.toLowerCase() === namaSatuan.toLowerCase())) {
        alert('Satuan dengan nama "' + namaSatuan + '" sudah ada');
        return;
    }
    
    // Tambah ke array
    satuanListTambah.push({
        nama_satuan: namaSatuan,
        jumlah_konversi: jumlahKonversi,
        harga_jual: hargaJual,
        barcode: barcode,
        is_default: 0
    });
    
    // Render table
    renderSatuanTableKasirPintar();
    
    // Reset form inline
    inputNama.value = '';
    inputJumlah.value = '';
    inputHarga.value = '';
    inputHarga.removeAttribute('data-manual');
    if (inputBarcode) inputBarcode.value = '';
    inputNama.focus();
}

function renderSatuanTableKasirPintar() {
    const tbody = document.querySelector('#tableSatuanTambah tbody');
    if (!tbody) return;

    const unitTerkecil = getSatuanTerkecilNama();
    const hargaJualTerkecil = getNumericInputValue(document.getElementById('hargaJualTambah'));
    const barcodeTerkecil = document.getElementById('satuanTerkecilBarcode')?.value || '-';

    let html = '';
    if (unitTerkecil) {
        html += `
            <tr>
                <td><strong>${unitTerkecil}</strong></td>
                <td>1</td>
                <td>
                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" style="max-width:120px;" value="${hargaJualTerkecil}" readonly>
                </td>
                <td><code>${barcodeTerkecil || '-'}</code></td>
                <td class="text-center"><span class="badge bg-success">✓ Default</span></td>
                <td class="text-center"><span class="text-muted">-</span></td>
            </tr>
        `;
    }

    if (satuanListTambah.length === 0) {
        if (html) {
            tbody.innerHTML = html;
        } else {
            tbody.innerHTML = '<tr class="text-center text-muted"><td colspan="6"><em>Belum ada satuan konversi ditambahkan</em></td></tr>';
        }
        const dataInput = document.getElementById('satuanDataTambah');
        if (dataInput) dataInput.value = '[]';
        return;
    }

    satuanListTambah.forEach((item, index) => {
        html += `
            <tr>
                <td><strong>${item.nama_satuan}</strong></td>
                <td>${item.jumlah_konversi} ${unitTerkecil}</td>
                <td>
                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" style="max-width:120px;" value="${item.harga_jual}" oninput="updateHargaSatuanKP(${index}, this.value)">
                </td>
                <td><code>${item.barcode || '-'}</code></td>
                <td class="text-center">
                    ${item.is_default ? '<span class="badge bg-success">✓ Default</span>' : 
                    '<button type="button" class="btn btn-sm btn-outline-secondary" onclick="setDefaultSatuanKP(' + index + ')">Set Default</button>'}
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-danger" onclick="hapusSatuanKP(${index})" title="Hapus">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
    });
    tbody.innerHTML = html;
    
    // Update hidden input with satuan data
    const dataInput = document.getElementById('satuanDataTambah');
    if (dataInput) dataInput.value = JSON.stringify(satuanListTambah);
}

function updateHargaSatuanKP(index, value) {
    const parsed = window.POSRupiah ? window.POSRupiah.parse(value) : (parseFloat(value) || 0);
    if (satuanListTambah[index]) {
        satuanListTambah[index].harga_jual = parsed;
        const dataInput = document.getElementById('satuanDataTambah');
        if (dataInput) dataInput.value = JSON.stringify(satuanListTambah);
    }
}

function hapusSatuanKP(index) {
    const ask = (message, options) => {
        if (typeof showConfirmDialog === 'function') {
            return showConfirmDialog(message, options);
        }
        return Promise.resolve(confirm(message));
    };

    ask('Hapus satuan "' + satuanListTambah[index].nama_satuan + '"?', {
        title: 'Konfirmasi Hapus',
        confirmText: 'Ya, Hapus',
        tone: 'danger'
    }).then((confirmed) => {
        if (!confirmed) return;
        const wasDefault = satuanListTambah[index].is_default;
        satuanListTambah.splice(index, 1);

        if (wasDefault && satuanListTambah.length > 0) {
            satuanListTambah[0].is_default = 1;
        }

        renderSatuanTableKasirPintar();
    });
}

function setDefaultSatuanKP(index) {
    satuanListTambah.forEach((item, i) => {
        item.is_default = (i === index) ? 1 : 0;
    });
    renderSatuanTableKasirPintar();
}

function prepareFormSubmit() {
    const select = document.getElementById('satuanTerkecilSelect');
    const barcode = document.getElementById('satuanTerkecilBarcode');
    const hidNama = document.getElementById('hiddenSatuanTerkecilNama');
    const hidBar = document.getElementById('hiddenSatuanTerkecilBarcode');
    const dataTambah = document.getElementById('satuanDataTambah');

    if (hidNama) hidNama.value = select?.value || 'pcs';
    if (hidBar) hidBar.value = barcode?.value || '';
    if (dataTambah) dataTambah.value = JSON.stringify(satuanListTambah || []);
    return true;
}

// ==========================================================================
// 3. EDIT PRODUCT MULTISATUAN (INLINE TABLE & AJAX)
// ==========================================================================

function simpanSatuanKonversi(productId) {
    if (productId) {
        // Edit-product flow
        const inputNamaSatuan = document.querySelector('.inputNamaSatuanEdit[data-product-id="' + productId + '"]');
        const inputBarcode = document.querySelector('.inputBarcodeSatuanEdit[data-product-id="' + productId + '"]');
        const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
        const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
        
        if (!inputNamaSatuan || !inputJumlah || !inputHargaSatuan) return;
        
        const namaSatuan = inputNamaSatuan.value.trim();
        const barcode = inputBarcode ? inputBarcode.value.trim() : '';
        const jumlah = parseFloat(inputJumlah.value);
        const hargaSatuan = getNumericInputValue(inputHargaSatuan);

        if (!namaSatuan) { alert('Masukkan nama satuan'); inputNamaSatuan.focus(); return; }
        if (!jumlah || jumlah <= 0) { alert('Masukkan jumlah yang valid (minimal 1)'); inputJumlah.focus(); return; }
        if (!hargaSatuan || hargaSatuan <= 0) { alert('Harga tidak valid atau harga jual belum diinput'); return; }

        const existingRows = document.querySelectorAll('#tbodySatuanEditKP' + productId + ' tr');
        for (let row of existingRows) {
            const satuanName = row.querySelector('td:first-child')?.textContent.trim();
            if (satuanName && satuanName.toLowerCase() === namaSatuan.toLowerCase()) {
                alert('Satuan dengan nama ini sudah ditambahkan');
                return;
            }
        }

        fetch('add_satuan_to_product.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'produk_id=' + productId + '&nama_satuan=' + encodeURIComponent(namaSatuan) + '&barcode=' + encodeURIComponent(barcode) + '&konversi=' + jumlah + '&harga_jual=' + hargaSatuan
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                reloadSatuanTableEditKP(productId);
                inputNamaSatuan.value = '';
                if (inputBarcode) inputBarcode.value = '';
                inputJumlah.value = '';
                inputHargaSatuan.value = '';
                inputHargaSatuan.removeAttribute('data-manual');
                inputNamaSatuan.focus();
            } else {
                alert(data.message || 'Gagal menambah satuan');
            }
        })
        .catch(error => { console.error('Error:', error); alert('Terjadi kesalahan saat menambah satuan'); });
    } else {
        // Add-product flow
        const namaSatuan = document.getElementById('inputNamaSatuan').value.trim();
        const jumlahKonversi = parseFloat(document.getElementById('inputJumlahKonversi').value);
        const hargaJual = parseFloat(document.getElementById('inputHargaSatuan').value);
        const barcode = document.getElementById('inputBarcodeSatuan').value.trim();
        const unitTerkecil = getSatuanTerkecilNama();

        if (!unitTerkecil) { alert('Pilih satuan terkecil terlebih dahulu'); document.getElementById('satuanTerkecilSelect').focus(); return; }
        if (!parseFloat(document.getElementById('hargaJualTambah').value)) { alert('Harga jual produk wajib diisi'); document.getElementById('hargaJualTambah').focus(); return; }

        if (!namaSatuan) { alert('Masukkan nama satuan'); document.getElementById('inputNamaSatuan').focus(); return; }
        if (!jumlahKonversi || jumlahKonversi <= 0) { alert('Masukkan jumlah yang valid'); document.getElementById('inputJumlahKonversi').focus(); return; }
        if (!hargaJual || hargaJual <= 0) { alert('Harga tidak valid. Pastikan Harga Jual produk sudah diisi'); return; }

        if (satuanListTambah.find(s => s.nama_satuan.toLowerCase() === namaSatuan.toLowerCase())) { alert('Satuan dengan nama "' + namaSatuan + '" sudah ada'); return; }

        satuanListTambah.push({ nama_satuan: namaSatuan, jumlah_konversi: jumlahKonversi, harga_jual: hargaJual, barcode: barcode, is_default: 0 });
        renderSatuanTableKasirPintar();

        document.getElementById('inputNamaSatuan').value = '';
        document.getElementById('inputJumlahKonversi').value = '';
        document.getElementById('inputHargaSatuan').value = '';
        document.getElementById('inputBarcodeSatuan').value = '';
        document.getElementById('inputNamaSatuan').focus();
    }
}

function reloadSatuanTableEditKP(productId) {
    fetch('get_product_satuan.php?produk_id=' + productId)
    .then(response => response.text())
    .then(html => {
        const tbody = document.getElementById('tbodySatuanEditKP' + productId);
        if (tbody) {
            tbody.innerHTML = html;
        }
        const mobTbody = document.getElementById('mobileSatuanTbody');
        if (mobTbody && window.currentMobileSatuanProductId == productId) {
            mobTbody.innerHTML = html;
        }
    })
    .catch(error => {
        console.error('Error:', error);
    });
}

function editHargaSatuanModal(psId, productId, satuanId, currentHarga) {
    console.log('editHargaSatuanModal called:', {psId, productId, satuanId, currentHarga});
    
    const newHarga = prompt('Edit harga satuan (Rp):', currentHarga);
    if (newHarga === null) return;
    
    const parsedHarga = window.POSRupiah ? window.POSRupiah.parse(newHarga) : (parseInt(newHarga) || 0);
    if (parsedHarga <= 0) {
        alert('Harga harus lebih dari 0');
        return;
    }
    
    const fetchBody = 'produk_id=' + productId + '&satuan_id=' + satuanId + '&harga_jual=' + parsedHarga;
    fetch('process_produk_satuan.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: fetchBody
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            reloadSatuanTableEditKP(productId);
        } else {
            alert(data.message || 'Gagal menyimpan harga satuan');
        }
    })
    .catch(error => {
        console.error('Fetch error:', error);
        alert('Terjadi kesalahan: ' + error.message);
    });
}

function hapusSatuanEditKP(psId, productId) {
    const ask = (message, options) => {
        if (typeof showConfirmDialog === 'function') {
            return showConfirmDialog(message, options);
        }
        return Promise.resolve(confirm(message));
    };

    ask('Hapus satuan ini?', {
        title: 'Konfirmasi Hapus',
        confirmText: 'Ya, Hapus',
        tone: 'danger'
    }).then((confirmed) => {
        if (!confirmed) return;

        fetch('delete_satuan_from_product.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + psId
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                reloadSatuanTableEditKP(productId);
            } else {
                alert(data.message || 'Gagal menghapus satuan');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan saat menghapus satuan');
        });
    });
}

function simpanSatuanKonversiEdit(productId) {
    const inputNamaSatuan = document.querySelector('.inputNamaSatuanEdit[data-product-id="' + productId + '"]');
    const inputBarcode = document.querySelector('.inputBarcodeSatuanEdit[data-product-id="' + productId + '"]');
    const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
    const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');

    if (!inputNamaSatuan || !inputJumlah || !inputHargaSatuan) return;

    const namaSatuan = inputNamaSatuan.value.trim();
    const barcode = inputBarcode ? inputBarcode.value.trim() : '';
    const jumlah = parseFloat(inputJumlah.value);
    const hargaSatuan = getNumericInputValue(inputHargaSatuan);

    if (!namaSatuan) { alert('Masukkan nama satuan'); inputNamaSatuan.focus(); return; }
    if (!jumlah || jumlah <= 0) { alert('Masukkan jumlah yang valid (minimal 1)'); inputJumlah.focus(); return; }
    if (!hargaSatuan || hargaSatuan <= 0) { alert('Harga tidak valid atau harga jual belum diinput'); return; }
    if (!barcode) { alert('Barcode WAJIB diisi untuk satuan konversi!\nBarcode harus berbeda dari barcode produk utama.'); inputBarcode.focus(); return; }

    fetch('add_satuan_to_product.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'produk_id=' + productId +
              '&nama_satuan=' + encodeURIComponent(namaSatuan) +
              '&barcode=' + encodeURIComponent(barcode) +
              '&konversi=' + jumlah +
              '&harga_jual=' + hargaSatuan
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            reloadSatuanTableEditKP(productId);
            inputNamaSatuan.value = '';
            if (inputBarcode) inputBarcode.value = '';
            inputJumlah.value = '';
            inputHargaSatuan.value = '';
        } else {
            alert(data.message || 'Gagal menambah satuan');
        }
    })
    .catch(() => alert('Terjadi kesalahan saat menambah satuan'));
}

function setDefaultSatuanEditKP(psId, productId) {
    fetch('set_default_satuan.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'id=' + psId
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            reloadSatuanTableEditKP(productId);
        } else {
            alert(data.message || 'Gagal set default');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Terjadi kesalahan saat set default');
    });
}

function simpanHargaSatuanEdit(productId, satuanId) {
    const input = document.querySelector('.harga-satuan-edit[data-product-id="' + productId + '"][data-satuan-id="' + satuanId + '"]');
    if (!input) return;
    const harga = getNumericInputValue(input);
    if (harga <= 0) { alert('Harga satuan tidak valid'); input.focus(); return; }

    fetch('process_produk_satuan.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'produk_id=' + productId + '&satuan_id=' + satuanId + '&harga_jual=' + harga
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            reloadSatuanTableEditKP(productId);
        } else {
            alert(data.message || 'Gagal menyimpan harga satuan');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Terjadi kesalahan saat menyimpan harga satuan');
    });
}

function updateSatuanTerkecilDisplay() {
    const select = document.getElementById('satuanTerkecilSelect');
    const label = document.getElementById('labelSatuanTerkecil');
    const hiddenNama = document.getElementById('hiddenSatuanTerkecilNama');
    if (label && select) {
        label.textContent = select.value || 'pcs';
    }
    if (hiddenNama && select) {
        hiddenNama.value = select.value || '';
    }
    renderSatuanTableKasirPintar();
}

function updateSatuanTerkecilDisplayEdit(productId) {
    const select = document.querySelector('.satuanTerkecilSelectEdit[data-product-id="' + productId + '"]');
    const label = document.getElementById('labelSatuanTerkecilEdit' + productId);
    if (label && select) {
        label.textContent = select.value || 'pcs';
    }
}

// ==========================================================================
// 4. CATEGORY MODAL (TAMBAH KATEGORI GLOBAL)
// ==========================================================================
let targetKategoriSelect = '';

function openTambahKategoriModal(selectId) {
    targetKategoriSelect = selectId;
    
    const modalEl = document.getElementById('modalTambahKategoriGlobal');
    if (!modalEl) return;

    const modal = new bootstrap.Modal(modalEl, {
        backdrop: true,
        keyboard: true
    });
    
    modalEl.addEventListener('shown.bs.modal', function() {
        const backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 0) {
            const lastBackdrop = backdrops[backdrops.length - 1];
            lastBackdrop.style.zIndex = '1059';
        }
    }, { once: true });
    
    modal.show();
}

function simpanKategoriBaru() {
    const namaInput = document.getElementById('namaKategoriBaru');
    const deskInput = document.getElementById('deskripsiKategoriBaru');
    if (!namaInput) return;

    const namaKategori = namaInput.value.trim();
    const deskripsi = deskInput ? deskInput.value.trim() : '';
    
    if (!namaKategori) {
        alert('Nama kategori harus diisi');
        namaInput.focus();
        return;
    }
    
    fetch('add_kategori.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'nama=' + encodeURIComponent(namaKategori) + '&deskripsi=' + encodeURIComponent(deskripsi)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            if (targetKategoriSelect) {
                const dropdown = document.getElementById(targetKategoriSelect);
                if (dropdown) {
                    const option = document.createElement('option');
                    option.value = data.id;
                    option.textContent = namaKategori;
                    option.selected = true;
                    dropdown.appendChild(option);
                }
            }
            
            document.getElementById('formTambahKategori')?.reset();
            const modalEl = document.getElementById('modalTambahKategoriGlobal');
            const modal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
            if (modal) modal.hide();
            
            setTimeout(() => {
                const dropdown = document.getElementById(targetKategoriSelect);
                if (dropdown) dropdown.focus();
            }, 300);
            
            alert('Kategori "' + namaKategori + '" berhasil ditambahkan');
        } else {
            alert(data.message || 'Gagal menambah kategori');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Terjadi kesalahan: ' + error.message);
    });
}

// ==========================================================================
// 5. HELPER UTILITIES: HARGA PER KG, CODE GENERATOR, BARCODE GENERATOR
// ==========================================================================

function extractKgFromName(productName) {
    const match = productName.match(/(\d+(?:\.\d+)?)\s*kg/i);
    return match ? parseFloat(match[1]) : null;
}

function updatePricePerKgDisplay(productId) {
    const hargaBeliInput = document.querySelector('.harga-beli-input[data-product-id="' + productId + '"]');
    const infoElement = document.getElementById('hargaPerKgEdit' + productId);
    if (!hargaBeliInput || !infoElement) return;

    const editRow = document.getElementById('edit-row-' + productId);
    if (!editRow) return;

    const namaInput = editRow.querySelector('input[name="nama"]');
    const productName = namaInput ? namaInput.value : '';
    const modalPrice = getNumericInputValue(hargaBeliInput);

    const kg = extractKgFromName(productName);
    if (kg && kg > 0 && modalPrice > 0) {
        const pricePerKg = modalPrice / kg;
        infoElement.innerHTML = 'Per 1kg: <strong>Rp ' + 
            pricePerKg.toLocaleString('id-ID', {minimumFractionDigits: 0, maximumFractionDigits: 0}) + 
            '</strong>';
        infoElement.style.display = 'block';
    } else {
        infoElement.innerHTML = '';
        infoElement.style.display = 'none';
    }
}

function updatePricePerKgDisplayEdit() {
    const namaInput = document.querySelector('input[name="nama"]');
    const hargaBeliInput = document.getElementById('hargaBeliEdit');
    const infoElement = document.getElementById('hargaPerKgInfoEdit');
    if (!namaInput || !hargaBeliInput || !infoElement) return;

    const productName = namaInput.value;
    const modalPrice = getNumericInputValue(hargaBeliInput);

    const kg = extractKgFromName(productName);
    if (kg && kg > 0 && modalPrice > 0) {
        const pricePerKg = modalPrice / kg;
        infoElement.innerHTML = 'Per 1kg: <strong>Rp ' + 
            pricePerKg.toLocaleString('id-ID', {minimumFractionDigits: 0, maximumFractionDigits: 0}) + 
            '</strong>';
        infoElement.style.display = 'block';
    } else {
        infoElement.innerHTML = '';
        infoElement.style.display = 'none';
    }
}

function requestGeneratedProductCode(silent = false) {
    return fetch('generate_product_code.php')
        .then(response => {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        })
        .then(data => {
            if (data.success && data.kode) return data.kode;
            throw new Error(data.message || 'Gagal generate kode');
        })
        .catch(error => {
            console.error('Generate kode produk gagal:', error);
            if (!silent) alert('Gagal membuat kode produk otomatis. Silakan coba lagi.');
            return null;
        });
}

function autoGenerateProductCode(buttonElement) {
    const wrapper = buttonElement ? buttonElement.closest('.input-group') : null;
    if (!wrapper) { alert('Input kode tidak ditemukan'); return; }

    const kodeInput = wrapper.querySelector('input[name="kode"]');
    if (!kodeInput) { alert('Input kode tidak ditemukan'); return; }

    const originalText = buttonElement.textContent;
    buttonElement.disabled = true;
    buttonElement.textContent = '...';

    requestGeneratedProductCode(false)
        .then(kode => {
            if (kode) kodeInput.value = kode;
        })
        .finally(() => {
            buttonElement.disabled = false;
            buttonElement.textContent = originalText;
        });
}

function requestGeneratedProductBarcode(silent = false) {
    return fetch('generate_product_barcode.php')
        .then(response => {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        })
        .then(data => {
            if (data.success && data.barcode) return data.barcode;
            throw new Error(data.message || 'Gagal generate barcode');
        })
        .catch(error => {
            console.error('Generate barcode produk gagal:', error);
            if (!silent) alert('Gagal membuat barcode otomatis. Silakan coba lagi.');
            return null;
        });
}

function autoGenerateProductBarcode(buttonElement) {
    const wrapper = buttonElement ? buttonElement.closest('.input-group') : null;
    if (!wrapper) { alert('Input barcode tidak ditemukan'); return; }

    const barcodeInput = wrapper.querySelector('input[name="barcode"]');
    if (!barcodeInput) { alert('Input barcode tidak ditemukan'); return; }

    const originalText = buttonElement.textContent;
    buttonElement.disabled = true;
    buttonElement.textContent = '...';

    requestGeneratedProductBarcode(false)
        .then(barcode => {
            if (barcode) barcodeInput.value = barcode;
        })
        .finally(() => {
            buttonElement.disabled = false;
            buttonElement.textContent = originalText;
        });
}

// ==========================================================================
// 6. MOBILE INTERACTIVE LOGIC (KASIR PINTAR STYLE)
// ==========================================================================
let activeMobileKategoriId = window.POS_ACTIVE_KATEGORI_ID || '';
let currentSheetProductId = null;
let currentSheetProductName = '';
let currentSheetIsActive = 1;

let currentMobileSatuanProductId = null;
let currentMobileSatuanProductName = '';
let currentMobileSatuanBaseBarcode = '';
let currentMobileSatuanDefaultUnit = 'pcs';
let currentMobileSatuanBasePrice = 0;
window.currentMobileSatuanProductId = null;

function escapeHtmlProducts(str) {
    return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function escapeJsSingleQuoted(str) {
    return String(str == null ? '' : str)
        .replace(/\\/g, '\\\\')
        .replace(/'/g, "\\'");
}

function getInitialsClient(nama) {
    const parts = String(nama || '').trim().split(/\s+/).filter(Boolean);
    if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
    return (String(nama || 'BR').slice(0, 2)).toUpperCase();
}

function formatRpNum(n) {
    return Math.round(Number(n) || 0).toLocaleString('id-ID');
}

function renderDesktopProductsRows(items) {
    const tbody = document.getElementById('desktopProductTableBody');
    if (!tbody) return;
    if (!Array.isArray(items) || items.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-center">Tidak ada produk</td></tr>';
        return;
    }
    tbody.innerHTML = items.map(row => {
        const id = Number(row.id);
        const isActive = Number(row.is_active) === 1;
        const nextStatus = isActive ? 0 : 1;
        const namaEsc = escapeHtmlProducts(row.nama);
        const namaJs = escapeHtmlProducts(escapeJsSingleQuoted(row.nama));
        return `<tr id="row-${id}">` +
            `<td>${escapeHtmlProducts(row.kode)}</td>` +
            `<td>${escapeHtmlProducts(row.kode_bar || '-')}</td>` +
            `<td>${namaEsc}</td>` +
            `<td>${escapeHtmlProducts(row.kategori_nama || '-')}</td>` +
            `<td>${escapeHtmlProducts(row.satuan_default || '-')}</td>` +
            `<td>Rp ${formatRpNum(row.harga_beli)}</td>` +
            `<td>Rp ${formatRpNum(row.harga_jual)}</td>` +
            `<td>${Number(row.stok || 0)}</td>` +
            `<td class="text-nowrap">` +
                `<div class="btn-group mb-1">` +
                    `<a class="btn btn-warning btn-sm" href="edit_product.php?id=${id}" title="Edit"><i class="fas fa-edit"></i></a>` +
                    `<button type="button" class="btn btn-danger btn-sm" onclick="hapusProduk(${id})" title="Hapus"><i class="fas fa-trash"></i></button>` +
                `</div> ` +
                `<button type="button" class="btn btn-sm px-2 py-1 text-nowrap ${isActive ? 'btn-outline-success' : 'btn-outline-secondary'}" style="font-size: 0.75rem;" onclick="toggleStatusProduk(${id}, ${nextStatus}, '${namaJs}')" title="${isActive ? 'Nonaktifkan produk' : 'Aktifkan produk'}">` +
                    `<i class="fas ${isActive ? 'fa-toggle-on' : 'fa-toggle-off'} me-1"></i> ${isActive ? 'Aktif' : 'Nonaktif'}` +
                `</button>` +
            `</td>` +
        `</tr>`;
    }).join('');
}

function renderMobileProductsCards(items) {
    const listEl = document.getElementById('mobileProductList');
    const emptyEl = document.getElementById('mobileEmptyState');
    if (!listEl) return;

    listEl.querySelectorAll('.mobile-prod-item').forEach(el => el.remove());

    if (!Array.isArray(items) || items.length === 0) {
        if (emptyEl) emptyEl.style.display = 'block';
        return;
    }
    if (emptyEl) emptyEl.style.display = 'none';

    const html = items.map(row => {
        const id = Number(row.id);
        const isActive = Number(row.is_active) === 1;
        const stokVal = Number(row.stok || 0);
        const stockClass = stokVal <= 0 ? 'stock-empty' : (stokVal <= 5 ? 'stock-warning' : '');
        const codeDisplay = row.kode_bar ? row.kode_bar : row.kode;
        const satuan = row.satuan_default || 'pcs';
        const katName = row.kategori_nama || '';
        return `<div class="mobile-prod-item" id="mobile-item-${id}"` +
            ` data-id="${id}"` +
            ` data-nama="${escapeHtmlProducts(row.nama)}"` +
            ` data-kode="${escapeHtmlProducts(row.kode)}"` +
            ` data-barcode="${escapeHtmlProducts(row.kode_bar || '')}"` +
            ` data-kategori="${escapeHtmlProducts(katName || '-')}"` +
            ` data-kategori-id="${escapeHtmlProducts(row.kategori_id || '')}"` +
            ` data-satuan="${escapeHtmlProducts(satuan)}"` +
            ` data-stok="${stokVal}"` +
            ` data-harga-beli="${Number(row.harga_beli || 0)}"` +
            ` data-harga-jual="${Number(row.harga_jual || 0)}"` +
            ` data-is-active="${isActive ? '1' : '0'}"` +
            ` onclick="openMobileActionSheet(this)">` +
            `<div class="prod-avatar">${escapeHtmlProducts(getInitialsClient(row.nama))}</div>` +
            `<div class="prod-info">` +
                `<div class="prod-title">${escapeHtmlProducts(row.nama)}</div>` +
                `<div class="prod-code">${escapeHtmlProducts(codeDisplay)}${katName ? ' &bull; ' + escapeHtmlProducts(katName) : ''}</div>` +
                `<div class="d-flex flex-wrap gap-1 align-items-center">` +
                    `<span class="badge-hrg-dasar">Beli Rp ${formatRpNum(row.harga_beli)}</span>` +
                    `${!isActive ? '<span class="badge bg-secondary" style="font-size: 10px;">Nonaktif</span>' : ''}` +
                `</div>` +
            `</div>` +
            `<div class="prod-meta-right">` +
                `<div class="prod-stock ${stockClass}">${formatRpNum(stokVal)} ${escapeHtmlProducts(satuan)}</div>` +
                `<div class="prod-price">Rp ${formatRpNum(row.harga_jual)}</div>` +
            `</div>` +
        `</div>`;
    }).join('');

    if (emptyEl) {
        emptyEl.insertAdjacentHTML('beforebegin', html);
    } else {
        listEl.insertAdjacentHTML('beforeend', html);
    }
}

function renderPaginationControls(p) {
    if (!p) return;
    const countBadge = document.getElementById('productCountBadge');
    const rangeInfo = document.getElementById('productRangeInfo');
    const desktopSummary = document.getElementById('desktopPageSummary');
    const desktopList = document.getElementById('desktopPaginationList');
    const mobileSummary = document.getElementById('mobilePageSummary');
    const mobilePrev = document.getElementById('mobilePrevPageBtn');
    const mobileNext = document.getElementById('mobileNextPageBtn');

    if (countBadge) countBadge.textContent = 'Total Produk: ' + Number(p.total_all || 0);
    if (rangeInfo) rangeInfo.textContent = `Menampilkan ${p.from}–${p.to} dari ${p.total} produk`;
    if (desktopSummary) desktopSummary.textContent = `Halaman ${p.page} dari ${p.total_pages}`;
    if (mobileSummary) mobileSummary.textContent = `Hal ${p.page}/${p.total_pages} (${p.total})`;
    if (mobilePrev) mobilePrev.disabled = p.page <= 1;
    if (mobileNext) mobileNext.disabled = p.page >= p.total_pages;
    const perPageSel = document.getElementById('perPageSelect');
    if (perPageSel && String(perPageSel.value) !== String(p.per_page)) perPageSel.value = String(p.per_page);
    const mobPerPageSel = document.getElementById('mobilePerPageSelect');
    if (mobPerPageSel && String(mobPerPageSel.value) !== String(p.per_page)) mobPerPageSel.value = String(p.per_page);

    if (desktopList) {
        const cur = Number(p.page || 1);
        const tot = Number(p.total_pages || 1);
        const itemsHtml = [];
        itemsHtml.push(`<li class="page-item ${cur <= 1 ? 'disabled' : ''}"><button type="button" class="page-link" onclick="goToProductsPage(${cur - 1})">&laquo; Prev</button></li>`);

        const start = Math.max(1, cur - 2);
        const end = Math.min(tot, cur + 2);
        if (start > 1) {
            itemsHtml.push(`<li class="page-item"><button type="button" class="page-link" onclick="goToProductsPage(1)">1</button></li>`);
            if (start > 2) itemsHtml.push(`<li class="page-item disabled"><span class="page-link">...</span></li>`);
        }
        for (let i = start; i <= end; i++) {
            itemsHtml.push(`<li class="page-item ${i === cur ? 'active' : ''}"><button type="button" class="page-link" onclick="goToProductsPage(${i})">${i}</button></li>`);
        }
        if (end < tot) {
            if (end < tot - 1) itemsHtml.push(`<li class="page-item disabled"><span class="page-link">...</span></li>`);
            itemsHtml.push(`<li class="page-item"><button type="button" class="page-link" onclick="goToProductsPage(${tot})">${tot}</button></li>`);
        }
        itemsHtml.push(`<li class="page-item ${cur >= tot ? 'disabled' : ''}"><button type="button" class="page-link" onclick="goToProductsPage(${cur + 1})">Next &raquo;</button></li>`);
        desktopList.innerHTML = itemsHtml.join('');
    }
}

let activeProductsFetchSeq = 0;
async function fetchProductsPage(overrides) {
    const state = Object.assign({
        page: 1,
        per_page: 50,
        q: '',
        kategori_filter: '',
        status_filter: '',
        sort: 'terbaru'
    }, window.POS_PRODUCTS_STATE || {}, overrides || {});

    const seq = ++activeProductsFetchSeq;
    const params = new URLSearchParams();
    params.set('page', String(state.page || 1));
    params.set('per_page', String(state.per_page || 50));
    if (state.q) params.set('q', state.q);
    if (state.kategori_filter !== '' && state.kategori_filter !== undefined && state.kategori_filter !== null) {
        params.set('kategori_filter', String(state.kategori_filter));
    }
    if (state.status_filter !== '' && state.status_filter !== undefined && state.status_filter !== null) {
        params.set('status_filter', String(state.status_filter));
    }
    if (state.sort) params.set('sort', state.sort);

    try {
        const resp = await fetch('products_api.php?' + params.toString(), { cache: 'no-store' });
        const data = await resp.json();
        if (seq !== activeProductsFetchSeq || !data || !data.success) return;

        window.POS_PRODUCTS_STATE = Object.assign({}, state, data.pagination || {});
        renderDesktopProductsRows(data.items || []);
        renderMobileProductsCards(data.items || []);
        renderPaginationControls(data.pagination);

        try {
            const url = new URL(window.location.href);
            ['page', 'per_page', 'q', 'kategori_filter', 'status_filter', 'sort'].forEach(k => {
                if (state[k] !== '' && state[k] !== undefined && state[k] !== null && !(k === 'page' && Number(state[k]) === 1) && !(k === 'per_page' && Number(state[k]) === 50)) {
                    url.searchParams.set(k, String(state[k]));
                } else {
                    url.searchParams.delete(k);
                }
            });
            history.replaceState(null, '', url.toString());
        } catch (e) {}
    } catch (err) {
        console.error('Gagal memuat data produk:', err);
    }
}

function goToProductsPage(page) {
    const st = window.POS_PRODUCTS_STATE || { page: 1, total_pages: 1 };
    const target = Math.max(1, Math.min(Number(st.total_pages || 1), Number(page || 1)));
    if (target === Number(st.page) && document.getElementById('desktopProductTableBody')?.children.length > 0) {
        return;
    }
    fetchProductsPage({ page: target });
}

let productsSearchDebounceTimer = null;
function scheduleProductsServerSearch(queryVal) {
    clearTimeout(productsSearchDebounceTimer);
    productsSearchDebounceTimer = setTimeout(() => {
        fetchProductsPage({ page: 1, q: String(queryVal || '').trim() });
    }, 300);
}

window.goToProductsPage = goToProductsPage;
window.fetchProductsPage = fetchProductsPage;

function filterKategoriMobile(katId) {
    activeMobileKategoriId = (katId !== undefined && katId !== null) ? String(katId) : '';

    const scrollBox = document.getElementById('mobileCategoryScroll');
    document.querySelectorAll('#mobileCategoryScroll .mobile-pill').forEach(pill => {
        const pId = pill.getAttribute('data-kategori-id') || '';
        if (pId === activeMobileKategoriId) {
            pill.classList.add('active');
            if (scrollBox) {
                try {
                    const targetLeft = pill.offsetLeft - (scrollBox.clientWidth / 2) + (pill.offsetWidth / 2);
                    scrollBox.scrollTo({ left: Math.max(0, targetLeft), behavior: 'smooth' });
                } catch (e) {}
            }
        } else {
            pill.classList.remove('active');
        }
    });

    const katSelect = document.getElementById('kategoriFilter');
    if (katSelect) katSelect.value = activeMobileKategoriId;
    const mobKatSelect = document.getElementById('mobileFilterKategori');
    if (mobKatSelect) mobKatSelect.value = activeMobileKategoriId;

    fetchProductsPage({ page: 1, kategori_filter: activeMobileKategoriId });
}

function filterMobileProductsClientSide() {
    const mobileSearchInput = document.getElementById('mobileProductSearch');
    scheduleProductsServerSearch(mobileSearchInput ? mobileSearchInput.value : '');
}

function openMobileActionSheet(element) {
    const id = element.getAttribute('data-id');
    const nama = element.getAttribute('data-nama') || '';
    const kode = element.getAttribute('data-kode') || '';
    const barcode = element.getAttribute('data-barcode') || '';
    const stok = element.getAttribute('data-stok') || '0';
    const satuan = element.getAttribute('data-satuan') || 'pcs';
    const isActive = parseInt(element.getAttribute('data-is-active') || '1');
    const initials = element.querySelector('.prod-avatar') ? element.querySelector('.prod-avatar').textContent : 'PR';

    currentSheetProductId = id;
    currentSheetProductName = nama;
    currentSheetIsActive = isActive;

    const avatarEl = document.getElementById('sheetProdAvatar');
    const titleEl = document.getElementById('sheetProdTitle');
    const subEl = document.getElementById('sheetProdSub');
    const btnEdit = document.getElementById('sheetBtnEdit');
    const btnSatuan = document.getElementById('sheetBtnSatuan');
    const btnToggle = document.getElementById('sheetBtnToggleStatus');
    const toggleIcon = document.getElementById('sheetToggleIcon');
    const toggleText = document.getElementById('sheetToggleText');
    const btnDelete = document.getElementById('sheetBtnDelete');

    if (avatarEl) avatarEl.textContent = initials;
    if (titleEl) titleEl.textContent = nama;
    if (subEl) {
        const codeDisplay = barcode ? barcode : kode;
        subEl.textContent = 'Kode: ' + codeDisplay + ' | Stok: ' + Number(stok).toLocaleString('id-ID') + ' ' + satuan;
    }

    const kategori = element.getAttribute('data-kategori') || '-';
    const hrgBeli = parseFloat(element.getAttribute('data-harga-beli') || '0');
    const hrgJual = parseFloat(element.getAttribute('data-harga-jual') || '0');

    const dtKode = document.getElementById('sheetDetailKode');
    const dtBarcode = document.getElementById('sheetDetailBarcode');
    const dtKategori = document.getElementById('sheetDetailKategori');
    const dtSatuan = document.getElementById('sheetDetailSatuan');
    const dtHargaBeli = document.getElementById('sheetDetailHargaBeli');
    const dtHargaJual = document.getElementById('sheetDetailHargaJual');
    const dtStok = document.getElementById('sheetDetailStok');
    const dtStatus = document.getElementById('sheetDetailStatus');

    function formatMultiUnitStockDisplay(rawStok, baseSatuan, satuanList) {
        const sVal = Number(rawStok) || 0;
        const baseStr = Number(sVal).toLocaleString('id-ID') + ' ' + baseSatuan;
        if (Array.isArray(satuanList) && satuanList.length > 0) {
            const largeUnits = satuanList
                .filter(u => Number(u.konversi || 1) > 1 && u.nama_satuan)
                .sort((a, b) => Number(b.konversi) - Number(a.konversi));
            if (largeUnits.length > 0 && sVal > 0) {
                let rem = sVal;
                const parts = [];
                for (let i = 0; i < largeUnits.length; i++) {
                    const conv = Number(largeUnits[i].konversi);
                    if (conv > 1 && rem >= conv) {
                        const cnt = Math.floor(rem / conv);
                        rem = Math.round((rem - cnt * conv) * 100) / 100;
                        parts.push(cnt.toLocaleString('id-ID') + ' ' + largeUnits[i].nama_satuan);
                    }
                }
                if (parts.length > 0) {
                    if (rem > 0.0001) {
                        parts.push(Number(rem).toLocaleString('id-ID') + ' ' + baseSatuan);
                    }
                    return parts.join(' ');
                }
            }
        }
        const bLow = String(baseSatuan || '').toLowerCase();
        if ((bLow === 'gram' || bLow === 'gr' || bLow === 'g') && sVal >= 1000) {
            const kg = Math.floor(sVal / 1000);
            const rem = Math.round((sVal - kg * 1000) * 100) / 100;
            return kg.toLocaleString('id-ID') + 'kg' + (rem > 0.0001 ? (' ' + rem.toLocaleString('id-ID') + baseSatuan) : '');
        }
        return baseStr;
    }

    const baseStokDisplay = formatMultiUnitStockDisplay(stok, satuan, null);
    if (subEl) {
        const codeDisplay = barcode ? barcode : kode;
        subEl.textContent = 'Kode: ' + codeDisplay + ' | Stok: ' + baseStokDisplay;
    }
    if (dtKode) dtKode.textContent = kode || '-';
    if (dtBarcode) dtBarcode.textContent = barcode ? barcode : '-';
    if (dtKategori) dtKategori.textContent = kategori;
    if (dtSatuan) dtSatuan.textContent = satuan;
    if (dtHargaBeli) dtHargaBeli.textContent = 'Rp ' + Number(hrgBeli).toLocaleString('id-ID');
    if (dtHargaJual) dtHargaJual.textContent = 'Rp ' + Number(hrgJual).toLocaleString('id-ID');
    if (dtStok) dtStok.textContent = baseStokDisplay;

    window.__prodUnitDetailCache = window.__prodUnitDetailCache || {};
    const applyMultiUnitStock = function(sList) {
        if (currentSheetProductId !== id) return;
        const formatted = formatMultiUnitStockDisplay(stok, satuan, sList);
        if (dtStok) {
            dtStok.textContent = formatted;
        }
        if (subEl) {
            const codeDisplay = barcode ? barcode : kode;
            subEl.textContent = 'Kode: ' + codeDisplay + ' | Stok: ' + formatted;
        }
    };
    if (window.__prodUnitDetailCache[id]) {
        applyMultiUnitStock(window.__prodUnitDetailCache[id]);
    } else if (id > 0) {
        fetch('../../api/get_produk_detail.php?id=' + encodeURIComponent(id), { credentials: 'same-origin' })
            .then(r => r.ok ? r.json() : null)
            .then(d => {
                const sList = (d && d.success)
                    ? (Array.isArray(d.satuan_list) ? d.satuan_list : (d.data && Array.isArray(d.data.satuan_list) ? d.data.satuan_list : null))
                    : null;
                if (sList) {
                    window.__prodUnitDetailCache[id] = sList;
                    applyMultiUnitStock(sList);
                }
            })
            .catch(() => {});
    }
    if (dtStatus) {
        dtStatus.textContent = isActive === 1 ? 'Aktif' : 'Nonaktif';
        dtStatus.className = isActive === 1 ? 'badge bg-success' : 'badge bg-secondary';
    }

    if (btnEdit) btnEdit.href = 'edit_product.php?id=' + id;
    if (btnSatuan) {
        btnSatuan.href = '#';
        btnSatuan.onclick = function(e) {
            e.preventDefault();
            const sheetModal = bootstrap.Modal.getInstance(document.getElementById('modalMobileProductActionSheet'));
            if (sheetModal) sheetModal.hide();
            setTimeout(() => {
                const hrgJual = parseFloat(element.getAttribute('data-harga-jual') || '0');
                bukaModalKelolaSatuanMobile(id, nama, barcode || kode, satuan, hrgJual);
            }, 250);
        };
    }

    if (toggleIcon && toggleText) {
        if (isActive === 1) {
            toggleIcon.className = 'fas fa-toggle-on text-primary me-3';
            toggleText.textContent = 'Nonaktifkan Produk';
        } else {
            toggleIcon.className = 'fas fa-toggle-off text-secondary me-3';
            toggleText.textContent = 'Aktifkan Produk';
        }
    }

    if (btnToggle) {
        btnToggle.onclick = function() {
            const sheetModal = bootstrap.Modal.getInstance(document.getElementById('modalMobileProductActionSheet'));
            if (sheetModal) sheetModal.hide();
            setTimeout(() => {
                toggleStatusProduk(id, isActive === 1 ? 0 : 1, nama);
            }, 300);
        };
    }

    if (btnDelete) {
        btnDelete.onclick = function() {
            const sheetModal = bootstrap.Modal.getInstance(document.getElementById('modalMobileProductActionSheet'));
            if (sheetModal) sheetModal.hide();
            setTimeout(() => {
                hapusProduk(id);
            }, 300);
        };
    }

    const modal = new bootstrap.Modal(document.getElementById('modalMobileProductActionSheet'));
    modal.show();
}

function bukaModalKelolaSatuanMobile(productId, nama, barcode, satuan, hargaJual) {
    currentMobileSatuanProductId = productId;
    window.currentMobileSatuanProductId = productId;
    currentMobileSatuanProductName = nama;
    currentMobileSatuanBaseBarcode = barcode || '';
    currentMobileSatuanDefaultUnit = satuan || 'pcs';
    currentMobileSatuanBasePrice = parseFloat(hargaJual) || 0;

    // Reset input form
    const inputNama = document.getElementById('mobSatuanNama');
    const inputBarcode = document.getElementById('mobSatuanBarcode');
    const inputIsi = document.getElementById('mobSatuanIsi');
    const inputHarga = document.getElementById('mobSatuanHarga');

    if (inputNama) inputNama.value = '';
    if (inputBarcode) inputBarcode.value = '';
    if (inputIsi) inputIsi.value = '';
    if (inputHarga) inputHarga.value = '';

    // Update header modal
    const nameEl = document.getElementById('mobSatuanNamaProduk');
    if (nameEl) nameEl.textContent = nama;
    const subEl = document.getElementById('mobSatuanSubProduk');
    if (subEl) {
        subEl.textContent = 'Satuan Terkecil: ' + currentMobileSatuanDefaultUnit + ' | Harga: Rp ' + Number(currentMobileSatuanBasePrice).toLocaleString('id-ID');
    }

    // Muat daftar satuan
    reloadDaftarSatuanMobile(productId);

    // Buka modal
    const modalEl = document.getElementById('modalMobileKelolaSatuan');
    if (modalEl) {
        const bsModal = new bootstrap.Modal(modalEl);
        bsModal.show();
    }
}

function reloadDaftarSatuanMobile(productId) {
    const tbody = document.getElementById('mobileSatuanTbody');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Memuat daftar satuan...</td></tr>';
    fetch('get_product_satuan.php?produk_id=' + productId)
    .then(response => response.text())
    .then(html => {
        tbody.innerHTML = html;
        const deskTbody = document.getElementById('tbodySatuanEditKP' + productId);
        if (deskTbody) deskTbody.innerHTML = html;
    })
    .catch(err => {
        console.error(err);
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-2">Gagal memuat daftar satuan</td></tr>';
    });
}

function autoCalculateMobHarga() {
    const isi = parseFloat(document.getElementById('mobSatuanIsi')?.value) || 0;
    const hargaInput = document.getElementById('mobSatuanHarga');
    if (isi > 0 && currentMobileSatuanBasePrice > 0 && hargaInput) {
        hargaInput.value = Math.round(isi * currentMobileSatuanBasePrice);
    }
}

function simpanSatuanKonversiMobile() {
    const nama = (document.getElementById('mobSatuanNama')?.value || '').trim();
    const barcode = (document.getElementById('mobSatuanBarcode')?.value || '').trim();
    const isi = parseFloat(document.getElementById('mobSatuanIsi')?.value) || 0;
    const harga = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('mobSatuanHarga')?.value) : (parseFloat(document.getElementById('mobSatuanHarga')?.value) || 0);
    const btn = document.getElementById('btnTambahSatuanMob');

    if (!currentMobileSatuanProductId) {
        alert('Produk tidak valid.');
        return;
    }
    if (!nama) {
        alert('Nama satuan harus diisi (contoh: Dus, Karton)');
        document.getElementById('mobSatuanNama')?.focus();
        return;
    }
    if (!barcode) {
        alert('Barcode satuan konversi WAJIB diisi & berbeda dari barcode utama!');
        document.getElementById('mobSatuanBarcode')?.focus();
        return;
    }
    if (barcode === currentMobileSatuanBaseBarcode) {
        alert('Barcode satuan konversi tidak boleh sama dengan barcode produk utama!');
        document.getElementById('mobSatuanBarcode')?.focus();
        return;
    }
    if (isi <= 1) {
        alert('Nilai isi satuan konversi harus lebih besar dari 1 (satuan lebih besar)');
        document.getElementById('mobSatuanIsi')?.focus();
        return;
    }
    if (harga <= 0) {
        alert('Harga jual satuan konversi harus lebih dari 0');
        document.getElementById('mobSatuanHarga')?.focus();
        return;
    }

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';
    }

    const formData = new URLSearchParams();
    formData.append('produk_id', currentMobileSatuanProductId);
    formData.append('nama_satuan', nama);
    formData.append('konversi', isi);
    formData.append('harga_jual', harga);
    formData.append('barcode', barcode);

    fetch('add_satuan_to_product.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: formData.toString()
    })
    .then(res => res.json())
    .then(data => {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '+ Tambah';
        }
        if (data.success) {
            const elNama = document.getElementById('mobSatuanNama');
            const elBar = document.getElementById('mobSatuanBarcode');
            const elIsi = document.getElementById('mobSatuanIsi');
            const elHrg = document.getElementById('mobSatuanHarga');
            if (elNama) elNama.value = '';
            if (elBar) elBar.value = '';
            if (elIsi) elIsi.value = '';
            if (elHrg) elHrg.value = '';
            reloadDaftarSatuanMobile(currentMobileSatuanProductId);
        } else {
            alert(data.message || 'Gagal menambahkan satuan konversi');
        }
    })
    .catch(err => {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '+ Tambah';
        }
        console.error(err);
        alert('Terjadi kesalahan saat menyimpan satuan konversi');
    });
}

function simpanDanTutupModalSatuanMobile() {
    const nama = (document.getElementById('mobSatuanNama')?.value || '').trim();
    const barcode = (document.getElementById('mobSatuanBarcode')?.value || '').trim();
    const isi = parseFloat(document.getElementById('mobSatuanIsi')?.value) || 0;
    const harga = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('mobSatuanHarga')?.value) : (parseFloat(document.getElementById('mobSatuanHarga')?.value) || 0);

    if (nama && barcode && isi > 1 && harga > 0) {
        const btn = document.getElementById('btnTambahSatuanMob');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';
        }

        const formData = new URLSearchParams();
        formData.append('produk_id', currentMobileSatuanProductId);
        formData.append('nama_satuan', nama);
        formData.append('konversi', isi);
        formData.append('harga_jual', harga);
        formData.append('barcode', barcode);

        fetch('add_satuan_to_product.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: formData.toString()
        })
        .then(res => res.json())
        .then(data => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '+ Tambah';
            }
            if (data.success) {
                const elNama = document.getElementById('mobSatuanNama');
                const elBar = document.getElementById('mobSatuanBarcode');
                const elIsi = document.getElementById('mobSatuanIsi');
                const elHrg = document.getElementById('mobSatuanHarga');
                if (elNama) elNama.value = '';
                if (elBar) elBar.value = '';
                if (elIsi) elIsi.value = '';
                if (elHrg) elHrg.value = '';
                const modalEl = document.getElementById('modalMobileKelolaSatuan');
                const bsModal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                if (bsModal) bsModal.hide();
            } else {
                alert(data.message || 'Gagal menyimpan');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '+ Tambah';
            }
            console.error(err);
            alert('Terjadi kesalahan saat menyimpan');
        });
        return;
    }

    const modalEl = document.getElementById('modalMobileKelolaSatuan');
    const bsModal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
    if (bsModal) bsModal.hide();
}

function toggleSidebarMenuMobile() {
    const menuToggle = document.getElementById('menuToggle');
    if (menuToggle) {
        menuToggle.click();
    } else {
        const sidebar = document.querySelector('.sidebar');
        if (sidebar) sidebar.classList.toggle('hidden');
    }
}

// ==========================================================================
// 7. INITIALIZATION (DOM CONTENT LOADED)
// ==========================================================================
document.addEventListener('DOMContentLoaded', function() {
    console.log('=== Products JS Loaded ===');

    // Confirm delete & toggle buttons in modals
    const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
    if (confirmDeleteBtn) {
        confirmDeleteBtn.addEventListener('click', confirmDelete);
    }

    const confirmToggleBtn = document.getElementById('confirmToggleStatusBtn');
    if (confirmToggleBtn) {
        confirmToggleBtn.addEventListener('click', confirmToggleStatus);
    }

    // Initialize pagination controls & server-side AJAX filters
    if (window.POS_PRODUCTS_STATE) {
        renderPaginationControls(window.POS_PRODUCTS_STATE);
    }

    const perPageSelect = document.getElementById('perPageSelect');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', function() {
            fetchProductsPage({ page: 1, per_page: parseInt(this.value, 10) || 50 });
        });
    }

    const desktopFilterForm = document.querySelector('.desktop-product-view form[action="products.php"]');
    if (desktopFilterForm) {
        desktopFilterForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const qVal = document.getElementById('productSearchInput')?.value.trim() || '';
            const katVal = document.getElementById('kategoriFilter')?.value || '';
            const sortVal = document.getElementById('sortProduk')?.value || 'terbaru';
            fetchProductsPage({ page: 1, q: qVal, kategori_filter: katVal, sort: sortVal });
        });
    }

    const kategoriFilterEl = document.getElementById('kategoriFilter');
    if (kategoriFilterEl) {
        kategoriFilterEl.addEventListener('change', function() {
            fetchProductsPage({ page: 1, kategori_filter: this.value });
        });
    }

    const sortProdukEl = document.getElementById('sortProduk');
    if (sortProdukEl) {
        sortProdukEl.addEventListener('change', function() {
            fetchProductsPage({ page: 1, sort: this.value });
        });
    }

    // Nested modal handling (kategori over produk)
    const kategoriModal = document.getElementById('modalTambahKategoriGlobal');
    const produkModal = document.getElementById('modalTambahProduk');
    if (kategoriModal) {
        kategoriModal.addEventListener('hidden.bs.modal', function() {
            setTimeout(() => {
                if (produkModal && produkModal.classList.contains('show')) {
                    if (!document.body.classList.contains('modal-open')) {
                        document.body.classList.add('modal-open');
                    }
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    if (backdrops.length > 1) {
                        for (let i = 1; i < backdrops.length; i++) {
                            backdrops[i].remove();
                        }
                    }
                }
            }, 100);
        });
    }

    // Modal tambah produk reset and code request
    if (produkModal) {
        produkModal.addEventListener('hidden.bs.modal', function() {
            satuanListTambah = [];
            renderSatuanTableKasirPintar();
            document.getElementById('formTambahProduk')?.reset();
            const sel = document.getElementById('satuanTerkecilSelect');
            if (sel) sel.value = '';
            const lbl = document.getElementById('labelSatuanTerkecil');
            if (lbl) lbl.textContent = 'pcs';
            const hName = document.getElementById('hiddenSatuanTerkecilNama');
            if (hName) hName.value = '';
            const hBar = document.getElementById('hiddenSatuanTerkecilBarcode');
            if (hBar) hBar.value = '';
        });

        produkModal.addEventListener('shown.bs.modal', function() {
            renderSatuanTableKasirPintar();

            const kodeInputTambah = document.getElementById('kodeTambahProduk');
            if (kodeInputTambah && !kodeInputTambah.value.trim()) {
                requestGeneratedProductCode(true)
                    .then(kode => {
                        if (kode) {
                            kodeInputTambah.value = kode;
                        }
                    });
            }
        });
    }

    // Mobile search input, filter, sort & pagination
    const mobileSearchInput = document.getElementById('mobileProductSearch');
    const btnMobileSearchClear = document.getElementById('btnMobileSearchClear');
    const btnMobileBarcodeScan = document.getElementById('btnMobileBarcodeScan');
    const desktopScanBtn = document.getElementById('btnScanProductSearch');
    const productSearchInput = document.getElementById('productSearchInput');

    const mobilePerPageSelect = document.getElementById('mobilePerPageSelect');
    if (mobilePerPageSelect) {
        mobilePerPageSelect.addEventListener('change', function() {
            const val = parseInt(this.value, 10) || 50;
            if (perPageSelect) perPageSelect.value = String(val);
            fetchProductsPage({ page: 1, per_page: val });
        });
    }

    const mobilePrevBtn = document.getElementById('mobilePrevPageBtn');
    if (mobilePrevBtn) {
        mobilePrevBtn.addEventListener('click', function() {
            const cur = Number((window.POS_PRODUCTS_STATE && window.POS_PRODUCTS_STATE.page) || 1);
            goToProductsPage(cur - 1);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    const mobileNextBtn = document.getElementById('mobileNextPageBtn');
    if (mobileNextBtn) {
        mobileNextBtn.addEventListener('click', function() {
            const cur = Number((window.POS_PRODUCTS_STATE && window.POS_PRODUCTS_STATE.page) || 1);
            goToProductsPage(cur + 1);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    const mobileSortList = document.getElementById('mobileSortOptionsList');
    if (mobileSortList) {
        mobileSortList.addEventListener('click', function(e) {
            const optBtn = e.target.closest('[data-sort]');
            if (!optBtn) return;
            e.preventDefault();
            const sortVal = optBtn.getAttribute('data-sort') || 'terbaru';
            mobileSortList.querySelectorAll('[data-sort]').forEach(el => el.classList.remove('fw-bold', 'text-primary'));
            optBtn.classList.add('fw-bold', 'text-primary');
            if (sortProdukEl) sortProdukEl.value = sortVal;
            fetchProductsPage({ page: 1, sort: sortVal });
            const mSortEl = document.getElementById('modalMobileSort');
            if (mSortEl && typeof bootstrap !== 'undefined') {
                const inst = bootstrap.Modal.getInstance(mSortEl);
                if (inst) inst.hide();
            }
        });
    }

    const mobileFilterForm = document.getElementById('mobileFilterForm');
    if (mobileFilterForm) {
        mobileFilterForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const katVal = document.getElementById('mobileFilterKategori')?.value || '';
            const statusVal = document.getElementById('mobileFilterStatus')?.value || '';
            activeMobileKategoriId = katVal;
            document.querySelectorAll('#mobileCategoryScroll .mobile-pill').forEach(pill => {
                const pId = pill.getAttribute('data-kategori-id') || '';
                pill.classList.toggle('active', pId === activeMobileKategoriId);
            });
            if (kategoriFilterEl) kategoriFilterEl.value = katVal;
            fetchProductsPage({ page: 1, kategori_filter: katVal, status_filter: statusVal });
            const mFilterEl = document.getElementById('modalMobileFilter');
            if (mFilterEl && typeof bootstrap !== 'undefined') {
                const inst = bootstrap.Modal.getInstance(mFilterEl);
                if (inst) inst.hide();
            }
        });
    }

    const btnMobileResetFilter = document.getElementById('btnMobileResetFilter');
    if (btnMobileResetFilter) {
        btnMobileResetFilter.addEventListener('click', function(e) {
            e.preventDefault();
            const katEl = document.getElementById('mobileFilterKategori');
            const stEl = document.getElementById('mobileFilterStatus');
            if (katEl) katEl.value = '';
            if (stEl) stEl.value = '';
            activeMobileKategoriId = '';
            document.querySelectorAll('#mobileCategoryScroll .mobile-pill').forEach(pill => {
                pill.classList.toggle('active', (pill.getAttribute('data-kategori-id') || '') === '');
            });
            if (kategoriFilterEl) kategoriFilterEl.value = '';
            if (mobileSearchInput) mobileSearchInput.value = '';
            if (productSearchInput) productSearchInput.value = '';
            if (btnMobileSearchClear) btnMobileSearchClear.style.display = 'none';
            fetchProductsPage({ page: 1, q: '', kategori_filter: '', status_filter: '', sort: 'terbaru' });
            const mFilterEl = document.getElementById('modalMobileFilter');
            if (mFilterEl && typeof bootstrap !== 'undefined') {
                const inst = bootstrap.Modal.getInstance(mFilterEl);
                if (inst) inst.hide();
            }
        });
    }

    if (mobileSearchInput) {
        if (mobileSearchInput.value.trim() !== '') {
            if (btnMobileSearchClear) btnMobileSearchClear.style.display = 'block';
        }

        mobileSearchInput.addEventListener('input', function() {
            const query = this.value.trim();
            if (btnMobileSearchClear) {
                btnMobileSearchClear.style.display = query.length > 0 ? 'block' : 'none';
            }
            if (productSearchInput && productSearchInput.value !== this.value) {
                productSearchInput.value = this.value;
            }
            scheduleProductsServerSearch(query);
        });

        mobileSearchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(productsSearchDebounceTimer);
                fetchProductsPage({ page: 1, q: this.value.trim() });
            }
        });
    }

    if (btnMobileSearchClear) {
        btnMobileSearchClear.addEventListener('click', function() {
            if (mobileSearchInput) {
                mobileSearchInput.value = '';
                btnMobileSearchClear.style.display = 'none';
                if (productSearchInput) productSearchInput.value = '';
                fetchProductsPage({ page: 1, q: '' });
                mobileSearchInput.focus();
            }
        });
    }

    if (btnMobileBarcodeScan && desktopScanBtn) {
        btnMobileBarcodeScan.addEventListener('click', function() {
            desktopScanBtn.click();
        });
    }

    if (productSearchInput) {
        const onDesktopSearchInput = function() {
            if (mobileSearchInput && mobileSearchInput.value !== productSearchInput.value) {
                mobileSearchInput.value = productSearchInput.value;
                if (btnMobileSearchClear) {
                    btnMobileSearchClear.style.display = mobileSearchInput.value ? 'block' : 'none';
                }
            }
            scheduleProductsServerSearch(productSearchInput.value);
        };
        productSearchInput.addEventListener('input', onDesktopSearchInput);
        productSearchInput.addEventListener('change', onDesktopSearchInput);
    }

    // Modal Tambah Satuan Baru Form Submit Handler
    const formTambahSatuanBaru = document.getElementById('formTambahSatuanBaru');
    if (formTambahSatuanBaru) {
        formTambahSatuanBaru.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const namaSatuan = document.getElementById('namaSatuanBaru')?.value.trim();
            const konversi = parseFloat(document.getElementById('konversiSatuanBaru')?.value) || 1;
            const deskripsi = document.getElementById('deskripsiSatuanBaru')?.value.trim() || '';
            
            if (!namaSatuan) {
                alert('Nama satuan tidak boleh kosong');
                document.getElementById('namaSatuanBaru')?.focus();
                return;
            }
            
            if (konversi <= 0) {
                alert('Konversi harus lebih dari 0');
                document.getElementById('konversiSatuanBaru')?.focus();
                return;
            }
            
            const existingOptions = document.querySelectorAll('[id*="Select"] option');
            const satExists = Array.from(existingOptions).some(opt => 
                opt.value.toLowerCase() === namaSatuan.toLowerCase()
            );
            
            if (satExists) {
                alert('Satuan "' + namaSatuan + '" sudah ada');
                document.getElementById('namaSatuanBaru')?.focus();
                return;
            }
            
            fetch('add_satuan.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'nama_satuan=' + encodeURIComponent(namaSatuan) + 
                      '&konversi=' + encodeURIComponent(konversi) + 
                      '&deskripsi=' + encodeURIComponent(deskripsi)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const dropdowns = document.querySelectorAll('[id*="Select"][id*="Satuan"]');
                    dropdowns.forEach(dropdown => {
                        if (dropdown.id === 'satuanTerkecilSelect' || dropdown.classList.contains('satuanTerkecilSelectEdit')) {
                            const option = document.createElement('option');
                            option.value = namaSatuan;
                            option.textContent = namaSatuan;
                            const lastOption = dropdown.querySelector('option:last-child');
                            if (lastOption) {
                                dropdown.insertBefore(option, lastOption);
                            } else {
                                dropdown.appendChild(option);
                            }
                        }
                    });
                    
                    formTambahSatuanBaru.reset();
                    const modalEl = document.getElementById('modalTambahSatuan');
                    const modal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                    if (modal) modal.hide();
                    
                    alert('Satuan "' + namaSatuan + '" berhasil ditambahkan');
                } else {
                    alert(data.message || 'Gagal menambah satuan');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Terjadi kesalahan: ' + error.message);
            });
        });
    }
});

// ==========================================================================
// 8. GLOBAL EVENT DELEGATION (Inputs, Dropdowns, Forms)
// ==========================================================================

document.addEventListener('change', function(e) {
    if (e.target.id === 'satuanTerkecilSelect') {
        updateSatuanTerkecilDisplay();
    }
    if (e.target.id === 'hargaJualTambah') {
        renderSatuanTableKasirPintar();
    }
});

document.addEventListener('input', function(e) {
    if (e.target.id === 'inputJumlahKonversi') {
        autoCalculateHargaInline();
    }
    if (e.target.id === 'hargaJualTambah') {
        autoCalculateHargaInline();
        renderSatuanTableKasirPintar();
    }
    if (e.target.id === 'inputHargaSatuan') {
        e.target.setAttribute('data-manual', '1');
    }
    if (e.target.id === 'satuanTerkecilBarcode') {
        const hiddenBarcode = document.getElementById('hiddenSatuanTerkecilBarcode');
        if (hiddenBarcode) {
            hiddenBarcode.value = e.target.value || '';
        }
        renderSatuanTableKasirPintar();
    }
    if (e.target.getAttribute('name') === 'kode_bar') {
        const editForm = e.target.closest('.form-edit-produk');
        if (editForm) {
            const satuanBarcodeInputs = editForm.querySelectorAll('.satuanTerkecilBarcodeEdit');
            satuanBarcodeInputs.forEach(satBarcodeInput => {
                satBarcodeInput.value = e.target.value;
            });
        }
    }
    if (e.target.classList.contains('satuanTerkecilNamaEdit')) {
        const productId = e.target.getAttribute('data-product-id');
        const label = document.getElementById('labelSatuanTerkecilEdit' + productId);
        if (label) {
            label.textContent = e.target.value || 'pcs';
        }
    }
    if (e.target.classList.contains('inputJumlahKonversiEdit')) {
        const productId = e.target.getAttribute('data-product-id');
        const hargaJualInput = document.querySelector('.harga-jual-input[data-product-id="' + productId + '"]');
        const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
        
        if (hargaJualInput && inputHargaSatuan) {
            const jumlah = parseFloat(e.target.value) || 0;
            const hargaJual = window.POSRupiah ? window.POSRupiah.parse(hargaJualInput.value) : (parseFloat(hargaJualInput.value) || 0);
            const manual = inputHargaSatuan.getAttribute('data-manual') === '1';
            if (!manual) {
                const hargaSatuan = jumlah * hargaJual;
                if (window.POSRupiah) window.POSRupiah.setValue(inputHargaSatuan, hargaSatuan > 0 ? Math.round(hargaSatuan) : '');
                else inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
            }
        }
    }
    if (e.target.classList.contains('harga-jual-input')) {
        const productId = e.target.getAttribute('data-product-id');
        const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
        const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
        
        if (inputJumlah && inputHargaSatuan) {
            const jumlah = parseFloat(inputJumlah.value) || 0;
            const hargaJual = window.POSRupiah ? window.POSRupiah.parse(e.target.value) : (parseFloat(e.target.value) || 0);
            const manual = inputHargaSatuan.getAttribute('data-manual') === '1';
            if (!manual) {
                const hargaSatuan = jumlah * hargaJual;
                if (window.POSRupiah) window.POSRupiah.setValue(inputHargaSatuan, hargaSatuan > 0 ? Math.round(hargaSatuan) : '');
                else inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
            }
        }
    }
    if (e.target.classList.contains('inputHargaSatuanEdit')) {
        e.target.setAttribute('data-manual', '1');
    }
});

document.addEventListener('submit', function(e) {
    if (e.target.classList.contains('form-edit-produk')) {
        const productId = e.target.getAttribute('data-product-id');
        const satuanSelect = e.target.querySelector('.satuanTerkecilSelectEdit[data-product-id="' + productId + '"]');
        const hiddenInput = e.target.querySelector('.hiddenSatuanDefaultEdit[data-product-id="' + productId + '"]');
        if (satuanSelect && hiddenInput) {
            hiddenInput.value = satuanSelect.value || 'pcs';
        }
    }
});
