/**
 * Pelanggan Module - Specific JavaScript Functions
 */

/**
 * Populate edit modal with customer data
 * @param {Object} data - Customer data object
 */
function editPelanggan(data) {
    document.getElementById('edit_id').value = data.id;
    document.getElementById('edit_kode').value = data.kode;
    document.getElementById('edit_nama').value = data.nama;
    document.getElementById('edit_telepon').value = data.telepon || '';
    document.getElementById('edit_surel').value = data.surel || '';
    document.getElementById('edit_kota').value = data.kota || '';
    document.getElementById('edit_alamat').value = data.alamat || '';
    document.getElementById('edit_aktif').value = data.aktif;
    
    const modal = new bootstrap.Modal(document.getElementById('editPelangganModal'));
    modal.show();
}

/**
 * Search pelanggan by name, kode, or phone
 * @param {string} query - Search query
 */
function searchPelanggan(query) {
    const rows = document.querySelectorAll('.pelanggan-table tbody tr');
    const lowerQuery = query.toLowerCase();
    
    rows.forEach(row => {
        const kode = row.cells[0].textContent.toLowerCase();
        const nama = row.cells[1].textContent.toLowerCase();
        const telepon = row.cells[2].textContent.toLowerCase();
        
        if (kode.includes(lowerQuery) || nama.includes(lowerQuery) || telepon.includes(lowerQuery)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

/**
 * Filter pelanggan by status
 * @param {string} status - Status filter (all, active, inactive)
 */
function filterByStatus(status) {
    const rows = document.querySelectorAll('.pelanggan-table tbody tr');
    
    rows.forEach(row => {
        if (status === 'all') {
            row.style.display = '';
        } else {
            const statusBadge = row.querySelector('.badge');
            const rowStatus = statusBadge.textContent.trim();
            
            if (status === 'active' && rowStatus === 'Aktif') {
                row.style.display = '';
            } else if (status === 'inactive' && rowStatus === 'Nonaktif') {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        }
    });
}

/**
 * Validate phone number format
 * @param {string} phone - Phone number
 * @returns {boolean} - Validation result
 */
function validatePhone(phone) {
    const phoneRegex = /^[0-9+\-() ]{8,}$/;
    return phoneRegex.test(phone);
}

/**
 * Validate email format
 * @param {string} email - Email address
 * @returns {boolean} - Validation result
 */
function validateEmail(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}

// Initialize pelanggan page
document.addEventListener('DOMContentLoaded', function() {
    // Add search functionality
    const searchInput = document.getElementById('searchPelanggan');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            searchPelanggan(this.value);
        });
    }
    
    // Add filter functionality
    const filterSelect = document.getElementById('filterStatus');
    if (filterSelect) {
        filterSelect.addEventListener('change', function() {
            filterByStatus(this.value);
        });
    }
    
    // Validate add pelanggan form
    const addForm = document.querySelector('#addPelangganModal form');
    if (addForm) {
        addForm.addEventListener('submit', function(e) {
            const nama = this.querySelector('[name="nama"]').value.trim();
            const telepon = this.querySelector('[name="telepon"]').value.trim();
            const surel = this.querySelector('[name="surel"]').value.trim();
            
            if (nama.length < 3) {
                e.preventDefault();
                alert('Nama pelanggan minimal 3 karakter');
                return false;
            }
            
            if (telepon && !validatePhone(telepon)) {
                e.preventDefault();
                alert('Format nomor telepon tidak valid');
                return false;
            }
            
            if (surel && !validateEmail(surel)) {
                e.preventDefault();
                alert('Format email tidak valid');
                return false;
            }
            
            return true;
        });
    }
    
    // Validate edit pelanggan form
    const editForm = document.querySelector('#editPelangganModal form');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            const nama = this.querySelector('[name="nama"]').value.trim();
            const telepon = this.querySelector('[name="telepon"]').value.trim();
            const surel = this.querySelector('[name="surel"]').value.trim();
            
            if (nama.length < 3) {
                e.preventDefault();
                alert('Nama pelanggan minimal 3 karakter');
                return false;
            }
            
            if (telepon && !validatePhone(telepon)) {
                e.preventDefault();
                alert('Format nomor telepon tidak valid');
                return false;
            }
            
            if (surel && !validateEmail(surel)) {
                e.preventDefault();
                alert('Format email tidak valid');
                return false;
            }
            
            return confirmAction('Apakah Anda yakin ingin mengupdate data pelanggan ini?');
        });
    }
});
