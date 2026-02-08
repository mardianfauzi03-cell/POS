/**
 * Products Module - Specific JavaScript Functions
 */

/**
 * Toggle between grid and table view
 * @param {string} view - View type ('grid' or 'table')
 */
function toggleView(view) {
    const gridView = document.getElementById('gridView');
    const tableView = document.getElementById('tableView');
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
 * Search products by name or code
 * @param {string} query - Search query
 */
function searchProducts(query) {
    const productCards = document.querySelectorAll('.product-card');
    const productRows = document.querySelectorAll('.product-table tbody tr');
    const lowerQuery = query.toLowerCase();
    
    // Search in grid view
    productCards.forEach(card => {
        const name = card.querySelector('.product-name').textContent.toLowerCase();
        const code = card.querySelector('.product-code').textContent.toLowerCase();
        
        if (name.includes(lowerQuery) || code.includes(lowerQuery)) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
    
    // Search in table view
    productRows.forEach(row => {
        const code = row.cells[0].textContent.toLowerCase();
        const name = row.cells[1].textContent.toLowerCase();
        
        if (name.includes(lowerQuery) || code.includes(lowerQuery)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

/**
 * Filter products by stock status
 * @param {string} status - Status filter ('all', 'in-stock', 'low-stock', 'out-of-stock')
 */
function filterByStock(status) {
    const productCards = document.querySelectorAll('.product-card');
    
    productCards.forEach(card => {
        const stockElement = card.querySelector('.product-stock');
        const stockText = stockElement.textContent;
        const stock = parseInt(stockText.match(/\d+/)?.[0] || 0);
        
        if (status === 'all') {
            card.style.display = '';
        } else if (status === 'in-stock' && stock > 10) {
            card.style.display = '';
        } else if (status === 'low-stock' && stock > 0 && stock <= 10) {
            card.style.display = '';
        } else if (status === 'out-of-stock' && stock === 0) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
}

/**
 * Delete product with confirmation
 * @param {number} id - Product ID
 * @param {string} name - Product name
 */
function deleteProduct(id, name) {
    if (!confirmAction(`Hapus produk "${name}"?`)) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'delete_product.php';
    
    const idInput = document.createElement('input');
    idInput.type = 'hidden';
    idInput.name = 'id';
    idInput.value = id;
    
    form.appendChild(idInput);
    document.body.appendChild(form);
    form.submit();
}

/**
 * Enable inline editing for product
 * @param {number} id - Product ID
 */
function enableInlineEdit(id) {
    const row = document.querySelector(`tr[data-id="${id}"]`);
    if (!row) return;
    
    row.classList.add('editing');
    const inputs = row.querySelectorAll('input');
    inputs.forEach(input => input.removeAttribute('readonly'));
    
    // Show save/cancel buttons
    const actionsCell = row.querySelector('.inline-actions');
    if (actionsCell) {
        actionsCell.innerHTML = `
            <button class="btn btn-sm btn-success" onclick="saveInlineEdit(${id})">
                <i class="fas fa-save"></i>
            </button>
            <button class="btn btn-sm btn-secondary" onclick="cancelInlineEdit(${id})">
                <i class="fas fa-times"></i>
            </button>
        `;
    }
}

/**
 * Save inline edit
 * @param {number} id - Product ID
 */
function saveInlineEdit(id) {
    const row = document.querySelector(`tr[data-id="${id}"]`);
    if (!row) return;
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'update_product.php';
    
    // Collect all input values
    const inputs = row.querySelectorAll('input');
    inputs.forEach(input => {
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = input.name;
        hiddenInput.value = input.value;
        form.appendChild(hiddenInput);
    });
    
    document.body.appendChild(form);
    form.submit();
}

/**
 * Cancel inline edit
 * @param {number} id - Product ID
 */
function cancelInlineEdit(id) {
    location.reload();
}

// Initialize products page
document.addEventListener('DOMContentLoaded', function() {
    // Search functionality
    const searchInput = document.getElementById('searchProduct');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            searchProducts(this.value);
        });
    }
    
    // Stock filter
    const stockFilter = document.getElementById('stockFilter');
    if (stockFilter) {
        stockFilter.addEventListener('change', function() {
            filterByStock(this.value);
        });
    }
    
    // View toggle buttons
    const gridViewBtn = document.getElementById('gridViewBtn');
    const tableViewBtn = document.getElementById('tableViewBtn');
    
    if (gridViewBtn) {
        gridViewBtn.addEventListener('click', () => toggleView('grid'));
    }
    
    if (tableViewBtn) {
        tableViewBtn.addEventListener('click', () => toggleView('table'));
    }
});
