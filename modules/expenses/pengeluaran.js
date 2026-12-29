// Pengeluaran Module JavaScript

let currentExpenseId = null;
let allLoadedExpenses = [];
let reopenExpenseAfterCategory = false;
const modal = new bootstrap.Modal(document.getElementById('addExpenseModal'), {
    backdrop: 'static',
    keyboard: false
});

function openAddCategoryModal() {
    reopenExpenseAfterCategory = document.getElementById('addExpenseModal').classList.contains('show');
    if (reopenExpenseAfterCategory) {
        modal.hide();
    }
    const catModalEl = document.getElementById('addCategoryModal');
    const catModal = bootstrap.Modal.getOrCreateInstance(catModalEl);
    catModal.show();
}

// Load expenses on page load
document.addEventListener('DOMContentLoaded', function() {
    loadCategories(); // Load categories first
    loadExpenses();
    
    // Reset form when modal is hidden (unless temporarily switching to category modal)
    document.getElementById('addExpenseModal').addEventListener('hidden.bs.modal', function() {
        if (!reopenExpenseAfterCategory) {
            resetForm();
        }
    });

    const catModalEl = document.getElementById('addCategoryModal');
    if (catModalEl) {
        catModalEl.addEventListener('hidden.bs.modal', function() {
            if (reopenExpenseAfterCategory) {
                reopenExpenseAfterCategory = false;
                modal.show();
            }
        });
    }
});

// Load categories
function loadCategories() {
    const formData = new FormData();
    formData.append('action', 'get_categories');

    fetch('process_pengeluaran.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Network error: ' + response.statusText);
        }
        return response.text();
    })
    .then(text => {
        try {
            const data = JSON.parse(text);
            if (data.success) {
                // Update main kategori select
                const kategoriSelect = document.getElementById('kategori');
                const currentValue = kategoriSelect.value;
                
                // Clear existing options except first
                while (kategoriSelect.options.length > 1) {
                    kategoriSelect.remove(1);
                }
                
                // Add categories from database
                data.data.forEach(cat => {
                    const option = document.createElement('option');
                    option.value = cat.nama;
                    option.textContent = cat.nama;
                    kategoriSelect.appendChild(option);
                });
                
                // Restore previous selection if exists
                if (currentValue) {
                    kategoriSelect.value = currentValue;
                }

                // Update filter kategori select
                const filterSelect = document.getElementById('filterCategory');
                const filterCurrentValue = filterSelect.value;
                
                // Clear existing options except first
                while (filterSelect.options.length > 1) {
                    filterSelect.remove(1);
                }
                
                // Add categories from database to filter
                data.data.forEach(cat => {
                    const option = document.createElement('option');
                    option.value = cat.nama;
                    option.textContent = cat.nama;
                    filterSelect.appendChild(option);
                });
                
                // Restore previous selection if exists
                if (filterCurrentValue) {
                    filterSelect.value = filterCurrentValue;
                }
            } else {
                console.error('API error:', data.message);
            }
        } catch (e) {
            console.error('JSON Parse error:', e);
            console.error('Response text:', text);
        }
    })
    .catch(error => {
        console.error('Error loading categories:', error);
    });
}

// Load expense list
function loadExpenses() {
    const startDate = document.getElementById('filterDateStart').value;
    const endDate = document.getElementById('filterDateEnd').value;
    const category = document.getElementById('filterCategory').value;

    const formData = new FormData();
    formData.append('action', 'get_list');
    formData.append('start_date', startDate);
    formData.append('end_date', endDate);
    formData.append('category', category);

    fetch('process_pengeluaran.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Network error: ' + response.statusText);
        }
        return response.text();
    })
    .then(text => {
        try {
            const data = JSON.parse(text);
            if (data.success) {
                allLoadedExpenses = Array.isArray(data.data) ? data.data : [];
                applyExpenseSearchFilter();
            } else {
                showAlert('Gagal memuat data: ' + data.message, 'danger');
            }
        } catch (e) {
            console.error('JSON Parse error:', e);
            console.error('Response text:', text);
            showAlert('Error parsing response: ' + e.message, 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('Terjadi kesalahan: ' + error.message, 'danger');
    });
}

function applyExpenseSearchFilter() {
    const searchEl = document.getElementById('searchExpenseInput');
    const q = searchEl ? searchEl.value.trim().toLowerCase() : '';
    const filtered = !q
        ? allLoadedExpenses
        : allLoadedExpenses.filter(exp => {
            const hay = [
                exp.nomor_pengeluaran,
                exp.kategori,
                exp.description,
                exp.metode_pembayaran,
                exp.username,
                exp.notes
            ].join(' ').toLowerCase();
            return hay.includes(q);
        });

    displayExpenses(filtered);
    let total = 0;
    let max = 0;
    filtered.forEach(exp => {
        const val = parseFloat(exp.jumlah || 0) || 0;
        total += val;
        if (val > max) max = val;
    });
    const count = filtered.length;
    const avg = count > 0 ? total / count : 0;
    updateSummary(total, count, avg, max);
}

// Display expenses in table and mobile cards
function displayExpenses(expenses) {
    const tbody = document.getElementById('expenseTableBody');
    const mobileList = document.getElementById('mobileExpenseList');
    const mobileEmpty = document.getElementById('mobileExpenseEmpty');
    tbody.innerHTML = '';
    if (mobileList) mobileList.innerHTML = '';

    if (expenses.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted">Tidak ada data pengeluaran</td></tr>';
        if (mobileEmpty) mobileEmpty.style.display = 'block';
        return;
    }

    if (mobileEmpty) mobileEmpty.style.display = 'none';

    expenses.forEach(expense => {
        const methodBadge = getPaymentMethodBadge(expense.metode_pembayaran);
        const categoryBadge = getCategoryBadge(expense.kategori);

        const row = `
            <tr>
                <td data-label="No Pengeluaran"><strong>${escapeHtml(expense.nomor_pengeluaran)}</strong></td>
                <td data-label="Tanggal">${formatDate(expense.tanggal_pengeluaran)}</td>
                <td data-label="Kategori">${categoryBadge}</td>
                <td data-label="Deskripsi">${escapeHtml(expense.description)}</td>
                <td data-label="Jumlah" style="color: #dc2626; font-weight: 700;"><strong>Rp ${formatCurrency(expense.jumlah)}</strong></td>
                <td data-label="Metode Pembayaran">${methodBadge}</td>
                <td data-label="Pengguna">${escapeHtml(expense.username || '-')}</td>
                <td data-label="Aksi">
                    <div class="btn-group btn-group-sm" role="group">
                        <button class="btn btn-info" onclick="editExpenseRow(${expense.id})" title="Edit">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <button class="btn btn-warning" onclick="viewExpenseDetail(${expense.id})" title="Detail">
                            <i class="fas fa-eye"></i> Detail
                        </button>
                        <button class="btn btn-danger" onclick="deleteExpenseConfirm(${expense.id})" title="Hapus">
                            <i class="fas fa-trash"></i> Hapus
                        </button>
                    </div>
                </td>
            </tr>
        `;
        tbody.innerHTML += row;

        if (mobileList) {
            const card = `
                <article class="mobile-crud-item">
                    <div class="mobile-crud-card-top">
                        <div class="mobile-crud-card-main">
                            <div class="mobile-crud-card-title">${escapeHtml(expense.description)}</div>
                            <div class="mobile-crud-card-subtitle">
                                <span>${escapeHtml(expense.nomor_pengeluaran)}</span>
                                <span>•</span>
                                <span>${formatDate(expense.tanggal_pengeluaran)}</span>
                            </div>
                        </div>
                        ${categoryBadge}
                    </div>
                    <div class="mobile-crud-card-meta">
                        <span>${methodBadge}</span>
                        <span><i class="fas fa-user me-1 text-muted"></i>${escapeHtml(expense.username || '-')}</span>
                    </div>
                    <div class="mobile-crud-metric-row">
                        <div>
                            <div class="mobile-crud-metric-label">Jumlah Pengeluaran</div>
                            <div class="mobile-expenses-amount">Rp ${formatCurrency(expense.jumlah)}</div>
                        </div>
                    </div>
                    <div class="mobile-crud-actions">
                        <button type="button" class="btn btn-outline-secondary btn-sm flex-fill" onclick="viewExpenseDetail(${expense.id})">
                            <i class="fas fa-eye me-1"></i>Detail
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm flex-fill" onclick="editExpenseRow(${expense.id})">
                            <i class="fas fa-edit me-1"></i>Edit
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="deleteExpenseConfirm(${expense.id})" title="Hapus">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                </article>
            `;
            mobileList.insertAdjacentHTML('beforeend', card);
        }
    });
}

// Update summary statistics
function updateSummary(total, count, average, max) {
    document.getElementById('totalExpenses').textContent = formatCurrency(total);
    document.getElementById('transactionCount').textContent = count;
    document.getElementById('averageExpense').textContent = formatCurrency(average);
    document.getElementById('maxExpense').textContent = formatCurrency(max);
}

// Save expense
function saveExpense() {
    const id = document.getElementById('expenseId').value;
    const kategori = document.getElementById('kategori').value;
    const description = document.getElementById('description').value;
    const jumlah = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('jumlah').value) : (parseFloat(document.getElementById('jumlah').value) || 0);
    const metodeP = document.getElementById('metodeP').value;
    const tanggal = document.getElementById('tanggal').value;
    const notes = document.getElementById('notes').value;
    const receiptFile = document.getElementById('receiptFile').files[0];

    // Validation
    if (!kategori || !description || !jumlah || !metodeP || !tanggal) {
        showAlert('Mohon lengkapi semua field yang bertanda merah', 'warning');
        return;
    }

    if (jumlah <= 0) {
        showAlert('Jumlah harus lebih besar dari 0', 'warning');
        return;
    }

    if (receiptFile) {
        const ext = (receiptFile.name.split('.').pop() || '').toLowerCase();
        const allowedExts = ['jpg', 'jpeg', 'png', 'pdf'];
        if (!allowedExts.includes(ext)) {
            showAlert('Format file bukti harus JPG, PNG, atau PDF.', 'warning');
            return;
        }
        if (receiptFile.size > 5 * 1024 * 1024) {
            showAlert('Ukuran file bukti maksimal 5MB.', 'warning');
            return;
        }
    }

    const formData = new FormData();
    formData.append('action', id ? 'edit' : 'add');
    if (id) formData.append('id', id);
    formData.append('kategori', kategori);
    formData.append('description', description);
    formData.append('jumlah', jumlah);
    formData.append('metodeP', metodeP);
    formData.append('tanggal', tanggal);
    formData.append('notes', notes);
    if (receiptFile) formData.append('receiptFile', receiptFile);

    fetch('process_pengeluaran.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert(data.message, 'success');
            modal.hide();
            resetForm();
            loadExpenses();
        } else {
            showAlert('Gagal: ' + data.message, 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('Terjadi kesalahan: ' + error.message, 'danger');
    });
}

// Edit expense
function editExpenseRow(id) {
    const formData = new FormData();
    formData.append('action', 'get_detail');
    formData.append('id', id);

    fetch('process_pengeluaran.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const expense = data.data;
            document.getElementById('expenseId').value = expense.id;
            document.getElementById('kategori').value = expense.kategori;
            document.getElementById('description').value = expense.description;
            const jmlEl = document.getElementById('jumlah');
            if (jmlEl) {
                if (window.POSRupiah) window.POSRupiah.setValue(jmlEl, expense.jumlah);
                else jmlEl.value = expense.jumlah;
            }
            document.getElementById('metodeP').value = expense.metode_pembayaran;
            document.getElementById('tanggal').value = expense.tanggal_pengeluaran;
            document.getElementById('notes').value = expense.notes || '';
            
            document.getElementById('modalTitle').textContent = 'Edit Pengeluaran';
            currentExpenseId = id;
            modal.show();
        } else {
            showAlert('Gagal memuat data: ' + data.message, 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('Terjadi kesalahan: ' + error.message, 'danger');
    });
}

// View expense detail
function viewExpenseDetail(id) {
    const formData = new FormData();
    formData.append('action', 'get_detail');
    formData.append('id', id);

    fetch('process_pengeluaran.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const expense = data.data;
            const methodBadge = getPaymentMethodBadge(expense.metode_pembayaran);
            const categoryBadge = getCategoryBadge(expense.kategori);
            
            let receiptInfo = '';
            if (expense.receipt_file) {
                receiptInfo = `<p><strong>Bukti:</strong> <a href="../../assets/uploads/receipts/${escapeHtml(expense.receipt_file)}" target="_blank" class="btn btn-sm btn-info"><i class="fas fa-file"></i> Lihat Bukti</a></p>`;
            }

            const detailContent = `
                <p><strong>No Pengeluaran:</strong> ${escapeHtml(expense.nomor_pengeluaran)}</p>
                <p><strong>Tanggal:</strong> ${formatDate(expense.tanggal_pengeluaran)}</p>
                <p><strong>Kategori:</strong> ${categoryBadge}</p>
                <p><strong>Deskripsi:</strong> ${escapeHtml(expense.description)}</p>
                <p><strong>Jumlah:</strong> <strong class="text-danger">Rp ${formatCurrency(expense.jumlah)}</strong></p>
                <p><strong>Metode Pembayaran:</strong> ${methodBadge}</p>
                <p><strong>Pengguna:</strong> ${escapeHtml(expense.username || '-')}</p>
                <p><strong>Catatan:</strong> ${escapeHtml(expense.notes || '-')}</p>
                ${receiptInfo}
                <p><strong>Dibuat:</strong> ${formatDate(expense.created_at)}</p>
            `;

            document.getElementById('detailContent').innerHTML = detailContent;
            const detailModal = new bootstrap.Modal(document.getElementById('detailModal'));
            detailModal.show();
        } else {
            showAlert('Gagal memuat detail: ' + data.message, 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('Terjadi kesalahan: ' + error.message, 'danger');
    });
}

// Delete expense with confirmation
function deleteExpenseConfirm(id) {
    const ask = (message, options) => {
        if (typeof showConfirmDialog === 'function') {
            return showConfirmDialog(message, options);
        }
        return Promise.resolve(confirm(message));
    };

    ask('Apakah Anda yakin ingin menghapus pengeluaran ini?', {
        title: 'Konfirmasi Hapus',
        confirmText: 'Ya, Hapus',
        tone: 'danger'
    }).then((confirmed) => {
        if (!confirmed) return;
        deleteExpense(id);
    });
}

// Delete expense
function deleteExpense(id) {
    const formData = new FormData();
    formData.append('action', 'delete');
    formData.append('id', id);

    fetch('process_pengeluaran.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert(data.message, 'success');
            loadExpenses();
        } else {
            showAlert('Gagal: ' + data.message, 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('Terjadi kesalahan: ' + error.message, 'danger');
    });
}

// Filter expenses
function filterExpenses() {
    loadExpenses();
}

// Reset form
function resetForm() {
    document.getElementById('expenseForm').reset();
    document.getElementById('expenseId').value = '';
    document.getElementById('modalTitle').textContent = 'Tambah Pengeluaran Baru';
    document.getElementById('tanggal').value = new Date().toISOString().split('T')[0];
    currentExpenseId = null;
}

// Helper functions
function formatDate(dateString) {
    const options = { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' };
    return new Date(dateString).toLocaleDateString('id-ID', options);
}

function formatCurrency(value) {
    return new Intl.NumberFormat('id-ID').format(value);
}

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, m => map[m]);
}

function getPaymentMethodBadge(method) {
    const badges = {
        'cash': '<span class="badge badge-cash">Tunai</span>',
        'transfer': '<span class="badge badge-transfer">Transfer</span>',
        'debit': '<span class="badge badge-debit">Debit</span>',
        'credit': '<span class="badge badge-credit">Kredit</span>'
    };
    return badges[method] || '<span class="badge bg-secondary">Unknown</span>';
}

function getCategoryBadge(category) {
    const categoryLower = (category || '').toLowerCase();
    const badges = {
        'utilitas': '<span class="badge badge-utilitas">Utilitas</span>',
        'transportasi': '<span class="badge badge-transportasi">Transportasi</span>',
        'akomodasi': '<span class="badge badge-akomodasi">Akomodasi</span>',
        'promosi': '<span class="badge badge-promosi">Promosi</span>',
        'lainnya': '<span class="badge badge-lainnya">Lainnya</span>'
    };
    return badges[categoryLower] || `<span class="badge bg-secondary">${escapeHtml(category)}</span>`;
}

// Save new category
function saveCategory() {
    const nama = document.getElementById('categoryName').value.trim();
    const deskripsi = document.getElementById('categoryDesc').value.trim();

    console.log('Saving category:', nama, deskripsi);

    if (!nama) {
        showAlert('Nama kategori tidak boleh kosong', 'warning');
        return;
    }

    const formData = new FormData();
    formData.append('action', 'add_category');
    formData.append('nama', nama);
    formData.append('deskripsi', deskripsi);

    fetch('process_pengeluaran.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log('Response status:', response.status);
        if (!response.ok) {
            throw new Error('HTTP error, status = ' + response.status);
        }
        return response.text();
    })
    .then(text => {
        console.log('Response text:', text);
        try {
            const data = JSON.parse(text);
            console.log('Response data:', data);
            if (data.success) {
                showAlert('Kategori berhasil ditambahkan!', 'success');
                
                // Reset form
                document.getElementById('categoryForm').reset();
                
                // Close modal with delay
                setTimeout(() => {
                    const categoryModal = bootstrap.Modal.getInstance(document.getElementById('addCategoryModal'));
                    if (categoryModal) {
                        categoryModal.hide();
                    }
                    // Reload categories
                    loadCategories();
                }, 500);
            } else {
                showAlert('Gagal: ' + data.message, 'danger');
            }
        } catch (e) {
            console.error('JSON Parse error:', e);
            console.error('Response text:', text);
            showAlert('Error parsing response: ' + e.message, 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('Terjadi kesalahan: ' + error.message, 'danger');
    });
}

function showAlert(message, type = 'info') {
    // Create alert element
    const alertId = 'alert-' + Date.now();
    const alertHtml = `
        <div id="${alertId}" class="alert alert-${type} alert-dismissible fade show position-fixed mobile-expenses-toast shadow" 
             role="alert" style="top: 16px; right: 16px; z-index: 9999; max-width: 420px;">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    `;
    
    const alertContainer = document.body;
    alertContainer.insertAdjacentHTML('beforeend', alertHtml);
    
    // Auto dismiss after 5 seconds
    setTimeout(() => {
        const alertElement = document.getElementById(alertId);
        if (alertElement) {
            const alert = new bootstrap.Alert(alertElement);
            alert.close();
        }
    }, 5000);
}
