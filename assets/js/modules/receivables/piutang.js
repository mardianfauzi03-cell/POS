/**
 * Piutang Module - Specific JavaScript Functions
 */

/**
 * Show payment modal for piutang
 * @param {number} id - Piutang ID
 * @param {string} nomor - Nomor Faktur
 * @param {number} sisa - Sisa Piutang
 */
function bayarPiutang(id, nomor, sisa) {
    document.getElementById('bayar_piutang_id').value = id;
    document.getElementById('bayar_nomor_faktur').value = nomor;
    document.getElementById('bayar_sisa_piutang').value = formatRupiah(sisa);
    
    const jumlahInput = document.getElementById('jumlah_pembayaran');
    jumlahInput.value = sisa;
    jumlahInput.max = sisa;
    
    // Validate payment amount on input
    jumlahInput.addEventListener('input', function() {
        const value = parseFloat(this.value);
        if (value > sisa) {
            this.value = sisa;
        }
        if (value < 0) {
            this.value = 0;
        }
    });
    
    const modal = new bootstrap.Modal(document.getElementById('bayarPiutangModal'));
    modal.show();
}

/**
 * Navigate to piutang detail page
 * @param {number} id - Piutang ID
 */
function lihatDetail(id) {
    window.location.href = 'detail_piutang.php?id=' + id;
}

/**
 * Filter piutang table by status
 * @param {string} status - Status filter (all, unpaid, partial, paid, overdue)
 */
function filterByStatus(status) {
    const rows = document.querySelectorAll('.piutang-table tbody tr');
    
    rows.forEach(row => {
        if (status === 'all') {
            row.style.display = '';
        } else {
            const statusBadge = row.querySelector('.badge');
            const rowStatus = statusBadge.textContent.trim();
            
            const statusMap = {
                'unpaid': 'Belum Dibayar',
                'partial': 'Sebagian',
                'paid': 'Lunas',
                'overdue': 'Lewat Tempo'
            };
            
            if (rowStatus === statusMap[status]) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        }
    });
}

/**
 * Search piutang by pelanggan name or nomor faktur
 * @param {string} query - Search query
 */
function searchPiutang(query) {
    const rows = document.querySelectorAll('.piutang-table tbody tr');
    const lowerQuery = query.toLowerCase();
    
    rows.forEach(row => {
        const nomor = row.cells[0].textContent.toLowerCase();
        const pelanggan = row.cells[1].textContent.toLowerCase();
        
        if (nomor.includes(lowerQuery) || pelanggan.includes(lowerQuery)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// Initialize piutang page
document.addEventListener('DOMContentLoaded', function() {
    // Add search functionality if search input exists
    const searchInput = document.getElementById('searchPiutang');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            searchPiutang(this.value);
        });
    }
    
    // Add filter functionality if filter select exists
    const filterSelect = document.getElementById('filterStatus');
    if (filterSelect) {
        filterSelect.addEventListener('change', function() {
            filterByStatus(this.value);
        });
    }
    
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
});
