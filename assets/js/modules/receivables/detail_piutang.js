/**
 * Detail Piutang Module - Specific JavaScript Functions
 */

/**
 * Show payment modal (inherited from piutang.js)
 */
function bayarPiutang(id, nomor, sisa) {
    document.getElementById('bayar_piutang_id').value = id;
    document.getElementById('bayar_nomor_faktur').value = nomor;
    document.getElementById('bayar_sisa_piutang').value = formatRupiah(sisa);
    
    const jumlahInput = document.getElementById('jumlah_pembayaran');
    jumlahInput.value = sisa;
    jumlahInput.max = sisa;
    
    // Validate payment amount on input
    jumlahInput.oninput = function() {
        const value = parseFloat(this.value);
        if (value > sisa) {
            this.value = sisa;
        }
        if (value < 0) {
            this.value = 0;
        }
    };
    
    const modal = new bootstrap.Modal(document.getElementById('bayarPiutangModal'));
    modal.show();
}

/**
 * Print payment history
 */
function printPaymentHistory(triggerBtn) {
    if (typeof window.PrintServiceClient !== 'undefined' && typeof window.PrintServiceClient.printDocument === 'function' && window.PIUTANG_PRINT_ID) {
        window.PrintServiceClient.printDocument({
            docType: 'piutang',
            docRef: String(window.PIUTANG_PRINT_ID),
            triggerButton: triggerBtn || null,
            allowBrowserFallback: true,
            browserPrintFn: function() { window.print(); },
            onSuccess: function(res) {
                if (res && res.mode !== 'browser_print') {
                    alert(res.message || 'Kartu piutang berhasil dikirim ke printer.');
                }
            },
            onError: function(errMsg) {
                alert(errMsg || 'Gagal mencetak kartu piutang.');
            }
        });
        return;
    }
    window.print();
}

/**
 * Export payment history to CSV
 */
function exportToCSV() {
    const table = document.querySelector('.payment-history-table');
    if (!table) return;
    
    let csv = [];
    const rows = table.querySelectorAll('tr');
    
    rows.forEach(row => {
        const cols = row.querySelectorAll('td, th');
        const rowData = Array.from(cols).map(col => {
            return '"' + col.textContent.trim().replace(/"/g, '""') + '"';
        });
        csv.push(rowData.join(','));
    });
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    link.setAttribute('href', url);
    link.setAttribute('download', 'riwayat_pembayaran.csv');
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Initialize detail piutang page
document.addEventListener('DOMContentLoaded', function() {
    // Validate payment form before submit
    const paymentForm = document.querySelector('#bayarPiutangModal form');
    if (paymentForm) {
        paymentForm.addEventListener('submit', function(e) {
            const jumlah = parseFloat(document.getElementById('jumlah_pembayaran').value);
            const sisa = parseFloat(document.getElementById('jumlah_pembayaran').max);
            
            if (jumlah <= 0) {
                e.preventDefault();
                alert('Jumlah pembayaran harus lebih dari 0');
                return false;
            }
            
            if (jumlah > sisa) {
                e.preventDefault();
                alert('Jumlah pembayaran melebihi sisa piutang');
                return false;
            }
            
            return confirmAction('Apakah Anda yakin ingin memproses pembayaran ini?');
        });
    }
    
    // Add print button functionality
    const printBtn = document.getElementById('printHistory');
    if (printBtn) {
        printBtn.addEventListener('click', printPaymentHistory);
    }
    
    // Add export button functionality
    const exportBtn = document.getElementById('exportHistory');
    if (exportBtn) {
        exportBtn.addEventListener('click', exportToCSV);
    }
});
