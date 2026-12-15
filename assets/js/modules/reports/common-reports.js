/**
 * Reports Module - Common JavaScript Functions
 */

/**
 * Filter report by date range
 * @param {string} startDate - Start date
 * @param {string} endDate - End date
 */
function filterByDateRange(startDate, endDate) {
    const form = document.createElement('form');
    form.method = 'GET';
    
    const startInput = document.createElement('input');
    startInput.type = 'hidden';
    startInput.name = 'start_date';
    startInput.value = startDate;
    
    const endInput = document.createElement('input');
    endInput.type = 'hidden';
    endInput.name = 'end_date';
    endInput.value = endDate;
    
    form.appendChild(startInput);
    form.appendChild(endInput);
    document.body.appendChild(form);
    form.submit();
}

/**
 * Print report
 */
function printReport() {
    const content = document.querySelector('.print-container') || document.body;
    const htmlContent = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Cetak Laporan</title></head><body>' + content.innerHTML + '</body></html>';

    if (typeof window.printHtmlWithKiosk === 'function') {
        window.printHtmlWithKiosk(htmlContent, 'Cetak Laporan').then(function(success) {
            if (!success) {
                alert('Gagal memproses cetak laporan. Silakan coba lagi.');
            }
        });
        return;
    }

    // Create a temporary window for printing with auto-close
    const printWindow = window.open('', 'print-window');
    if (!printWindow) {
        alert('Popup print window terblokir. Silakan izinkan popup di browser.');
        return;
    }

    printWindow.document.write(htmlContent);
    printWindow.document.close();

    // Auto-close after print dialog completes
    printWindow.onafterprint = function() {
        printWindow.close();
    };

    // Trigger print dialog
    setTimeout(function() {
        printWindow.focus();
        printWindow.print();
    }, 250);
}

/**
 * Export table to CSV
 * @param {string} tableSelector - CSS selector for table
 * @param {string} filename - Output filename
 */
function exportToCSV(tableSelector, filename = 'report.csv') {
    const table = document.querySelector(tableSelector);
    if (!table) {
        alert('Tabel tidak ditemukan');
        return;
    }
    
    let csv = [];
    const rows = table.querySelectorAll('tr');
    
    rows.forEach(row => {
        const cols = row.querySelectorAll('td, th');
        const rowData = Array.from(cols).map(col => {
            let text = col.textContent.trim();
            // Remove commas and currency symbols for proper CSV
            text = text.replace(/Rp\s?/g, '').replace(/\./g, '');
            return '"' + text.replace(/"/g, '""') + '"';
        });
        csv.push(rowData.join(','));
    });
    
    const csvContent = csv.join('\n');
    const blob = new Blob(['\uFEFF' + csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    link.setAttribute('href', url);
    link.setAttribute('download', filename);
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

/**
 * Export table to Excel
 * @param {string} tableSelector - CSS selector for table
 * @param {string} filename - Output filename
 */
function exportToExcel(tableSelector, filename = 'report.xlsx') {
    const table = document.querySelector(tableSelector);
    if (!table) {
        alert('Tabel tidak ditemukan');
        return;
    }
    
    // Clone table to avoid modifying the original
    const tableClone = table.cloneNode(true);
    
    // Convert to Excel format using a simple method
    const html = tableClone.outerHTML;
    const blob = new Blob([html], {
        type: 'application/vnd.ms-excel'
    });
    
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = filename;
    link.click();
}

/**
 * Search in report table
 * @param {string} query - Search query
 * @param {string} tableSelector - CSS selector for table
 */
function searchReport(query, tableSelector) {
    const table = document.querySelector(tableSelector);
    if (!table) return;
    
    const rows = table.querySelectorAll('tbody tr');
    const lowerQuery = query.toLowerCase();
    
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
 * Calculate totals from visible rows
 * @param {string} tableSelector - CSS selector for table
 * @param {Array} columnIndexes - Array of column indexes to sum
 */
function calculateVisibleTotals(tableSelector, columnIndexes) {
    const table = document.querySelector(tableSelector);
    if (!table) return;
    
    const visibleRows = Array.from(table.querySelectorAll('tbody tr'))
        .filter(row => row.style.display !== 'none');
    
    const totals = columnIndexes.map(index => {
        return visibleRows.reduce((sum, row) => {
            const cell = row.cells[index];
            if (!cell) return sum;
            
            const value = cell.textContent.replace(/[Rp\s.,]/g, '');
            return sum + (parseFloat(value) || 0);
        }, 0);
    });
    
    return totals;
}

// Initialize reports page
document.addEventListener('DOMContentLoaded', function() {
    if (window._posCommonReportsInit) return;
    window._posCommonReportsInit = true;

    // Print button
    const printBtn = document.getElementById('printReport');
    if (printBtn) {
        printBtn.addEventListener('click', printReport);
    }
    
    // Export CSV button
    const csvBtn = document.getElementById('exportCSV');
    if (csvBtn) {
        csvBtn.addEventListener('click', function() {
            const reportName = document.querySelector('.report-title')?.textContent || 'report';
            exportToCSV('.report-table', reportName + '.csv');
        });
    }
    
    // Export Excel button
    const excelBtn = document.getElementById('exportExcel');
    if (excelBtn) {
        excelBtn.addEventListener('click', function() {
            const reportName = document.querySelector('.report-title')?.textContent || 'report';
            exportToExcel('.report-table', reportName + '.xlsx');
        });
    }
    
    // Search functionality
    const searchInput = document.getElementById('searchReport');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            searchReport(this.value, '.report-table');
        });
    }
    
    // Date filter form
    const filterForm = document.getElementById('dateFilterForm');
    if (filterForm) {
        filterForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const startDate = this.querySelector('[name="start_date"]').value;
            const endDate = this.querySelector('[name="end_date"]').value;
            
            if (!startDate || !endDate) {
                alert('Pilih tanggal mulai dan akhir');
                return;
            }
            
            if (new Date(startDate) > new Date(endDate)) {
                alert('Tanggal mulai tidak boleh lebih dari tanggal akhir');
                return;
            }
            
            this.submit();
        });
    }
});
