let discountModalInstance = null;

document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('discountModal');
    if (modalEl) {
        discountModalInstance = new bootstrap.Modal(modalEl);
    }
});

function showAlert(message, type = 'success') {
    const container = document.getElementById('alertContainer');
    if (!container) return;

    container.innerHTML = `
        <div class="alert alert-${type} alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    `;

    window.scrollTo({ top: 0, behavior: 'smooth' });

    setTimeout(() => {
        const currentAlert = container.querySelector('.alert');
        if (currentAlert) {
            const bsAlert = new bootstrap.Alert(currentAlert);
            bsAlert.close();
        }
    }, 4000);
}

function handleMethodChange() {
    const method = document.getElementById('jenis_metode').value;
    const prefix = document.getElementById('methodPrefix');
    const label = document.getElementById('nilaiLabel');
    const input = document.getElementById('nilai_diskon');

    if (method === 'persen') {
        prefix.innerText = '%';
        label.innerHTML = 'Besar Potongan (%) <span class="text-danger">*</span>';
        input.max = '100';
        input.placeholder = 'Contoh: 10';
        input.setAttribute('inputmode', 'decimal');
        input.dataset.rupiahPaused = '1';
        if (window.POSRupiah) {
            const num = window.POSRupiah.parse(input.value);
            if (input.value !== '') input.value = num > 0 ? String(num) : '';
        }
    } else {
        prefix.innerText = 'Rp';
        label.innerHTML = 'Besar Potongan (Rp) <span class="text-danger">*</span>';
        input.removeAttribute('max');
        input.placeholder = 'Contoh: 15.000';
        input.dataset.rupiahPaused = '0';
        if (window.POSRupiah) {
            window.POSRupiah.attach(input);
            if (input.value !== '') window.POSRupiah.setValue(input, window.POSRupiah.parse(input.value));
        }
    }
}

function handleScopeChange() {
    const scope = document.getElementById('cakupan').value;
    const kategoriContainer = document.getElementById('kategoriContainer');
    const produkContainer = document.getElementById('produkContainer');
    const satuanContainer = document.getElementById('satuanContainer');
    const kategoriSelect = document.getElementById('kategori_id');
    const produkSelect = document.getElementById('produk_id');
    const satuanSelect = document.getElementById('satuan_id');

    kategoriContainer.classList.add('d-none');
    produkContainer.classList.add('d-none');
    satuanContainer.classList.add('d-none');
    kategoriSelect.removeAttribute('required');
    produkSelect.removeAttribute('required');

    if (scope === 'kategori') {
        kategoriContainer.classList.remove('d-none');
        kategoriSelect.setAttribute('required', 'required');
    } else if (scope === 'produk') {
        produkContainer.classList.remove('d-none');
        produkSelect.setAttribute('required', 'required');
        handleProductChange();
    } else {
        if (satuanSelect) satuanSelect.value = '';
    }
}

async function handleProductChange(preselectedSatuanId = null) {
    const scope = document.getElementById('cakupan').value;
    const produkId = document.getElementById('produk_id').value;
    const satuanContainer = document.getElementById('satuanContainer');
    const satuanSelect = document.getElementById('satuan_id');

    if (!satuanContainer || !satuanSelect) return;

    if (scope !== 'produk' || !produkId) {
        satuanContainer.classList.add('d-none');
        satuanSelect.innerHTML = '<option value="">-- Berlaku untuk Semua Satuan --</option>';
        return;
    }

    try {
        const res = await fetch(`process_discount.php?action=get_product_units&produk_id=${produkId}`);
        const result = await res.json();

        const units = (result.status === 'success' && Array.isArray(result.data)) ? result.data : [];

        if (units.length > 0) {
            let optionsHtml = '<option value="">-- Berlaku untuk Semua Satuan --</option>';
            units.forEach(u => {
                const isSelected = preselectedSatuanId && parseInt(preselectedSatuanId) === parseInt(u.satuan_id) ? 'selected' : '';
                const priceFormatted = u.satuan_harga ? ' - Rp ' + Number(u.satuan_harga).toLocaleString('id-ID') : '';
                const konversiText = u.konversi ? ` (Isi: ${parseFloat(u.konversi)})` : '';
                optionsHtml += `<option value="${u.satuan_id}" ${isSelected}>${u.nama_satuan}${konversiText}${priceFormatted}</option>`;
            });
            satuanSelect.innerHTML = optionsHtml;
            satuanContainer.classList.remove('d-none');
        } else {
            satuanContainer.classList.add('d-none');
            satuanSelect.innerHTML = '<option value="">-- Berlaku untuk Semua Satuan --</option>';
        }
    } catch (e) {
        console.warn('Gagal memuat unit multisatuan:', e);
        satuanContainer.classList.add('d-none');
    }
}

function openAddDiscountModal() {
    const form = document.getElementById('discountForm');
    form.reset();
    document.getElementById('formAction').value = 'create';
    document.getElementById('discountId').value = '';
    document.getElementById('discountModalTitle').innerHTML = '<i class="fas fa-plus-circle text-primary me-2"></i>Tambah Promo Diskon';

    // Set default start date = today, end date = +30 days
    const today = new Date().toISOString().split('T')[0];
    const nextMonth = new Date();
    nextMonth.setDate(nextMonth.getDate() + 30);
    const endStr = nextMonth.toISOString().split('T')[0];

    document.getElementById('start_date').value = today;
    document.getElementById('end_date').value = endStr;
    document.getElementById('is_active').checked = true;

    handleMethodChange();
    handleScopeChange();

    if (discountModalInstance) {
        discountModalInstance.show();
    }
}

async function editDiscount(id) {
    try {
        const res = await fetch(`process_discount.php?action=get_single&id=${id}`);
        const result = await res.json();

        if (result.status !== 'success' || !result.data) {
            throw new Error(result.message || 'Gagal mengambil data promo.');
        }

        const data = result.data;
        document.getElementById('formAction').value = 'update';
        document.getElementById('discountId').value = data.id;
        document.getElementById('discountModalTitle').innerHTML = '<i class="fas fa-edit text-primary me-2"></i>Edit Promo Diskon';

        document.getElementById('nama_promo').value = data.nama_promo;
        document.getElementById('jenis_metode').value = data.jenis_metode;
        document.getElementById('nilai_diskon').value = parseFloat(data.nilai_diskon);
        document.getElementById('cakupan').value = data.cakupan;
        document.getElementById('kategori_id').value = data.kategori_id || '';
        document.getElementById('produk_id').value = data.produk_id || '';
        document.getElementById('start_date').value = data.start_date;
        document.getElementById('end_date').value = data.end_date;
        document.getElementById('keterangan').value = data.keterangan || '';
        document.getElementById('is_active').checked = (parseInt(data.is_active) === 1);

        handleMethodChange();
        handleScopeChange();

        if (data.cakupan === 'produk' && data.produk_id) {
            await handleProductChange(data.satuan_id);
        }

        if (discountModalInstance) {
            discountModalInstance.show();
        }
    } catch (err) {
        showAlert(err.message, 'danger');
    }
}

async function saveDiscount(event) {
    event.preventDefault();
    const form = document.getElementById('discountForm');
    const submitBtn = document.getElementById('btnSubmitDiscount');
    const originalText = submitBtn.innerHTML;

    // Client-side date check
    const startDate = document.getElementById('start_date').value;
    const endDate = document.getElementById('end_date').value;
    if (new Date(endDate) < new Date(startDate)) {
        alert('Tanggal berakhir tidak boleh mendahului tanggal mulai!');
        return;
    }

    try {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

        const formData = new FormData(form);
        const res = await fetch('process_discount.php', {
            method: 'POST',
            body: formData
        });

        const result = await res.json();
        if (result.status === 'success') {
            if (discountModalInstance) {
                discountModalInstance.hide();
            }
            showAlert(result.message, 'success');
            setTimeout(() => {
                window.location.reload();
            }, 800);
        } else {
            throw new Error(result.message || 'Terjadi kesalahan saat menyimpan.');
        }
    } catch (err) {
        showAlert(err.message, 'danger');
    } finally {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    }
}

async function toggleDiscountStatus(id) {
    try {
        const formData = new FormData();
        formData.append('action', 'toggle_status');
        formData.append('id', id);

        const res = await fetch('process_discount.php', {
            method: 'POST',
            body: formData
        });

        const result = await res.json();
        if (result.status === 'success') {
            showAlert(result.message, 'success');
            setTimeout(() => {
                window.location.reload();
            }, 600);
        } else {
            throw new Error(result.message || 'Gagal mengubah status.');
        }
    } catch (err) {
        showAlert(err.message, 'danger');
    }
}

async function deleteDiscount(id, promoName) {
    let confirmed = false;
    if (typeof showConfirmDialog === 'function') {
        confirmed = await showConfirmDialog(`Apakah Anda yakin ingin menghapus promo <b>"${promoName}"</b>?<br><br><small class="text-muted">Tindakan ini tidak dapat dibatalkan.</small>`, {
            title: 'Hapus Promo Diskon',
            confirmText: 'Ya, Hapus',
            cancelText: 'Batal',
            tone: 'danger'
        });
    } else {
        confirmed = confirm(`Apakah Anda yakin ingin menghapus promo "${promoName}"? Tindakan ini tidak dapat dibatalkan.`);
    }

    if (!confirmed) {
        return;
    }

    try {
        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('id', id);

        const res = await fetch('process_discount.php', {
            method: 'POST',
            body: formData
        });

        const result = await res.json();
        if (result.status === 'success') {
            showAlert(result.message, 'success');
            const row = document.getElementById(`row-discount-${id}`);
            if (row) {
                row.remove();
            }
            setTimeout(() => {
                window.location.reload();
            }, 800);
        } else {
            throw new Error(result.message || 'Gagal menghapus promo.');
        }
    } catch (err) {
        showAlert(err.message, 'danger');
    }
}
