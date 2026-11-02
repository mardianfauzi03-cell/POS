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
        if (hargaInput) hargaInput.value = hargaHitung.toFixed(0);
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
    const hargaJual = parseFloat(inputHarga.value);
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
                    <input type="number" class="form-control form-control-sm" style="max-width:120px;" value="${hargaJualTerkecil}" readonly>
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
                    <input type="number" class="form-control form-control-sm" style="max-width:120px;" value="${item.harga_jual}" oninput="updateHargaSatuanKP(${index}, this.value)">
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
    const parsed = parseFloat(value) || 0;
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
        const hargaSatuan = parseFloat(inputHargaSatuan.value);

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
    
    const parsedHarga = parseInt(newHarga) || 0;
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
    const hargaSatuan = parseFloat(inputHargaSatuan.value);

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
    const harga = parseFloat(input.value) || 0;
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
    const modalPrice = parseFloat(hargaBeliInput.value) || 0;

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
    const modalPrice = parseFloat(hargaBeliInput.value) || 0;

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

function filterKategoriMobile(katId) {
    activeMobileKategoriId = katId ? String(katId) : '';
    
    document.querySelectorAll('#mobileCategoryScroll .mobile-pill').forEach(pill => {
        const pId = pill.getAttribute('data-kategori-id') || '';
        if (pId === activeMobileKategoriId) {
            pill.classList.add('active');
            try {
                pill.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
            } catch(e) {}
        } else {
            pill.classList.remove('active');
        }
    });

    filterMobileProductsClientSide();
}

function filterMobileProductsClientSide() {
    const mobileSearchInput = document.getElementById('mobileProductSearch');
    const mobileProductItems = document.querySelectorAll('#mobileProductList .mobile-prod-item');
    const mobileEmptyState = document.getElementById('mobileEmptyState');
    const query = mobileSearchInput ? mobileSearchInput.value.trim().toLowerCase() : '';
    let visibleCount = 0;

    mobileProductItems.forEach(item => {
        const nama = (item.getAttribute('data-nama') || '').toLowerCase();
        const kode = (item.getAttribute('data-kode') || '').toLowerCase();
        const barcode = (item.getAttribute('data-barcode') || '').toLowerCase();
        const katId = String(item.getAttribute('data-kategori-id') || '');

        const matchQuery = !query || (nama.includes(query) || kode.includes(query) || barcode.includes(query));
        const matchKat = !activeMobileKategoriId || (katId === activeMobileKategoriId);

        if (matchQuery && matchKat) {
            item.style.display = 'flex';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });

    if (mobileEmptyState) {
        mobileEmptyState.style.display = visibleCount === 0 ? 'block' : 'none';
    }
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

    if (dtKode) dtKode.textContent = kode || '-';
    if (dtBarcode) dtBarcode.textContent = barcode ? barcode : '-';
    if (dtKategori) dtKategori.textContent = kategori;
    if (dtSatuan) dtSatuan.textContent = satuan;
    if (dtHargaBeli) dtHargaBeli.textContent = 'Rp ' + Number(hrgBeli).toLocaleString('id-ID');
    if (dtHargaJual) dtHargaJual.textContent = 'Rp ' + Number(hrgJual).toLocaleString('id-ID');
    if (dtStok) dtStok.textContent = Number(stok).toLocaleString('id-ID') + ' ' + satuan;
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
    const harga = parseFloat(document.getElementById('mobSatuanHarga')?.value) || 0;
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
    const harga = parseFloat(document.getElementById('mobSatuanHarga')?.value) || 0;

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

    // Edit row price validation
    const submitButtons = document.querySelectorAll('.btn-submit-edit');
    submitButtons.forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            const productId = this.getAttribute('data-product-id');
            const editRow = document.getElementById('edit-row-' + productId);
            if (!editRow) return;
            const hargaBeli = parseFloat(editRow.querySelector('.harga-beli-input')?.value || 0);
            const hargaJual = parseFloat(editRow.querySelector('.harga-jual-input')?.value || 0);

            if (hargaJual < hargaBeli) {
                e.preventDefault();
                const errEl = document.getElementById('priceErrorMessage');
                if (errEl) {
                    errEl.textContent = 'Harga jual (Rp ' + hargaJual.toLocaleString('id-ID') + ') tidak boleh lebih kecil dari harga modal (Rp ' + hargaBeli.toLocaleString('id-ID') + ')';
                }
                const pModal = getPriceErrorModal();
                if (pModal) pModal.show();
                return false;
            }
        });
    });

    // Real-time price validation in edit rows
    const priceInputs = document.querySelectorAll('.harga-beli-input, .harga-jual-input');
    priceInputs.forEach(function(input) {
        input.addEventListener('input', function() {
            const productId = this.getAttribute('data-product-id');
            const editRow = document.getElementById('edit-row-' + productId);
            if (!editRow) return;
            const hargaBeli = parseFloat(editRow.querySelector('.harga-beli-input')?.value || 0);
            const hargaJual = parseFloat(editRow.querySelector('.harga-jual-input')?.value || 0);
            
            const jualInput = editRow.querySelector('.harga-jual-input');
            const beliInput = editRow.querySelector('.harga-beli-input');

            if (hargaJual < hargaBeli && !isNaN(hargaBeli) && !isNaN(hargaJual)) {
                if (jualInput) jualInput.classList.add('is-invalid');
                if (beliInput) beliInput.classList.add('is-invalid');
            } else {
                if (jualInput) jualInput.classList.remove('is-invalid');
                if (beliInput) beliInput.classList.remove('is-invalid');
            }

            const defaultPriceEl = editRow.querySelector('.harga-satuan-default');
            if (defaultPriceEl && !isNaN(hargaJual)) {
                defaultPriceEl.textContent = 'Rp ' + hargaJual.toLocaleString('id-ID');
            }

            if (this.classList.contains('harga-jual-input') && !isNaN(hargaJual)) {
                reloadSatuanTableEditKP(productId);
            }
        });
    });

    // Auto-fill satuan terkecil barcode with main product barcode in edit forms
    const editForms = document.querySelectorAll('.form-edit-produk');
    editForms.forEach(form => {
        const mainBarcodeInput = form.querySelector('input[name="kode_bar"]');
        const satuanBarcodeInputs = form.querySelectorAll('.satuanTerkecilBarcodeEdit');
        
        satuanBarcodeInputs.forEach(satBarcodeInput => {
            if (mainBarcodeInput && mainBarcodeInput.value) {
                satBarcodeInput.value = mainBarcodeInput.value;
            }
        });
    });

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

    // Mobile search input & clear button
    const mobileSearchInput = document.getElementById('mobileProductSearch');
    const btnMobileSearchClear = document.getElementById('btnMobileSearchClear');

    if (mobileSearchInput) {
        if (mobileSearchInput.value.trim() !== '') {
            if (btnMobileSearchClear) btnMobileSearchClear.style.display = 'block';
        }

        mobileSearchInput.addEventListener('input', function() {
            const query = this.value.trim().toLowerCase();
            if (btnMobileSearchClear) {
                btnMobileSearchClear.style.display = query.length > 0 ? 'block' : 'none';
            }
            filterMobileProductsClientSide();
        });

        mobileSearchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const q = encodeURIComponent(this.value.trim());
                let url = 'products.php?q=' + q;
                if (activeMobileKategoriId) url += '&kategori_filter=' + activeMobileKategoriId;
                window.location.href = url;
            }
        });
    }

    if (btnMobileSearchClear) {
        btnMobileSearchClear.addEventListener('click', function() {
            if (mobileSearchInput) {
                mobileSearchInput.value = '';
                btnMobileSearchClear.style.display = 'none';
                filterMobileProductsClientSide();
                mobileSearchInput.focus();
            }
        });
    }

    // Barcode scanner sync desktop <-> mobile
    const btnMobileBarcodeScan = document.getElementById('btnMobileBarcodeScan');
    const desktopScanBtn = document.getElementById('btnScanProductSearch');
    const productSearchInput = document.getElementById('productSearchInput');

    if (btnMobileBarcodeScan && desktopScanBtn) {
        btnMobileBarcodeScan.addEventListener('click', function() {
            desktopScanBtn.click();
        });
    }

    if (productSearchInput && mobileSearchInput) {
        const syncSearchValues = function() {
            if (productSearchInput.value !== mobileSearchInput.value) {
                mobileSearchInput.value = productSearchInput.value;
                if (btnMobileSearchClear) {
                    btnMobileSearchClear.style.display = mobileSearchInput.value ? 'block' : 'none';
                }
                filterMobileProductsClientSide();
            }
        };
        productSearchInput.addEventListener('input', syncSearchValues);
        productSearchInput.addEventListener('change', syncSearchValues);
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
            const hargaJual = parseFloat(hargaJualInput.value) || 0;
            const manual = inputHargaSatuan.getAttribute('data-manual') === '1';
            if (!manual) {
                const hargaSatuan = jumlah * hargaJual;
                inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
            }
        }
    }
    if (e.target.classList.contains('harga-jual-input')) {
        const productId = e.target.getAttribute('data-product-id');
        const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
        const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
        
        if (inputJumlah && inputHargaSatuan) {
            const jumlah = parseFloat(inputJumlah.value) || 0;
            const hargaJual = parseFloat(e.target.value) || 0;
            const manual = inputHargaSatuan.getAttribute('data-manual') === '1';
            if (!manual) {
                const hargaSatuan = jumlah * hargaJual;
                inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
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
