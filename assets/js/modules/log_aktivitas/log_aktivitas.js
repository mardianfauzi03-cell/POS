/**
 * Log Aktivitas Module - JavaScript Functions
 * Handles display, filtering, and export of activity logs
 */

/**
 * Show detail modal for a specific activity log
 * @param {number} id - Activity log ID
 */
function showDetail(id) {
    const detailContent = document.getElementById('detailContent');
    const modal = new bootstrap.Modal(document.getElementById('detailModal'));

    // Fetch detail data
    fetch(`get_log_aktivitas.php?id=${id}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const log = data.data;
                let html = `
                    <div class="detail-content">
                        <div class="row mb-3">
                            <div class="col-4">
                                <strong>Waktu:</strong>
                            </div>
                            <div class="col-8">
                                <p class="mb-0">${new Date(log.dibuat_pada).toLocaleString('id-ID')}</p>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-4">
                                <strong>Pengguna:</strong>
                            </div>
                            <div class="col-8">
                                <p class="mb-0">${log.nama_pengguna || 'System'}</p>
                                <small class="text-muted">${log.peran || '-'}</small>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-4">
                                <strong>Aktivitas:</strong>
                            </div>
                            <div class="col-8">
                                <p class="mb-0">${log.deskripsi}</p>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-4">
                                <strong>Tabel:</strong>
                            </div>
                            <div class="col-8">
                                <p class="mb-0"><span class="badge bg-light text-dark">${log.tabel}</span></p>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-4">
                                <strong>ID Record:</strong>
                            </div>
                            <div class="col-8">
                                <p class="mb-0"><code>${log.tabel_id || '-'}</code></p>
                            </div>
                        </div>
                    </div>
                `;
                detailContent.innerHTML = html;
                modal.show();
            } else {
                detailContent.innerHTML = '<p class="text-danger">Gagal memuat detail aktivitas</p>';
            }
        })
        .catch(error => {
            console.error('Error:', error);
            detailContent.innerHTML = '<p class="text-danger">Terjadi kesalahan saat memuat data</p>';
        });
}

/**
 * Export table data to Excel
 */
function exportToExcel() {
    const table = document.getElementById('logTable');
    if (!table) {
        alert('Tabel tidak ditemukan');
        return;
    }

    const ws = XLSX.utils.table_to_sheet(table);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, "Log Aktivitas");

    // Set column widths
    const colWidths = [
        { wch: 5 },   // No
        { wch: 20 },  // Waktu
        { wch: 20 },  // Pengguna
        { wch: 30 },  // Aktivitas
        { wch: 15 },  // Tabel
        { wch: 10 }   // Aksi
    ];
    ws['!cols'] = colWidths;

    const filename = `log_aktivitas_${new Date().toISOString().split('T')[0]}.xlsx`;
    XLSX.writeFile(wb, filename);
}

/**
 * Export table data to PDF
 */
function exportToPDF() {
    const element = document.getElementById('logTable');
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
    title.textContent = 'Laporan Log Aktivitas Sistem';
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
                smalls.forEach(s => {
                    s.style.color = '#000';
                    s.style.fontWeight = '700';
                });
                
                const muted = cell.querySelectorAll('.text-muted');
                muted.forEach(m => {
                    m.style.color = '#000';
                    m.style.fontWeight = '700';
                });
                
                const strongs = cell.querySelectorAll('strong');
                strongs.forEach(st => {
                    st.style.color = '#000';
                    st.style.fontWeight = '700';
                });
                
                const icons = cell.querySelectorAll('i');
                icons.forEach(ic => {
                    ic.style.color = '#000';
                    ic.style.fontWeight = '700';
                });
                
                // Fix badge bg-light visibility
                const lightBadges = cell.querySelectorAll('.badge.bg-light, .badge.text-dark');
                lightBadges.forEach(badge => {
                    badge.style.backgroundColor = '#ffffff';
                    badge.style.border = '2px solid #000';
                    badge.style.color = '#000';
                    badge.style.fontWeight = '700';
                });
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
        .badge.bg-light {
            background-color: #ffffff !important;
            border: 2px solid #000 !important;
            color: #000 !important;
            font-weight: 700 !important;
        }
        .badge.text-dark {
            color: #000 !important;
            font-weight: 700 !important;
        }
        i {
            color: #000 !important;
        }
        .no-print {
            display: none !important;
        }
    `;
    document.head.appendChild(style);

    const opt = {
        margin: [10, 10, 10, 10],
        filename: `log_aktivitas_${new Date().toISOString().split('T')[0]}.pdf`,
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
 * Print the data table
 */
function printData() {
    const printWindow = window.open('', '', 'height=900,width=1200');
    const table = document.getElementById('logTable');

    printWindow.document.write(`
        <html>
        <head>
            <title>Laporan Log Aktivitas Sistem</title>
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
                    font-size: 11px;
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
                    font-size: 10px;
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
                .badge-warning { background-color: #f39c12; }
                .badge-info { background-color: #3498db; }
                .badge-secondary { background-color: #95a5a6; }
                .badge-light { background-color: #ecf0f1; color: #000; font-weight: 700; }
                .badge {
                    color: white !important;
                    padding: 4px 8px;
                    border-radius: 3px;
                    font-size: 9px;
                    font-weight: 600;
                    display: inline-block;
                }
                .badge-light {
                    color: #000 !important;
                }
                small {
                    display: block;
                    color: #000 !important;
                    font-size: 9px;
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
                <h2>📋 Laporan Log Aktivitas Sistem</h2>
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
 * Search in table (real-time filter)
 * @param {string} searchText - Text to search
 */
function searchTable(searchText) {
    const table = document.getElementById('logTable');
    const rows = table.querySelectorAll('tbody tr');
    const searchLower = searchText.toLowerCase();

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchLower) ? '' : 'none';
    });
}

/**
 * Clear all filters and reload page
 */
function clearFilters() {
    window.location.href = 'log_aktivitas.php';
}

// Initialize when page loads
document.addEventListener('DOMContentLoaded', function () {
    // Add event listeners to filter inputs
    const filterInputs = document.querySelectorAll('input[name^="filter_"]');
    filterInputs.forEach(input => {
        input.addEventListener('change', function () {
            // Auto-search as user types (optional)
            // Or just submit on input change
        });
    });

    // Support for offline mode - store last viewed data in localStorage
    if (navigator.onLine) {
        // Store current page data
        const tableData = document.getElementById('logTable').outerHTML;
        localStorage.setItem('lastLogAktivitasData', tableData);
        localStorage.setItem('lastLogAktivitasTime', new Date().toISOString());
    } else {
        // Show offline notice if available
        console.log('Offline mode detected');
    }
});

// Export functions to global scope for offline compatibility
window.showDetail = showDetail;
window.exportToExcel = exportToExcel;
window.exportToPDF = exportToPDF;
window.printData = printData;
window.searchTable = searchTable;
window.clearFilters = clearFilters;
