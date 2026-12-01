/**
 * Category Management - Specific JavaScript Functions
 * POS System - Toko Beras
 */

let editCategoryModal = null;
let deleteCategoryConfirmModal = null;
let pendingDeleteCategoryId = null;

function getEditCategoryModal() {
    if (!editCategoryModal) {
        const el = document.getElementById('editModal');
        if (el && typeof bootstrap !== 'undefined') {
            editCategoryModal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
        }
    }
    return editCategoryModal;
}

function getDeleteCategoryConfirmModal() {
    if (!deleteCategoryConfirmModal) {
        const el = document.getElementById('deleteConfirmModal');
        if (el && typeof bootstrap !== 'undefined') {
            deleteCategoryConfirmModal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
        }
    }
    return deleteCategoryConfirmModal;
}

function editCategory(data) {
    const editId = document.getElementById('editId');
    const editNama = document.getElementById('editNama');
    const editDeskripsi = document.getElementById('editDeskripsi');
    const editPajakMode = document.getElementById('editPajakMode');
    const editPajakPersen = document.getElementById('editPajakPersen');
    
    if (editId) editId.value = data.id || '';
    if (editNama) editNama.value = data.nama_kategori || data.nama || '';
    if (editDeskripsi) editDeskripsi.value = data.deskripsi || '';
    if (editPajakMode) editPajakMode.value = data.pajak_penjualan_mode || 'inherit';
    if (editPajakPersen) editPajakPersen.value = data.pajak_penjualan_persen !== null && data.pajak_penjualan_persen !== undefined ? data.pajak_penjualan_persen : '';
    
    const modal = getEditCategoryModal();
    if (modal) {
        modal.show();
    }
}

function showDeleteConfirm(id) {
    pendingDeleteCategoryId = id;
    const modal = getDeleteCategoryConfirmModal();
    if (modal) {
        modal.show();
    } else if (confirm('Apakah Anda yakin ingin menghapus kategori ini?')) {
        confirmDeleteCategory();
    }
}

function confirmDeleteCategory() {
    if (pendingDeleteCategoryId) {
        window.location.href = 'process_kategori.php?action=delete&id=' + pendingDeleteCategoryId;
    }
}

// Event listeners for category page buttons
document.addEventListener('DOMContentLoaded', function() {
    // Edit buttons
    document.querySelectorAll('.btn-edit-category').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            try {
                const data = JSON.parse(this.getAttribute('data-kategori'));
                editCategory(data);
            } catch (err) {
                console.error('Error parsing category data:', err);
            }
        });
    });
    
    // Delete buttons
    document.querySelectorAll('.btn-delete-category').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const id = this.getAttribute('data-id');
            showDeleteConfirm(id);
        });
    });

    // Confirm delete button in modal
    const confirmBtn = document.getElementById('confirmDeleteBtn');
    if (confirmBtn) {
        confirmBtn.addEventListener('click', function() {
            confirmDeleteCategory();
        });
    }
});
