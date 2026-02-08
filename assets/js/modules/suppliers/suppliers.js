/**
 * Suppliers Module - Specific JavaScript Functions
 */

/**
 * Edit supplier
 * @param {Object} data - Supplier data
 */
function editSupplier(data) {
    document.getElementById('edit_id').value = data.id;
    document.getElementById('edit_nama').value = data.nama;
    document.getElementById('edit_alamat').value = data.alamat || '';
    document.getElementById('edit_telepon').value = data.telepon || '';
    document.getElementById('edit_email').value = data.email || '';
    document.getElementById('edit_kontak_person').value = data.kontak_person || '';
    
    const modal = new bootstrap.Modal(document.getElementById('editSupplierModal'));
    modal.show();
}

/**
 * Delete supplier with confirmation
 * @param {number} id - Supplier ID
 * @param {string} name - Supplier name
 */
function deleteSupplier(id, name) {
    if (!confirmAction(`Hapus supplier "${name}"?`)) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'process_supplier.php';
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'action';
    actionInput.value = 'delete';
    
    const idInput = document.createElement('input');
    idInput.type = 'hidden';
    idInput.name = 'id';
    idInput.value = id;
    
    form.appendChild(actionInput);
    form.appendChild(idInput);
    document.body.appendChild(form);
    form.submit();
}

/**
 * Search suppliers
 * @param {string} query - Search query
 */
function searchSuppliers(query) {
    const cards = document.querySelectorAll('.supplier-card');
    const rows = document.querySelectorAll('.supplier-table tbody tr');
    const lowerQuery = query.toLowerCase();
    
    // Search in grid view
    cards.forEach(card => {
        const name = card.querySelector('.supplier-name').textContent.toLowerCase();
        const code = card.querySelector('.supplier-code')?.textContent.toLowerCase() || '';
        
        if (name.includes(lowerQuery) || code.includes(lowerQuery)) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
    
    // Search in table view
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        if (text.includes(lowerQuery)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

/**
 * Toggle between grid and table view
 * @param {string} view - View type ('grid' or 'table')
 */
function toggleSupplierView(view) {
    const gridView = document.getElementById('supplierGrid');
    const tableView = document.getElementById('supplierTable');
    const gridBtn = document.getElementById('gridViewBtn');
    const tableBtn = document.getElementById('tableViewBtn');
    
    if (view === 'grid') {
        gridView.style.display = 'grid';
        tableView.style.display = 'none';
        gridBtn.classList.add('active');
        tableBtn.classList.remove('active');
    } else {
        gridView.style.display = 'none';
        tableView.style.display = 'block';
        tableBtn.classList.add('active');
        gridBtn.classList.remove('active');
    }
}

/**
 * View supplier details
 * @param {number} id - Supplier ID
 */
function viewSupplierDetails(id) {
    window.location.href = 'supplier_detail.php?id=' + id;
}

// Initialize suppliers page
document.addEventListener('DOMContentLoaded', function() {
    // Search functionality
    const searchInput = document.getElementById('searchSupplier');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            searchSuppliers(this.value);
        });
    }
    
    // View toggle
    const gridViewBtn = document.getElementById('gridViewBtn');
    const tableViewBtn = document.getElementById('tableViewBtn');
    
    if (gridViewBtn) {
        gridViewBtn.addEventListener('click', () => toggleSupplierView('grid'));
    }
    
    if (tableViewBtn) {
        tableViewBtn.addEventListener('click', () => toggleSupplierView('table'));
    }
    
    // Form validation
    const addForm = document.querySelector('#addSupplierModal form');
    if (addForm) {
        addForm.addEventListener('submit', function(e) {
            const nama = this.querySelector('[name="nama"]').value.trim();
            
            if (nama.length < 3) {
                e.preventDefault();
                alert('Nama supplier minimal 3 karakter');
                return false;
            }
        });
    }
    
    const editForm = document.querySelector('#editSupplierModal form');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            const nama = this.querySelector('[name="nama"]').value.trim();
            
            if (nama.length < 3) {
                e.preventDefault();
                alert('Nama supplier minimal 3 karakter');
                return false;
            }
            
            return confirmAction('Update data supplier?');
        });
    }
});
