/**
 * Users Module - Specific JavaScript Functions
 */

/**
 * Edit user
 * @param {Object} data - User data
 */
function editUser(data) {
    document.getElementById('edit_id').value = data.id;
    document.getElementById('edit_username').value = data.nama_pengguna;
    document.getElementById('edit_role').value = data.peran;
    document.getElementById('edit_password').value = '';
    document.getElementById('edit_password').required = false;
    document.getElementById('passwordHelp').style.display = 'block';
    document.getElementById('modalTitle').innerText = 'Edit Pengguna';
    document.getElementById('btnSubmit').innerText = 'Update';
    
    const modal = new bootstrap.Modal(document.getElementById('editUserModal'));
    modal.show();
}

/**
 * Delete user with confirmation
 * @param {number} id - User ID
 * @param {string} username - Username
 */
function deleteUser(id, username) {
    if (!confirmAction(`Hapus user "${username}"?`)) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'process_user.php';
    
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
 * Toggle user status (active/inactive)
 * @param {number} id - User ID
 * @param {boolean} currentStatus - Current active status
 */
function toggleUserStatus(id, currentStatus) {
    const action = currentStatus ? 'nonaktifkan' : 'aktifkan';
    
    if (!confirmAction(`${action.charAt(0).toUpperCase() + action.slice(1)} user ini?`)) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'process_user.php';
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'action';
    actionInput.value = 'toggle_status';
    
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
 * Search users
 * @param {string} query - Search query
 */
function searchUsers(query) {
    const cards = document.querySelectorAll('.user-card');
    const rows = document.querySelectorAll('.user-table tbody tr');
    const lowerQuery = query.toLowerCase();
    
    // Search in grid view
    cards.forEach(card => {
        const name = card.querySelector('.user-name').textContent.toLowerCase();
        const username = card.querySelector('.user-username').textContent.toLowerCase();
        
        if (name.includes(lowerQuery) || username.includes(lowerQuery)) {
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
 * Filter users by role
 * @param {string} role - Role filter ('all', 'admin', 'user')
 */
function filterByRole(role) {
    const cards = document.querySelectorAll('.user-card');
    const rows = document.querySelectorAll('.user-table tbody tr');
    
    cards.forEach(card => {
        const userRole = card.querySelector('.user-role').textContent.toLowerCase();
        
        if (role === 'all' || userRole.includes(role)) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
    
    rows.forEach(row => {
        const roleCell = row.querySelector('.user-role');
        if (!roleCell) return;
        
        const userRole = roleCell.textContent.toLowerCase();
        
        if (role === 'all' || userRole.includes(role)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

/**
 * Update role description text
 * @param {string} selectId - Select element ID
 */
function updateRoleDescription(selectId) {
    const select = document.getElementById(selectId);
    const description = select.closest('.form-group')?.querySelector('.role-description');
    
    if (!description) return;
    
    const descriptions = {
        'admin': 'Administrator memiliki akses penuh ke semua fitur sistem',
        'user': 'User memiliki akses terbatas hanya untuk transaksi penjualan'
    };
    
    description.textContent = descriptions[select.value] || '';
}

/**
 * Validate user form
 * @param {HTMLFormElement} form - Form element
 * @returns {boolean} - Validation result
 */
function validateUserForm(form) {
    const username = form.querySelector('[name="username"]').value.trim();
    const password = form.querySelector('[name="password"]')?.value;
    const role = form.querySelector('[name="role"]').value;
    
    if (username.length < 3) {
        alert('Username minimal 3 karakter');
        return false;
    }
    
    if (password && password.length < 6) {
        alert('Password minimal 6 karakter');
        return false;
    }
    
    if (!role) {
        alert('Pilih role user');
        return false;
    }
    
    return true;
}

// Initialize users page
document.addEventListener('DOMContentLoaded', function() {
    // Search functionality
    const searchInput = document.getElementById('searchUser');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            searchUsers(this.value);
        });
    }
    
    // Role filter
    const roleFilter = document.getElementById('roleFilter');
    if (roleFilter) {
        roleFilter.addEventListener('change', function() {
            filterByRole(this.value);
        });
    }
    
    // Role description update
    const roleSelects = document.querySelectorAll('select[name="role"]');
    roleSelects.forEach(select => {
        select.addEventListener('change', function() {
            updateRoleDescription(this.id);
        });
        
        // Initial description
        updateRoleDescription(select.id);
    });
    
    // Add user form validation
    const addForm = document.querySelector('#addUserModal form');
    if (addForm) {
        addForm.addEventListener('submit', function(e) {
            if (!validateUserForm(this)) {
                e.preventDefault();
                return false;
            }
        });
    }
    
    // Edit user form validation
    const editForm = document.querySelector('#editUserModal form');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            if (!validateUserForm(this)) {
                e.preventDefault();
                return false;
            }
            
            return confirmAction('Update data user?');
        });
    }
});
