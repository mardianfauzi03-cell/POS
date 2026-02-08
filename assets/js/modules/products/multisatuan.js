/**
 * Multisatuan Module - Specific JavaScript Functions
 */

/**
 * Calculate price based on conversion
 * @param {number} basePriceInput - Base price input element
 * @param {number} conversionInput - Conversion ratio input element
 * @param {number} targetPriceInput - Target price input element
 */
function calculateConversionPrice(basePriceInput, conversionInput, targetPriceInput) {
    const basePrice = parseFloat(basePriceInput.value) || 0;
    const conversion = parseFloat(conversionInput.value) || 1;
    
    const calculatedPrice = basePrice * conversion;
    targetPriceInput.value = removeTrailingZeros(calculatedPrice, 2);
    
    // Show calculation result
    showCalculationResult(basePrice, conversion, calculatedPrice);
}

/**
 * Show calculation result
 * @param {number} basePrice - Base price
 * @param {number} conversion - Conversion ratio
 * @param {number} result - Calculated price
 */
function showCalculationResult(basePrice, conversion, result) {
    const resultDiv = document.getElementById('calculationResult');
    if (!resultDiv) return;
    
    resultDiv.innerHTML = `
        <strong>Perhitungan:</strong><br>
        Harga Dasar: Rp ${formatRupiah(basePrice)}<br>
        Konversi: ${removeTrailingZeros(conversion, 3)}<br>
        <strong>Harga Jual: Rp ${formatRupiah(result)}</strong>
    `;
    resultDiv.style.display = 'block';
}

/**
 * Edit multisatuan
 * @param {Object} data - Multisatuan data
 */
function editMultisatuan(data) {
    document.getElementById('edit_id').value = data.id;
    document.getElementById('edit_produk_id').value = data.produk_id;
    document.getElementById('edit_satuan_id').value = data.satuan_id;
    document.getElementById('edit_konversi').value = removeTrailingZeros(data.konversi, 3);
    document.getElementById('edit_harga_jual').value = removeTrailingZeros(data.harga_jual, 2);
    document.getElementById('edit_berat_kg').value = removeTrailingZeros(data.berat_kg, 3);
    
    const modal = new bootstrap.Modal(document.getElementById('editMultisatuanModal'));
    modal.show();
}

/**
 * Delete multisatuan with confirmation
 * @param {number} id - Multisatuan ID
 */
function deleteMultisatuan(id) {
    if (!confirmAction('Hapus satuan ini?')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'process_produk_satuan.php';
    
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
 * Search multisatuan by product name or unit
 * @param {string} query - Search query
 */
function searchMultisatuan(query) {
    const rows = document.querySelectorAll('.multisatuan-table tbody tr');
    const lowerQuery = query.toLowerCase();
    
    rows.forEach(row => {
        const productName = row.cells[0].textContent.toLowerCase();
        const unitName = row.cells[1].textContent.toLowerCase();
        
        if (productName.includes(lowerQuery) || unitName.includes(lowerQuery)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// Initialize multisatuan page
document.addEventListener('DOMContentLoaded', function() {
    // Search functionality
    const searchInput = document.getElementById('searchMultisatuan');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            searchMultisatuan(this.value);
        });
    }
    
    // Auto-calculate price in add form
    const addBasePrice = document.getElementById('add_harga_dasar');
    const addConversion = document.getElementById('add_konversi');
    const addTargetPrice = document.getElementById('add_harga_jual');
    
    if (addBasePrice && addConversion && addTargetPrice) {
        addBasePrice.addEventListener('input', () => {
            calculateConversionPrice(addBasePrice, addConversion, addTargetPrice);
        });
        
        addConversion.addEventListener('input', () => {
            calculateConversionPrice(addBasePrice, addConversion, addTargetPrice);
        });
    }
    
    // Auto-calculate price in edit form
    const editBasePrice = document.getElementById('edit_harga_dasar');
    const editConversion = document.getElementById('edit_konversi');
    const editTargetPrice = document.getElementById('edit_harga_jual');
    
    if (editBasePrice && editConversion && editTargetPrice) {
        editBasePrice.addEventListener('input', () => {
            calculateConversionPrice(editBasePrice, editConversion, editTargetPrice);
        });
        
        editConversion.addEventListener('input', () => {
            calculateConversionPrice(editBasePrice, editConversion, editTargetPrice);
        });
    }
    
    // Validate forms before submit
    const addForm = document.querySelector('#addMultisatuanModal form');
    if (addForm) {
        addForm.addEventListener('submit', function(e) {
            const konversi = parseFloat(document.getElementById('add_konversi').value);
            
            if (konversi <= 0) {
                e.preventDefault();
                alert('Konversi harus lebih dari 0');
                return false;
            }
        });
    }
});
