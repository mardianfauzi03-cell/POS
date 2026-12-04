/**
 * Penyesuaian Stok Module - JavaScript Functions
 * Handles stock adjustments with add/edit/delete operations
 */

const BASE_URL = (function () {
    if (window.POS_BASE_PATH !== undefined) {
        return (window.POS_BASE_PATH ? String(window.POS_BASE_PATH).replace(/\/+$/, '') : '') + '/';
    }
    const m = window.location.pathname.match(/^(.*?)\/(?:modules|app)\//);
    return (m ? m[1] : '') + '/';
})();
let adjustmentModal = null;
let selectedProductId = null;

/**
 * Initialize when page loads
 */
document.addEventListener('DOMContentLoaded', function () {
    adjustmentModal = new bootstrap.Modal(document.getElementById('formModal'));

    // Product search autocomplete
    const productSearch = document.getElementById('productSearch');
    if (productSearch) {
        productSearch.addEventListener('input', debounce(searchProducts, 300));
        productSearch.addEventListener('focus', () => searchProducts());
    }

    const suggestionsDiv = document.getElementById('productSuggestions');
    if (suggestionsDiv) {
        suggestionsDiv.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-id]');
            if (!button) {
                return;
            }
            event.preventDefault();
            const productId = parseInt(button.getAttribute('data-id'), 10);
            const productName = button.getAttribute('data-name') || '';
            selectProduct(productId, productName, event);
        });
    }

    const modalEl = document.getElementById('formModal');
    if (modalEl) {
        modalEl.addEventListener('shown.bs.modal', () => {
            const productSearchInput = document.getElementById('productSearch');
            if (productSearchInput) {
                productSearchInput.focus();
                searchProducts();
            }
        });
    }

    // Support for offline mode
    if (navigator.onLine) {
        localStorage.setItem('lastAdjustmentData', document.getElementById('adjustmentTable').outerHTML);
        localStorage.setItem('lastAdjustmentTime', new Date().toISOString());
    }
});

/**
 * Debounce function for search
 */
function debounce(func, delay) {
    let timeoutId;
    return function (...args) {
        clearTimeout(timeoutId);
        timeoutId = setTimeout(() => func.apply(this, args), delay);
    };
}

/**
 * Search products with autocomplete
 * @param {Event} event - Search input event
 */
function searchProducts(event = null) {
    const searchInput = document.getElementById('productSearch');
    if (!searchInput) {
        return;
    }
    const query = searchInput.value.trim();
    const suggestionsDiv = document.getElementById('productSuggestions');
    if (!suggestionsDiv) {
        return;
    }

    fetch(BASE_URL + 'modules/penyesuaian_stok/search_products.php?q=' + encodeURIComponent(query))
        .then(response => response.json())
        .then(data => {
            if (data.success && data.products.length > 0) {
                let html = '';
                data.products.forEach(product => {
                    html += `
                        <button type="button" class="list-group-item list-group-item-action" 
                                data-id="${product.id}" data-name="${product.nama}">
                            <div class="d-flex w-100 justify-content-between">
                                <strong>${product.nama}</strong>
                                <small class="text-muted">${product.kode}</small>
                            </div>
                            <small class="text-muted">Stok: ${product.stok} | Satuan: ${product.satuan_default}</small>
                        </button>
                    `;
                });
                suggestionsDiv.innerHTML = html;
                suggestionsDiv.style.display = 'block';
            } else {
                suggestionsDiv.innerHTML = '<div class="list-group-item text-muted">Produk tidak ditemukan</div>';
                suggestionsDiv.style.display = 'block';
            }
        })
        .catch(error => {
            console.error('Search error:', error);
            suggestionsDiv.style.display = 'none';
        });
}

/**
 * Select product from autocomplete
 * @param {number} productId - Product ID
 * @param {string} productName - Product name
 * @param {Event} event - Click event
 */
function selectProduct(productId, productName, event) {
    event.preventDefault();
    document.getElementById('productSearch').value = productName;
    document.getElementById('produkId').value = productId;
    selectedProductId = productId;
    document.getElementById('productSuggestions').style.display = 'none';
}

/**
 * Update type badge color
 */
function updateTipeBadge() {
    const tipePenyesuaian = document.getElementById('tipePenyesuaian').value;
    // Visual feedback can be added here
}

/**
 * Submit adjustment form
 * @param {Event} event - Form submit event
 */
function submitAdjustment(event) {
    event.preventDefault();

    const form = document.getElementById('adjustmentForm');
    const produkId = document.getElementById('produkId').value;
    const tipe = document.getElementById('tipePenyesuaian').value;
    const jumlah = document.getElementById('jumlah').value;
    const keterangan = document.querySelector('textarea[name="keterangan"]').value;
    const adjustmentId = document.getElementById('adjustmentId').value;

    // Validation
    if (!produkId) {
        alert('Pilih produk terlebih dahulu');
        return;
    }
    if (!tipe) {
        alert('Pilih tipe penyesuaian');
        return;
    }
    if (!jumlah || jumlah <= 0) {
        alert('Jumlah harus lebih dari 0');
        return;
    }

    // Prepare form data
    const formData = new FormData();
    formData.append('produk_id', produkId);
    formData.append('tipe_penyesuaian', tipe);
    formData.append('jumlah', jumlah);
    formData.append('keterangan', keterangan);
    if (adjustmentId) {
        formData.append('id', adjustmentId);
    }

    // Submit to backend
    fetch(BASE_URL + 'modules/penyesuaian_stok/process_penyesuaian_stok.php', {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert(adjustmentId ? 'Penyesuaian berhasil diubah' : 'Penyesuaian berhasil ditambahkan');
                adjustmentModal.hide();
                location.reload();
            } else {
                alert('Error: ' + (data.message || 'Gagal menyimpan penyesuaian'));
            }
        })
        .catch(error => {
            console.error('Submit error:', error);
            alert('Terjadi kesalahan: ' + error.message);
        });
}

/**
 * Edit an adjustment
 * @param {number} id - Adjustment ID
 */
function editAdjustment(id) {
    fetch(BASE_URL + 'modules/penyesuaian_stok/get_adjustment.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const adj = data.data;
                document.getElementById('adjustmentId').value = adj.id;
                document.getElementById('productSearch').value = adj.produk_nama;
                document.getElementById('produkId').value = adj.produk_id;
                document.getElementById('tipePenyesuaian').value = adj.tipe_penyesuaian;
                document.getElementById('jumlah').value = adj.jumlah;
                document.querySelector('textarea[name="keterangan"]').value = adj.keterangan || '';
                
                document.querySelector('.modal-title').textContent = 'Edit Penyesuaian Stok';
                adjustmentModal.show();
            } else {
                alert('Gagal memuat data penyesuaian');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan');
        });
}

/**
 * Delete an adjustment
 * @param {number} id - Adjustment ID
 */
function deleteAdjustment(id) {
    const ask = (message, options) => {
        if (typeof showConfirmDialog === 'function') {
            return showConfirmDialog(message, options);
        }
        return Promise.resolve(confirm(message));
    };

    ask('Apakah Anda yakin ingin menghapus penyesuaian stok ini?', {
        title: 'Konfirmasi Hapus',
        confirmText: 'Ya, Hapus',
        tone: 'danger'
    }).then((confirmed) => {
        if (!confirmed) return;
        fetch(BASE_URL + 'modules/penyesuaian_stok/process_penyesuaian_stok.php', {
            method: 'POST',
            body: new URLSearchParams({
                'action': 'delete',
                'id': id
            })
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Penyesuaian berhasil dihapus');
                    location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Gagal menghapus penyesuaian'));
                }
            })
            .catch(error => {
                console.error('Delete error:', error);
                alert('Terjadi kesalahan: ' + error.message);
            });
    });
}

/**
 * Export table to Excel
 */
function exportToExcel() {
    const table = document.getElementById('adjustmentTable');
    if (!table) {
        alert('Tabel tidak ditemukan');
        return;
    }

    const ws = XLSX.utils.table_to_sheet(table);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, "Penyesuaian Stok");

    const colWidths = [
        { wch: 5 },   // No
        { wch: 18 },  // Tanggal
        { wch: 20 },  // Produk
        { wch: 12 },  // Tipe
        { wch: 10 },  // Jumlah
        { wch: 12 },  // Stok Terkini
        { wch: 15 },  // Pengguna
        { wch: 20 },  // Keterangan
        { wch: 10 }   // Aksi
    ];
    ws['!cols'] = colWidths;

    const filename = `penyesuaian_stok_${new Date().toISOString().split('T')[0]}.xlsx`;
    XLSX.writeFile(wb, filename);
}

/**
 * Export table to PDF
 */
function exportToPDF() {
    const element = document.getElementById('adjustmentTable');
    if (!element) {
        alert('Tabel tidak ditemukan');
        return;
    }

    // Buat container dengan styling
    const container = document.createElement('div');
    container.style.padding = '15px';
    container.style.backgroundColor = '#fff';
    
    // Add title
    const title = document.createElement('h2');
    title.textContent = 'Laporan Penyesuaian Stok';
    title.style.fontSize = '20px';
    title.style.color = '#000';
    title.style.marginBottom = '5px';
    title.style.fontWeight = 'bold';
    
    const date = document.createElement('p');
    date.textContent = 'Tanggal: ' + new Date().toLocaleString('id-ID');
    date.style.marginBottom = '20px';
    date.style.fontSize = '13px';
    date.style.color = '#000';
    
    container.appendChild(title);
    container.appendChild(date);
    
    // Clone table dan pastikan header terlihat
    const clonedTable = element.cloneNode(true);
    
    // Set inline style pada thead untuk memastikan terlihat
    const thead = clonedTable.querySelector('thead');
    if (thead) {
        thead.style.backgroundColor = '#ffffff';
        thead.style.color = '#000';
        thead.style.display = 'table-header-group';
        const ths = thead.querySelectorAll('th');
        ths.forEach(th => {
            th.style.backgroundColor = '#ffffff';
            th.style.color = '#000';
            th.style.padding = '10px 8px';
            th.style.border = '2px solid #000';
            th.style.fontSize = '11px';
            th.style.fontWeight = '900';
            th.style.textAlign = 'center';
        });
    }
    
    // Set inline style pada tbody
    const tbody = clonedTable.querySelector('tbody');
    if (tbody) {
        const rows = tbody.querySelectorAll('tr');
        rows.forEach((row, index) => {
            const cells = row.querySelectorAll('td');
            cells.forEach(cell => {
                cell.style.padding = '8px 6px';
                cell.style.border = '1px solid #bdc3c7';
                cell.style.fontSize = '10px';
                cell.style.fontWeight = '700';
                cell.style.color = '#000';
                
                // Pastikan semua child elements juga hitam dan tebal
                const allText = cell.querySelectorAll('*');
                allText.forEach(el => {
                    if (!el.classList.contains('badge')) {
                        el.style.color = '#000';
                        el.style.fontWeight = '700';
                    }
                });
                
                // Set warna untuk elemen spesifik
                const smalls = cell.querySelectorAll('small');
                smalls.forEach(s => s.style.color = '#000');
                
                const muted = cell.querySelectorAll('.text-muted');
                muted.forEach(m => m.style.color = '#000');
                
                const strongs = cell.querySelectorAll('strong');
                strongs.forEach(st => st.style.color = '#000');
            });
            if (index % 2 === 0) {
                row.style.backgroundColor = '#f8f9fa';
            } else {
                row.style.backgroundColor = '#ffffff';
            }
        });
    }
    
    // Remove buttons dari cloned table
    const buttons = clonedTable.querySelectorAll('button');
    buttons.forEach(btn => btn.style.display = 'none');
    
    container.appendChild(clonedTable);

    // Table styling untuk PDF
    const style = document.createElement('style');
    style.innerHTML = `
        * {
            font-family: Arial, sans-serif !important;
        }
        body { 
            color: #000 !important; 
            background: #fff !important;
            font-family: Arial, sans-serif !important;
        }
        table { 
            width: 100% !important; 
            border-collapse: collapse !important; 
            color: #000 !important;
            font-family: Arial, sans-serif !important;
        }
        thead {
            background-color: #ffffff !important;
            color: #000 !important;
            display: table-header-group !important;
        }
        thead th {
            background-color: #ffffff !important;
            color: #000 !important;
            padding: 10px 8px !important;
            border: 2px solid #000 !important;
            font-weight: 900 !important;
            text-align: center !important;
            font-size: 11px !important;
            font-family: Arial, sans-serif !important;
        }
        tbody {
            display: table-row-group !important;
        }
        tbody td {
            padding: 8px 6px !important;
            border: 1px solid #bdc3c7 !important;
            font-size: 10px !important;
            font-weight: 700 !important;
            color: #000 !important;
            font-family: Arial, sans-serif !important;
        }
        tbody tr:nth-child(even) {
            background-color: #f8f9fa !important;
        }
        tbody tr:nth-child(odd) {
            background-color: #ffffff !important;
        }
        .badge { 
            display: inline-block !important;
            padding: 5px 10px !important;
            font-size: 10px !important;
            color: white !important;
            font-family: Arial, sans-serif !important;
        }
        .text-muted { 
            color: #000 !important; 
            display: block !important;
            font-family: Arial, sans-serif !important;
        }
        strong { 
            color: #000 !important; 
            font-weight: 700 !important;
            font-family: Arial, sans-serif !important;
        }
        button { 
            display: none !important; 
        }
        small { 
            display: block !important; 
            color: #000 !important; 
            font-size: 10px !important; 
            margin-top: 3px !important;
            font-family: Arial, sans-serif !important;
        }
        h2 {
            color: #000 !important;
            font-size: 20px !important;
            font-family: Arial, sans-serif !important;
        }
        p {
            color: #000 !important;
            font-size: 13px !important;
            font-family: Arial, sans-serif !important;
        }
        td * {
            color: #000 !important;
            font-family: Arial, sans-serif !important;
        }
        td .badge {
            color: white !important;
        }
        .no-print {
            display: none !important;
        }
    `;
    document.head.appendChild(style);

    const opt = {
        margin: [10, 10, 10, 10],
        filename: `penyesuaian_stok_${new Date().toISOString().split('T')[0]}.pdf`,
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true, logging: false },
        jsPDF: { 
            orientation: 'portrait', 
            unit: 'mm', 
            format: 'a4',
            compress: true
        }
    };

    html2pdf().set(opt).from(container).save().then(() => {
        document.head.removeChild(style);
    });
}

/**
 * Print table
 */
function printData() {
    const printWindow = window.open('', '', 'height=900,width=1200');
    const table = document.getElementById('adjustmentTable');

    printWindow.document.write(`
        <html>
        <head>
            <title>Laporan Penyesuaian Stok</title>
            <style>
                * {
                    margin: 0;
                    padding: 0;
                    color: #000 !important;
                    opacity: 1 !important;
                    -webkit-text-fill-color: #000 !important;
                    text-shadow: none !important;
                }
                html, body, table, thead, tbody, tfoot, tr, th, td, span, p, div, small, strong, i, b, em, u, a {
                    color: #000 !important;
                    opacity: 1 !important;
                    -webkit-text-fill-color: #000 !important;
                    text-shadow: none !important;
                }
                body { 
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                    padding: 20px;
                    background-color: #fff;
                    color: #000;
                }
                .header {
                    text-align: center;
                    margin-bottom: 20px;
                    border-bottom: 2px solid #34495e;
                    padding-bottom: 15px;
                }
                .header h2 {
                    color: #000;
                    font-weight: 700;
                    margin-bottom: 5px;
                }
                .header p {
                    color: #000;
                    font-size: 12px;
                }
                table { 
                    width: 100%; 
                    border-collapse: collapse;
                    margin-top: 15px;
                    font-size: 12px;
                }
                thead { 
                    background-color: #34495e;
                    color: white;
                }
                th { 
                    padding: 10px;
                    border: 1px solid #bdc3c7;
                    text-align: left;
                    font-weight: 600;
                    text-transform: uppercase;
                    font-size: 11px;
                }
                td {
                    padding: 8px 10px;
                    border: 1px solid #bdc3c7;
                    vertical-align: middle;
                    color: #000 !important;
                    font-weight: 600;
                    opacity: 1 !important;
                }
                td * {
                    color: #000 !important;
                    opacity: 1 !important;
                }
                tbody tr:nth-child(even) {
                    background-color: #f8f9fa;
                }
                tbody tr:hover {
                    background-color: #ecf0f1;
                }
                .badge-success { background-color: #27ae60; }
                .badge-danger { background-color: #e74c3c; }
                .badge-info { background-color: #3498db; }
                .badge {
                    color: white !important;
                    padding: 4px 8px;
                    border-radius: 3px;
                    font-size: 10px;
                    font-weight: 600;
                    display: inline-block;
                }
                .badge-light {
                    color: #000 !important;
                }
                small {
                    display: block;
                    color: #000 !important;
                    font-size: 10px;
                    margin-top: 2px;
                    font-weight: 600;
                    opacity: 1 !important;
                }
                small * {
                    color: #000 !important;
                    opacity: 1 !important;
                }
                strong {
                    color: #000 !important;
                    font-weight: 700;
                    opacity: 1 !important;
                }
                .text-muted, .text-secondary, .text-gray {
                    color: #000 !important;
                    opacity: 1 !important;
                }
                .text-muted {
                    color: #000 !important;
                    font-weight: 600;
                }
                span, p, div {
                    color: #000;
                }
                i {
                    color: #000;
                }
                .no-print {
                    display: none;
                }
                @media print {
                    body {
                        padding: 0;
                    }
                    .header {
                        page-break-after: avoid;
                    }
                    table {
                        page-break-inside: avoid;
                    }
                    thead {
                        display: table-header-group;
                    }
                }
            </style>
        </head>
        <body>
            <div class="header">
                <h2>📊 Laporan Penyesuaian Stok</h2>
                <p>Tanggal Cetak: ${new Date().toLocaleString('id-ID')}</p>
            </div>
            ${table.outerHTML}
        </body>
        </html>
    `);
    printWindow.document.close();

    setTimeout(() => {
        printWindow.print();
        printWindow.close();
    }, 500);
}

/**
 * Open new adjustment form
 */
function openNewForm() {
    document.getElementById('adjustmentForm').reset();
    document.getElementById('adjustmentId').value = '';
    document.getElementById('productSearch').value = '';
    document.getElementById('produkId').value = '';
    document.querySelector('.modal-title').textContent = 'Tambah Penyesuaian Stok';
    adjustmentModal.show();
}

// Export functions to global scope
window.searchProducts = searchProducts;
window.selectProduct = selectProduct;
window.updateTipeBadge = updateTipeBadge;
window.submitAdjustment = submitAdjustment;
window.editAdjustment = editAdjustment;
window.deleteAdjustment = deleteAdjustment;
window.exportToExcel = exportToExcel;
window.exportToPDF = exportToPDF;
window.printData = printData;
window.openNewForm = openNewForm;
