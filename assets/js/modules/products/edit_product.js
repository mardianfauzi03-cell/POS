/**
 * Edit Product Module - Specific JavaScript Functions
 * POS System - Toko Beras
 */

// Notify other pages about product updates via localStorage
function notifyProductDataUpdated(productId) {
    const timestamp = Date.now();
    const updateData = {
        timestamp: timestamp,
        productId: productId
    };
    
    try {
        localStorage.setItem('productDataUpdated', JSON.stringify(updateData));
        localStorage.setItem('productDataUpdatedAllPages', JSON.stringify({
            timestamp: timestamp,
            message: `Produk #${productId} telah diupdate`
        }));
    } catch (e) {
        console.warn('localStorage notify error:', e);
    }
}

// Extract kg from product name
function extractKgFromNameEdit(productName) {
    const match = (productName || '').match(/(\d+(?:\.\d+)?)\s*kg/i);
    return match ? parseFloat(match[1]) : null;
}

// Update price per kg display
function updatePricePerKgDisplayEdit() {
    const namaInput = document.querySelector('input[name="nama"]');
    const hargaBeliInput = document.getElementById('hargaBeliEdit');
    const infoElement = document.getElementById('hargaPerKgInfoEdit');
    
    if (!namaInput || !hargaBeliInput || !infoElement) return;

    const productName = namaInput.value;
    const modalPrice = window.POSRupiah ? window.POSRupiah.parse(hargaBeliInput.value) : (parseFloat(hargaBeliInput.value) || 0);

    const kg = extractKgFromNameEdit(productName);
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

// Reload table satuan for edit page
function reloadSatuanTableEditKP(productId) {
    const timestamp = new Date().getTime();
    fetch('get_product_satuan.php?produk_id=' + productId + '&_=' + timestamp)
        .then(r => r.text())
        .then(html => {
            const tbody = document.getElementById('tbodySatuanEditKP' + productId);
            if (tbody) { 
                tbody.innerHTML = html;
            }
        })
        .catch(err => console.error('Error reloading table:', err));
}

// Simpan satuan konversi inline
function simpanSatuanKonversiEdit(productId) {
    const inputNamaSatuan = document.querySelector('.inputNamaSatuanEdit[data-product-id="' + productId + '"]');
    const inputBarcode = document.querySelector('.inputBarcodeSatuanEdit[data-product-id="' + productId + '"]');
    const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
    const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');

    if (!inputNamaSatuan || !inputJumlah || !inputHargaSatuan) return;

    const namaSatuan = inputNamaSatuan.value.trim();
    const barcode = inputBarcode ? inputBarcode.value.trim() : '';
    const jumlah = parseFloat(inputJumlah.value);
    const hargaSatuan = window.POSRupiah ? window.POSRupiah.parse(inputHargaSatuan.value) : parseFloat(inputHargaSatuan.value);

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

// Buka modal edit harga & barcode satuan terbesar
function editHargaSatuanModal(psId, productId, satuanId, currentHarga, currentKonversi, namaSatuan, hargaTerkecil) {
    const row = window.event ? window.event.target.closest('tr') : null;
    const currentBarcode = row && row.cells.length > 3 ? row.cells[3].textContent.trim() : '';
    
    const elPsId = document.getElementById('editPsId');
    const elProdId = document.getElementById('editProductId');
    const elSatId = document.getElementById('editSatuanId');
    const elHarga = document.getElementById('editHargaSatuan');
    const elBar = document.getElementById('editBarcodeSatuan');
    const elIsi = document.getElementById('editIsiPerUnit');
    const elNama = document.getElementById('editNamaSatuan');
    
    if (elPsId) elPsId.value = psId;
    if (elProdId) elProdId.value = productId;
    if (elSatId) elSatId.value = satuanId;
    if (elHarga) {
        if (window.POSRupiah) window.POSRupiah.setValue(elHarga, Math.round(parseFloat(currentHarga || 0)));
        else elHarga.value = currentHarga;
    }
    if (elBar) elBar.value = currentBarcode === '-' ? '' : currentBarcode;
    if (elIsi) {
        elIsi.value = currentKonversi;
        elIsi.setAttribute('data-harga-terkecil', hargaTerkecil);
    }
    if (elNama) elNama.textContent = namaSatuan;
    
    const modalEl = document.getElementById('modalEditHargaSatuanTerbesar');
    if (modalEl && typeof bootstrap !== 'undefined') {
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();
    }
}

// Simpan perubahan harga, barcode, dan konversi satuan
function simpanEditHargaSatuan() {
    const psId = document.getElementById('editPsId')?.value;
    const productId = document.getElementById('editProductId')?.value;
    const satuanId = document.getElementById('editSatuanId')?.value;
    const hargaBaru = window.POSRupiah ? Math.round(window.POSRupiah.parse(document.getElementById('editHargaSatuan')?.value)) : (parseInt(document.getElementById('editHargaSatuan')?.value, 10) || 0);
    const barcodeBaru = (document.getElementById('editBarcodeSatuan')?.value || '').trim();
    const konversiNya = parseFloat(document.getElementById('editIsiPerUnit')?.value) || 0;
    
    if (hargaBaru <= 0) {
        alert('Harga harus lebih dari 0');
        document.getElementById('editHargaSatuan')?.focus();
        return;
    }
    
    if (konversiNya <= 0) {
        alert('Isi per unit harus lebih dari 0');
        document.getElementById('editIsiPerUnit')?.focus();
        return;
    }
    
    const bodyData = 'ps_id=' + psId + '&produk_id=' + productId + '&satuan_id=' + satuanId + '&harga_jual=' + hargaBaru + '&barcode=' + encodeURIComponent(barcodeBaru) + '&konversi=' + konversiNya;
    
    fetch('process_produk_satuan.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: bodyData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const modalEl = document.getElementById('modalEditHargaSatuanTerbesar');
            const modal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
            if (modal) modal.hide();
            
            reloadSatuanTableEditKP(productId);
            notifyProductDataUpdated(productId);
            
            setTimeout(() => {
                alert('Data satuan berhasil diupdate');
            }, 300);
        } else {
            alert(data.message || 'Gagal menyimpan data satuan');
        }
    })
    .catch(err => {
        console.error('Fetch error:', err);
        alert('Terjadi kesalahan saat menyimpan data');
    });
}

// Hapus satuan
function hapusSatuanEditKP(psId, productId) {
    if (!confirm('Hapus satuan ini?')) return;

    fetch('delete_satuan_from_product.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'id=' + psId
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            reloadSatuanTableEditKP(productId);
            notifyProductDataUpdated(productId);
        } else {
            alert(data.message || 'Gagal menghapus satuan');
        }
    })
    .catch(() => alert('Terjadi kesalahan saat menghapus satuan'));
}

// Set default satuan
function setDefaultSatuanEditKP(psId, productId) {
    fetch('set_default_satuan.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'id=' + psId
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            reloadSatuanTableEditKP(productId);
            notifyProductDataUpdated(productId);
        } else {
            alert(data.message || 'Gagal set default');
        }
    })
    .catch(() => alert('Terjadi kesalahan saat set default'));
}

// Simpan kategori baru dari modal
function simpanKategoriBaru() {
    const inputNama = document.getElementById('namaKategoriBaru');
    const inputDesk = document.getElementById('deskripsiKategoriBaru');
    if (!inputNama) return;

    const namaKategori = inputNama.value.trim();
    const deskripsi = inputDesk ? inputDesk.value.trim() : '';
    
    if (!namaKategori) {
        alert('Nama kategori harus diisi');
        inputNama.focus();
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
            const dropdown = document.getElementById('kategoriSelect');
            if (dropdown) {
                const option = document.createElement('option');
                option.value = data.id;
                option.textContent = namaKategori;
                option.selected = true;
                dropdown.appendChild(option);
            }
            
            document.getElementById('formTambahKategori')?.reset();
            const modalEl = document.getElementById('modalTambahKategori');
            const modal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
            if (modal) modal.hide();
            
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

// Inisialisasi DOM
document.addEventListener('DOMContentLoaded', function() {
    // Generate auto code
    const btnAutoKodeEdit = document.getElementById('btnAutoKodeEdit');
    const kodeEditInput = document.getElementById('kodeEditProduk');

    if (btnAutoKodeEdit && kodeEditInput) {
        btnAutoKodeEdit.addEventListener('click', function() {
            const originalText = btnAutoKodeEdit.textContent;
            btnAutoKodeEdit.disabled = true;
            btnAutoKodeEdit.textContent = '...';

            fetch('generate_product_code.php')
                .then(response => {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    return response.json();
                })
                .then(data => {
                    if (data.success && data.kode) {
                        kodeEditInput.value = data.kode;
                    } else {
                        throw new Error(data.message || 'Gagal generate kode');
                    }
                })
                .catch(error => {
                    console.error('Generate kode produk gagal:', error);
                    alert('Gagal membuat kode produk otomatis. Silakan coba lagi.');
                })
                .finally(() => {
                    btnAutoKodeEdit.disabled = false;
                    btnAutoKodeEdit.textContent = originalText;
                });
        });
    }

    // Update harga per kg on input change
    const namaInput = document.querySelector('input[name="nama"]');
    if (namaInput) {
        namaInput.addEventListener('change', updatePricePerKgDisplayEdit);
        namaInput.addEventListener('input', updatePricePerKgDisplayEdit);
    }
    
    const hargaBeliInput = document.getElementById('hargaBeliEdit');
    if (hargaBeliInput) {
        hargaBeliInput.addEventListener('input', updatePricePerKgDisplayEdit);
    }
    
    updatePricePerKgDisplayEdit();
    
    // Auto calculate harga saat isi per unit diubah
    const isiPerUnitInput = document.getElementById('editIsiPerUnit');
    if (isiPerUnitInput) {
        isiPerUnitInput.addEventListener('input', function() {
            const hargaTerkecil = parseFloat(this.getAttribute('data-harga-terkecil')) || 0;
            const isiPerUnit = parseFloat(this.value) || 0;
            
            if (hargaTerkecil > 0 && isiPerUnit > 0) {
                const hargaBaru = Math.round(hargaTerkecil * isiPerUnit);
                const hargaSatuanInput = document.getElementById('editHargaSatuan');
                if (hargaSatuanInput) {
                    if (window.POSRupiah) window.POSRupiah.setValue(hargaSatuanInput, hargaBaru);
                    else hargaSatuanInput.value = hargaBaru;
                }
            }
        });
    }

    // Modal Tambah Satuan Form Submit
    const formTambahSatuan = document.getElementById('formTambahSatuanBaru');
    if (formTambahSatuan) {
        formTambahSatuan.addEventListener('submit', function(e) {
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
                    const dropdown = document.getElementById('satuanDefaultEdit');
                    if (dropdown) {
                        const option = document.createElement('option');
                        option.value = namaSatuan;
                        option.textContent = namaSatuan;
                        option.selected = true;
                        dropdown.appendChild(option);
                        
                        const label = document.getElementById('labelSatuanEdit');
                        if (label) label.textContent = namaSatuan;
                    }
                    
                    formTambahSatuan.reset();
                    const modalEl = document.getElementById('modalTambahSatuan');
                    const modal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                    if (modal) modal.hide();
                    
                    const editProductId = document.querySelector('input[name="id"]')?.value;
                    if (editProductId) notifyProductDataUpdated(editProductId);
                    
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

// Event delegation for live inputs
document.addEventListener('input', function(e) {
    if (e.target.classList.contains('satuanTerkecilNamaEdit')) {
        const productId = e.target.getAttribute('data-product-id');
        const label = document.getElementById('labelSatuanTerkecilEdit' + productId);
        if (label) {
            label.textContent = e.target.value || 'pcs';
        }
    }

    if (e.target.classList.contains('inputJumlahKonversiEdit')) {
        const productId = e.target.getAttribute('data-product-id');
        const hargaJualInput = document.querySelector('input[name="harga_jual"]');
        const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
        if (hargaJualInput && inputHargaSatuan) {
            const jumlah = parseFloat(e.target.value) || 0;
            const hargaJual = window.POSRupiah ? window.POSRupiah.parse(hargaJualInput.value) : (parseFloat(hargaJualInput.value) || 0);
            const hargaSatuan = jumlah * hargaJual;
            if (window.POSRupiah) window.POSRupiah.setValue(inputHargaSatuan, hargaSatuan > 0 ? Math.round(hargaSatuan) : '');
            else inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
        }
    }

    if (e.target.name === 'harga_jual') {
        const prodIdInput = document.querySelector('input[name="id"]');
        const productId = prodIdInput ? prodIdInput.value : '';
        const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
        const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
        if (inputJumlah && inputHargaSatuan) {
            const jumlah = parseFloat(inputJumlah.value) || 0;
            const hargaJual = window.POSRupiah ? window.POSRupiah.parse(e.target.value) : (parseFloat(e.target.value) || 0);
            const hargaSatuan = jumlah * hargaJual;
            if (window.POSRupiah) window.POSRupiah.setValue(inputHargaSatuan, hargaSatuan > 0 ? Math.round(hargaSatuan) : '');
            else inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
        }

        const hargaJualUtama = window.POSRupiah ? window.POSRupiah.parse(e.target.value) : (parseFloat(e.target.value) || 0);
        const hargaFormatted = Math.round(hargaJualUtama).toLocaleString('id-ID');
        const labelHarga = document.getElementById('labelHargaSatuanEdit');
        if (labelHarga) {
            labelHarga.textContent = hargaFormatted;
        }
        document.querySelectorAll('.harga-default-edit[data-product-id="' + productId + '"]').forEach(span => {
            span.textContent = hargaFormatted;
        });
    }
});
