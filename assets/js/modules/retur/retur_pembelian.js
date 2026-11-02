/**
 * Retur Pembelian - Frontend Logic
 * Handles form management, AJAX calls, and user interactions
 * WITH CASCADING DROPDOWNS AND MULTIPLE ITEM SELECTION
 */

const currentTransactionType = 'pembelian';
let currentItems = [];
let selectedItems = {};

function ensureReturAlertStyles() {
    if (document.getElementById('returCenterAlertStyle')) return;

    const style = document.createElement('style');
    style.id = 'returCenterAlertStyle';
    style.textContent = `
        .retur-center-alert-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.42);
            backdrop-filter: blur(2px);
            z-index: 2000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            animation: returAlertFadeIn .18s ease-out;
        }
        .retur-center-alert-card {
            width: min(540px, 100%);
            background: #ffffff;
            border-radius: 14px;
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.35);
            overflow: hidden;
            transform: translateY(0);
            animation: returAlertPop .2s ease-out;
        }
        .retur-center-alert-head {
            padding: 12px 16px;
            background: linear-gradient(135deg, #e2455b 0%, #b81f39 100%);
            color: #fff;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .retur-center-alert-body {
            padding: 18px 16px 16px;
            color: #253046;
            line-height: 1.5;
            font-size: 15px;
        }
        .retur-center-alert-close {
            border: 0;
            background: transparent;
            color: #fff;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
            opacity: 0.9;
        }
        .retur-center-alert-close:hover { opacity: 1; }
        @keyframes returAlertFadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes returAlertPop {
            from { opacity: 0; transform: translateY(8px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
    `;
    document.head.appendChild(style);
}

function showCenteredReturAlert(message, title = 'Error') {
    ensureReturAlertStyles();

    const oldAlert = document.getElementById('returCenterAlert');
    if (oldAlert) oldAlert.remove();

    const backdrop = document.createElement('div');
    backdrop.id = 'returCenterAlert';
    backdrop.className = 'retur-center-alert-backdrop';
    backdrop.innerHTML = `
        <div class="retur-center-alert-card" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="retur-center-alert-head">
                <span><i class="fas fa-triangle-exclamation me-2"></i>${title}</span>
                <button class="retur-center-alert-close" aria-label="Tutup">&times;</button>
            </div>
            <div class="retur-center-alert-body"></div>
        </div>
    `;

    backdrop.querySelector('.retur-center-alert-body').textContent = String(message || 'Terjadi kesalahan.');

    const closeAlert = () => backdrop.remove();
    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) closeAlert();
    });
    backdrop.querySelector('.retur-center-alert-close').addEventListener('click', closeAlert);

    document.body.appendChild(backdrop);
}

/**
 * Premium toast notifier for retur module.
 */
function showReturToast(message, type = 'info') {
    let container = document.getElementById('returToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'returToastContainer';
        container.className = 'toast-container position-fixed top-0 end-0 p-3';
        container.style.zIndex = '1200';
        document.body.appendChild(container);
    }

    const normalized = String(message || '').toLowerCase();
    let theme = type;
    if (theme === 'info') {
        if (normalized.includes('berhasil')) theme = 'success';
        else if (normalized.includes('error') || normalized.includes('gagal')) theme = 'danger';
        else if (normalized.includes('tidak valid') || normalized.includes('pilih') || normalized.includes('melebihi')) theme = 'warning';
    }

    const themeMap = {
        success: { icon: 'check-circle', title: 'Berhasil', cls: 'text-bg-success' },
        danger: { icon: 'triangle-exclamation', title: 'Error', cls: 'text-bg-danger' },
        warning: { icon: 'circle-exclamation', title: 'Perhatian', cls: 'text-bg-warning' },
        info: { icon: 'circle-info', title: 'Info', cls: 'text-bg-primary' }
    };
    const cfg = themeMap[theme] || themeMap.info;

    if (theme === 'danger') {
        showCenteredReturAlert(message, cfg.title);
        return;
    }

    const toastEl = document.createElement('div');
    toastEl.className = `toast align-items-center border-0 shadow-lg ${cfg.cls}`;
    toastEl.setAttribute('role', 'alert');
    toastEl.setAttribute('aria-live', 'assertive');
    toastEl.setAttribute('aria-atomic', 'true');
    toastEl.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">
                <div class="fw-bold mb-1"><i class="fas fa-${cfg.icon} me-2"></i>${cfg.title}</div>
                <div>${message}</div>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    `;

    container.appendChild(toastEl);
    const toast = new bootstrap.Toast(toastEl, { delay: 4200 });
    toast.show();
    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
}

// Replace default browser alert popup with nicer toast in this module.
window.alert = function(message) {
    showReturToast(message, 'info');
};

/**
 * Safe JSON parsing from fetch response
 */
function safeJsonParse(response) {
    return response.text().then(text => {
        console.log('[API Response]', {
            status: response.status,
            ok: response.ok,
            textLength: text.length,
            preview: text.substring(0, 150)
        });
        
        if (!text) {
            throw new Error('Empty response from server');
        }
        
        try {
            return JSON.parse(text);
        } catch (e) {
            const errorMsg = 'Invalid JSON: ' + e.message + ' | Response preview: ' + text.substring(0, 100);
            console.error('[JSON Parse Error]', errorMsg);
            throw new Error(errorMsg);
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    // Initialize event listeners
    const formRetur = document.getElementById('formRetur');
    if (formRetur) {
        formRetur.addEventListener('submit', handleFormSubmit);
    }
    
    // Load dates on modal open
    const formModal = document.getElementById('formModal');
    if (formModal) {
        formModal.addEventListener('show.bs.modal', loadTransactionDates);
    }
});

/**
 * Reset form to initial state
 */
function resetForm() {
    const formRetur = document.getElementById('formRetur');
    formRetur.reset();
    document.getElementById('id').value = '';
    document.getElementById('selected_transaction_id').value = '';
    document.getElementById('edit_mode').value = '0';
    
    const modalTitle = document.getElementById('modalTitle');
    if (modalTitle) {
        modalTitle.innerHTML = '<i class="fas fa-plus-circle"></i> Tambah Retur Pembelian';
    }
    
    // Reset dropdowns
    document.getElementById('tanggal_transaksi').innerHTML = '<option value="">-- Pilih Tanggal --</option>';
    document.getElementById('nomor_sj').innerHTML = '<option value="">-- Pilih No Pembelian --</option>';
    document.getElementById('nomor_sj').disabled = true;
    document.getElementById('itemsList').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Pilih tanggal dan no pembelian terlebih dahulu</td></tr>';
    
    currentItems = [];
    selectedItems = {};
    
    document.getElementById('alasan_retur').value = '';
    document.getElementById('keterangan').value = '';
    document.getElementById('itemDetailsContainer').innerHTML = '';
}

/**
 * Load transaction dates via AJAX
 */
function loadTransactionDates() {
    fetch('../../modules/retur/api/get_transaction_dates.php?type=' + currentTransactionType)
        .then(response => {
            console.log('Response status:', response.status);
            if (!response.ok) {
                throw new Error('Network response status: ' + response.status);
            }
            return safeJsonParse(response);
        })
        .then(data => {
            console.log('Dates data received:', data);
            if (!data.dates || data.dates.length === 0) {
                alert('Tidak ada data tanggal pembelian');
                return;
            }
            
            const dateSelect = document.getElementById('tanggal_transaksi');
            dateSelect.innerHTML = '<option value="">-- Pilih Tanggal --</option>';
            
            data.dates.forEach(date => {
                const option = document.createElement('option');
                option.value = date.tanggal;
                option.textContent = date.label;
                dateSelect.appendChild(option);
            });
        })
        .catch(error => {
            console.error('Error loading dates:', error);
            console.error('Error message:', error.message);
            alert('Gagal memuat daftar tanggal: ' + error.message);
        });
}

/**
 * Load SJ/No Pembelian list when date is selected
 */
function loadSJList() {
    const tanggal = document.getElementById('tanggal_transaksi').value;
    const sjSelect = document.getElementById('nomor_sj');
    
    if (!tanggal) {
        sjSelect.innerHTML = '<option value="">-- Pilih No Pembelian --</option>';
        sjSelect.disabled = true;
        document.getElementById('itemsList').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Pilih tanggal terlebih dahulu</td></tr>';
        return;
    }
    
    console.log('Loading SJ list for date:', tanggal);
    
    fetch('../../modules/retur/api/get_sj_by_date.php?type=' + currentTransactionType + '&tanggal=' + encodeURIComponent(tanggal))
        .then(response => {
            console.log('SJ List response status:', response.status);
            if (!response.ok) {
                throw new Error('Network response status: ' + response.status);
            }
            return safeJsonParse(response);
        })
        .then(data => {
            console.log('SJ List data received:', data);
            if (!data.sj_list || data.sj_list.length === 0) {
                alert('Tidak ada data pembelian untuk tanggal ini');
                document.getElementById('itemsList').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Tidak ada data pembelian untuk tanggal ini</td></tr>';
                return;
            }
            
            sjSelect.innerHTML = '<option value="">-- Pilih No Pembelian --</option>';
            
            data.sj_list.forEach(sj => {
                const option = document.createElement('option');
                option.value = sj.id;
                option.textContent = sj.nomor_sj + ' - ' + sj.pihak_lain + ' - Rp ' + formatCurrency(sj.total);
                sjSelect.appendChild(option);
            });
            
            sjSelect.disabled = false;
            document.getElementById('itemsList').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Pilih no pembelian untuk melihat item</td></tr>';
        })
        .catch(error => {
            console.error('Error loading Pembelian list:', error);
            console.error('Error message:', error.message);
            alert('Gagal memuat daftar Pembelian: ' + error.message);
        });
}

/**
 * Load items when Pembelian is selected
 */
function loadItemsFromSJ() {
    const sjId = document.getElementById('nomor_sj').value;
    
    if (!sjId) {
        document.getElementById('itemsList').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Pilih no pembelian terlebih dahulu</td></tr>';
        selectedItems = {};
        return;
    }
    
    console.log('Loading items for SJ ID:', sjId);
    
    fetch('../../modules/retur/api/get_items_by_sj.php?type=' + currentTransactionType + '&id=' + encodeURIComponent(sjId))
        .then(response => {
            console.log('Items response status:', response.status);
            if (!response.ok) {
                throw new Error('Network response status: ' + response.status);
            }
            return safeJsonParse(response);
        })
        .then(data => {
            console.log('Items data received:', data);
            if (!data.items || data.items.length === 0) {
                alert('Tidak ada item dalam transaksi ini');
                document.getElementById('itemsList').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Tidak ada item dalam transaksi ini</td></tr>';
                return;
            }
            
            currentItems = data.items;
            renderItemsTable();
        })
        .catch(error => {
            console.error('Error loading items:', error);
            console.error('Error message:', error.message);
            alert('Gagal memuat daftar item: ' + error.message);
        });
}

/**
 * Render items table
 */
function renderItemsTable() {
    const itemsList = document.getElementById('itemsList');
    
    if (currentItems.length === 0) {
        itemsList.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Tidak ada item dalam transaksi ini</td></tr>';
        return;
    }
    
    const sjId = document.getElementById('nomor_sj').value;
    
    itemsList.innerHTML = currentItems.map((item, idx) => `
        <tr>
            <td>
                <input type="checkbox" class="form-check-input item-checkbox" value="${item.id}" 
                       data-item-index="${idx}" onchange="handleItemSelection()">
            </td>
            <td>${item.kode_produk || '-'}</td>
            <td>${item.nama_produk}</td>
            <td style="text-align: center;">${item.jumlah}</td>
            <td>${item.satuan_digunakan}</td>
            <td style="text-align: right;">Rp ${formatCurrency(item.harga_satuan)}</td>
            <td style="text-align: right;">Rp ${formatCurrency(item.subtotal)}</td>
        </tr>
    `).join('');
}

/**
 * Toggle all items checkbox
 */
function toggleAllItems() {
    const selectAllCheckbox = document.getElementById('selectAllItems');
    const itemCheckboxes = document.querySelectorAll('.item-checkbox');
    
    itemCheckboxes.forEach(checkbox => {
        checkbox.checked = selectAllCheckbox.checked;
    });
    
    handleItemSelection();
}

/**
 * Handle item selection and update details
 */
function handleItemSelection() {
    const checkboxes = document.querySelectorAll('.item-checkbox:checked');
    selectedItems = {};
    
    checkboxes.forEach(checkbox => {
        const itemIdx = parseInt(checkbox.getAttribute('data-item-index'));
        const item = currentItems[itemIdx];
        selectedItems[item.id] = {
            ...item,
            jumlah_retur: item.jumlah,
            idx: itemIdx
        };
    });
    
    renderItemDetails();
}

/**
 * Render item detail inputs for each selected item
 */
function renderItemDetails() {
    const container = document.getElementById('itemDetailsContainer');
    
    if (Object.keys(selectedItems).length === 0) {
        container.innerHTML = '';
        return;
    }
    
    const detailsHtml = Object.values(selectedItems).map((item, idx) => `
        <div class="card mb-3">
            <div class="card-header" style="background-color: #f8f9fa;">
                <strong>${item.kode_produk || '-'} - ${item.nama_produk}</strong>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Jumlah Asal</label>
                        <div class="form-control-plaintext"><strong>${item.jumlah}</strong></div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Jumlah Retur <span class="text-danger">*</span></label>
                        <input type="number" class="form-control jumlah-retur-input" 
                               data-item-id="${item.id}" name="jumlah_retur_${item.id}" 
                               min="1" max="${item.jumlah}" value="${item.jumlah}" required>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Satuan</label>
                        <div class="form-control-plaintext">${item.satuan_digunakan}</div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Harga Satuan</label>
                        <div class="form-control-plaintext">Rp ${formatCurrency(item.harga_satuan)}</div>
                    </div>
                </div>
            </div>
        </div>
    `).join('');
    
    container.innerHTML = detailsHtml;
    
    // Add event listeners to jumlah inputs
    document.querySelectorAll('.jumlah-retur-input').forEach(input => {
        input.addEventListener('change', function() {
            const itemId = this.getAttribute('data-item-id');
            const newValue = parseInt(this.value) || 0;
            if (selectedItems[itemId]) {
                selectedItems[itemId].jumlah_retur = newValue;
            }
        });
    });
}

/**
 * Delete return record
 */
function deleteRetur(id, nomorRetur) {
    if (!id) {
        alert('ID tidak valid');
        return;
    }

    document.getElementById('deleteReturId').value = id;
    document.getElementById('deleteReturNomor').textContent = nomorRetur;
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
    deleteModal.show();
}

/**
 * Confirm delete return record from custom modal
 */
function confirmDeleteRetur() {
    const id = document.getElementById('deleteReturId').value;
    if (!id) {
        alert('ID retur tidak valid');
        return;
    }

    fetch('../../modules/retur/api/delete_retur_pembelian.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({ id: id })
    })
    .then(response => {
        if (!response.ok) throw new Error('Network response was not ok');
        return safeJsonParse(response);
    })
    .then(data => {
        if (data.success) {
            const modalEl = document.getElementById('deleteConfirmModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
            alert('Retur berhasil dihapus');
            location.reload();
        } else {
            alert('Error: ' + (data.message || 'Gagal menghapus retur'));
        }
    })
    .catch(error => {
        console.error('Error deleting return:', error);
        alert('Terjadi kesalahan saat menghapus retur: ' + error.message);
    });
}

/**
 * Handle form submission
 */
function handleFormSubmit(e) {
    e.preventDefault();
    
    // Validate required fields
    if (!document.getElementById('tanggal_transaksi').value) {
        alert('Pilih tanggal transaksi terlebih dahulu');
        return;
    }
    
    if (!document.getElementById('nomor_sj').value) {
        alert('Pilih no pembelian terlebih dahulu');
        return;
    }
    
    if (Object.keys(selectedItems).length === 0) {
        alert('Pilih minimal satu item untuk diretur');
        return;
    }
    
    if (!document.getElementById('alasan_retur').value) {
        alert('Pilih alasan retur');
        return;
    }

    // Submit form via AJAX
    submitFormAjax();
}

/**
 * Submit form via AJAX for real-time table update
 */
function submitFormAjax() {
    const form = document.getElementById('formRetur');
    const submitBtn = form.querySelector('button[type="submit"]');
    const isEditMode = document.getElementById('edit_mode').value === '1';
    
    // Update jumlah_retur from input fields before submit
    document.querySelectorAll('.jumlah-retur-input').forEach(input => {
        const itemId = input.getAttribute('data-item-id');
        if (selectedItems[itemId]) {
            selectedItems[itemId].jumlah_retur = parseInt(input.value) || 0;
        }
    });
    
    // Validate that at least one item has jumlah_retur > 0
    const validItems = Object.values(selectedItems).filter(item => item.jumlah_retur > 0);
    if (validItems.length === 0) {
        alert('Minimal satu item harus memiliki jumlah retur > 0');
        return;
    }
    
    const formData = new FormData(form);
    
    // Add selected items data
    formData.append('selected_items', JSON.stringify(selectedItems));
    
    // Show loading state
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
    
    // Determine which API endpoint to use
    const apiEndpoint = isEditMode ? 'api/update_retur_pembelian.php' : 'api/process_retur_pembelian.php';
    
    fetch(apiEndpoint, {
        method: 'POST',
        body: formData
    })
    .then(response => {
        const contentType = response.headers.get('content-type');
        if (contentType && contentType.includes('application/json')) {
            return response.json().then(data => ({
                ok: response.ok,
                data: data
            }));
        } else {
            setTimeout(() => {
                location.reload();
            }, 500);
            throw new Error('Form processed - reloading page');
        }
    })
    .then(result => {
        if (!result.ok) {
            alert('Error: ' + (result.data.message || 'Terjadi kesalahan'));
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
            return;
        }

        // Close modal
        const modalElement = document.getElementById('formModal');
        if (modalElement) {
            const modal = bootstrap.Modal.getInstance(modalElement);
            if (modal) modal.hide();
        }
        
        // Show success message
        alert(result.data.message || (isEditMode ? 'Retur berhasil diperbarui' : 'Retur berhasil disimpan'));
        
        // Reload table data
        location.reload();
        
        // Reset form
        resetForm();
    })
    .catch(error => {
        console.error('Error submitting form:', error);
        if (error.message.includes('reloading')) {
            return;
        }
        alert('Terjadi kesalahan: ' + error.message);
    })
    .finally(() => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    });
}

/**
 * Edit existing return record
 */
function editRetur(id) {
    if (!id) {
        alert('ID tidak valid');
        return;
    }

    fetch('../../modules/retur/api/get_retur_pembelian_details.php?id=' + id)
        .then(response => {
            if (!response.ok) throw new Error('Network response was not ok');
            return safeJsonParse(response);
        })
        .then(data => {
            if (data.error) {
                alert('Error: ' + data.error);
                return;
            }
            populateEditForm(data);
        })
        .catch(error => {
            console.error('Error loading return details:', error);
            alert('Gagal memuat detail retur: ' + error.message);
        });
}

/**
 * Populate form for editing
 */
function populateEditForm(data) {
    document.getElementById('id').value = data.id || '';
    document.getElementById('selected_transaction_id').value = data.pembelian_id || '';
    document.getElementById('edit_mode').value = '1'; // Mark as edit mode
    
    const modalTitle = document.getElementById('modalTitle');
    if (modalTitle) {
        modalTitle.innerHTML = '<i class="fas fa-edit"></i> Edit Retur Pembelian - ' + data.nomor_retur;
    }
    
    // Populate other fields
    document.getElementById('alasan_retur').value = data.alasan_retur || '';
    document.getElementById('keterangan').value = data.keterangan || '';
    
    // Pre-populate with existing item
    selectedItems = {
        [data.pembelian_id]: {
            id: data.pembelian_id,
            kode_produk: data.kode_produk || '',
            nama_produk: data.nama_produk,
            jumlah: data.jumlah_asli || 0, // Original purchase quantity
            jumlah_retur: data.jumlah_retur,
            satuan_digunakan: data.satuan_digunakan,
            harga_satuan: data.harga_satuan,
            idx: 0
        }
    };
    
    // Show item details immediately
    renderItemDetails();
    
    openModal('formModal');
}

/**
 * Open Bootstrap modal by ID
 */
function openModal(modalId) {
    const modalElement = document.getElementById(modalId);
    if (!modalElement) {
        console.error('Modal element not found:', modalId);
        alert('Modal tidak ditemukan. Halaman mungkin belum sepenuhnya dimuat.');
        return;
    }
    const modal = new bootstrap.Modal(modalElement);
    modal.show();
}

/**
 * Format currency to IDR format
 */
function formatCurrency(value) {
    return parseInt(value).toLocaleString('id-ID');
}

/**
 * Approve return
 */
function approveRetur(id, nomorRetur) {
    if (!id) {
        alert('ID tidak valid');
        return;
    }

    // Show approval modal
    const modalElement = document.getElementById('approvalModal');
    const approvalReturId = document.getElementById('approvalReturId');
    const approvalReturNomor = document.getElementById('approvalReturNomor');
    const approvalStatus = document.getElementById('approvalStatus');
    const approvalKeterangan = document.getElementById('approvalKeterangan');
    const approvalTitle = document.getElementById('approvalTitle');
    const approvalBtn = document.getElementById('approvalBtn');

    if (!modalElement || !approvalReturId || !approvalReturNomor || !approvalStatus || !approvalKeterangan || !approvalTitle || !approvalBtn) {
        alert('Modal tidak ditemukan. Halaman mungkin belum sepenuhnya dimuat.');
        return;
    }
    const modal = new bootstrap.Modal(modalElement);
    approvalReturId.value = id;
    approvalReturNomor.textContent = nomorRetur;
    approvalStatus.value = 'approved';
    approvalKeterangan.value = '';
    approvalTitle.textContent = 'Setujui Retur';
    approvalBtn.className = 'btn btn-success';
    approvalBtn.textContent = 'Setujui Retur';
    modal.show();
}

/**
 * Reject return
 */
function rejectRetur(id, nomorRetur) {
    if (!id) {
        alert('ID tidak valid');
        return;
    }

    // Show rejection modal
    const modalElement = document.getElementById('approvalModal');
    const approvalReturId = document.getElementById('approvalReturId');
    const approvalReturNomor = document.getElementById('approvalReturNomor');
    const approvalStatus = document.getElementById('approvalStatus');
    const approvalKeterangan = document.getElementById('approvalKeterangan');
    const approvalTitle = document.getElementById('approvalTitle');
    const approvalBtn = document.getElementById('approvalBtn');

    if (!modalElement || !approvalReturId || !approvalReturNomor || !approvalStatus || !approvalKeterangan || !approvalTitle || !approvalBtn) {
        alert('Modal tidak ditemukan. Halaman mungkin belum sepenuhnya dimuat.');
        return;
    }
    const modal = new bootstrap.Modal(modalElement);
    approvalReturId.value = id;
    approvalReturNomor.textContent = nomorRetur;
    approvalStatus.value = 'rejected';
    approvalKeterangan.value = '';
    approvalTitle.textContent = 'Tolak Retur';
    approvalBtn.className = 'btn btn-danger';
    approvalBtn.textContent = 'Tolak Retur';
    modal.show();
}

/**
 * Submit approval/rejection
 */
function submitApproval() {
    const approvalReturId = document.getElementById('approvalReturId');
    const approvalStatus = document.getElementById('approvalStatus');
    const approvalKeterangan = document.getElementById('approvalKeterangan');

    if (!approvalReturId || !approvalStatus || !approvalKeterangan) {
        alert('Komponen approval tidak ditemukan. Silakan refresh halaman.');
        return;
    }

    const id = approvalReturId.value;
    const status = approvalStatus.value;
    const keterangan = approvalKeterangan.value;

    if (!id || !status) {
        alert('Data tidak lengkap');
        return;
    }

    const apiUrl = '../../modules/retur/api/approve_retur_pembelian.php';
    
    fetch(apiUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            id: id,
            status: status,
            keterangan_persetujuan: keterangan
        })
    })
    .then(response => {
        return safeJsonParse(response).then(data => ({ status: response.status, data }));
    })
    .then(({ status, data }) => {
        if (status === 200 && data.success) {
            alert(data.message);
            location.reload();
        } else {
            alert('Error: ' + (data.message || 'Gagal melakukan approval'));
        }
    })
    .catch(error => {
        console.error('Error submitting approval:', error);
        alert('Terjadi kesalahan: ' + error.message);
    });
}
