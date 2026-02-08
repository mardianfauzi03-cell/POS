<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php'; 

// Fetch store settings INCLUDING printer format
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [
    'nama_toko' => 'POS Toko Beras',
    'alamat_toko' => 'Jl. Veteran III Tapos Citapen',
    'no_tlp_toko' => '',
    'footer_struk' => 'Terima Kasih Atas Kunjungannya',
    'printer_penjualan' => '58',
    'nama_printer_penjualan' => ''
];

// Get paper size from settings for print CSS (use printer_penjualan)
$ukuran_kertas = $settings['printer_penjualan'] ?? '58';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Transaksi - <?php echo htmlspecialchars($settings['nama_toko']); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/sales/sales.css" rel="stylesheet">
    <link href="../../assets/css/print-transaction.css" rel="stylesheet">
    
    <!-- Dynamic Print Styles Based on Settings -->
    <style>
        @media print {
            .receipt-container {
                width: <?php echo $ukuran_kertas; ?>mm;
                margin: 0 auto;
                padding: <?php echo $ukuran_kertas == '58' ? '5mm' : ($ukuran_kertas == '65' ? '6mm' : '7mm'); ?>;
                font-family: 'Courier New', Courier, monospace;
                font-size: <?php echo $ukuran_kertas == '58' ? '11px' : ($ukuran_kertas == '65' ? '12px' : '13px'); ?>;
                line-height: 1.4;
                color: #000;
                background: #fff;
            }

            .receipt-header h5 {
                font-size: <?php echo $ukuran_kertas == '58' ? '14px' : ($ukuran_kertas == '65' ? '16px' : '18px'); ?>;
            }

            .receipt-header p {
                font-size: <?php echo $ukuran_kertas == '58' ? '10px' : ($ukuran_kertas == '65' ? '11px' : '12px'); ?>;
            }

            .receipt-total {
                font-size: <?php echo $ukuran_kertas == '58' ? '12px' : ($ukuran_kertas == '65' ? '13px' : '14px'); ?>;
            }

            @page {
                size: <?php echo $ukuran_kertas; ?>mm auto;
                margin: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4 sticky-top">
            <div class="container-fluid">
                <span class="navbar-brand mb-0 h1">Cetak Transaksi Penjualan</span>
                <div class="top-info">
                    <span><i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['username']); ?></span>
                </div>
            </div>
        </nav>

        <div class="container-fluid px-4">
            <div class="row">
                <div class="col-md-12">
                    <div class="print-selection-card">
                        <div class="print-selection-header">
                            <i class="fas fa-filter me-2"></i> Filter Transaksi
                        </div>
                        <div class="print-selection-body">
                            <form id="printForm" class="row g-3">
                                <div class="col-md-5">
                                    <label for="start_date" class="form-label">Tanggal Mulai</label>
                                    <input type="date" class="form-control" id="start_date" name="start_date" required value="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-5">
                                    <label for="end_date" class="form-label">Tanggal Akhir</label>
                                    <input type="date" class="form-control" id="end_date" name="end_date" required value="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="button" id="loadTransactionsBtn" class="btn btn-primary w-100">
                                        <i class="fas fa-search me-1"></i> Cari
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div id="transactionsContainer" style="display: none;">
                        <div class="card shadow-sm border-0">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Daftar Hasil Penjualan</h5>
                                <button type="button" id="printSelectedBtn" class="btn btn-success">
                                    <i class="fas fa-print me-1"></i> Cetak Terpilih
                                </button>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0" id="transactionsTable">
                                        <thead>
                                            <tr>
                                                <th width="50" class="text-center">
                                                    <input type="checkbox" class="form-check-input" id="selectAll">
                                                </th>
                                                <th>Waktu</th>
                                                <th>No. Struk</th>
                                                <th>Pelanggan</th>
                                                <th>Nama Produk</th>
                                                <th class="text-center">Jumlah</th>
                                                <th class="text-end">Total</th>
                                                <th class="text-center">Kasir</th>
                                                <th class="text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="transactionsBody">
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hidden Print Area -->
    <div id="printArea" style="display: none;"></div>

    <!-- Receipt Preview Modal -->
    <div class="modal fade" id="receiptPreviewModal" tabindex="-1" aria-labelledby="receiptPreviewLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="receiptPreviewLabel">Pratinjau Struk Penjualan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="receiptPreview"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-success" id="modalPrintBtn"><i class="fas fa-print me-1"></i> Cetak</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        let allTransactions = [];
        const storeSettings = <?php echo json_encode($settings); ?>;

        function getQueryParam(name) {
            const params = new URLSearchParams(window.location.search);
            return params.get(name);
        }

        // Auto-load single transaction preview if id is provided
        document.addEventListener('DOMContentLoaded', function() {
            const txId = getQueryParam('id');
            if (txId) {
                fetch(`../../utils/get_transaction_by_id.php?id=${txId}`)
                    .then(r => r.json())
                    .then(item => {
                        if (item && !item.error) {
                            allTransactions = [item];
                            generateReceiptsPreview([item.id]);
                            receiptModal.show();
                        }
                    })
                    .catch(err => console.error('Error loading transaction by id:', err));
            }
        });

        document.getElementById('loadTransactionsBtn').addEventListener('click', function() {
            const startDate = document.getElementById('start_date').value;
            const endDate = document.getElementById('end_date').value;

            if (!startDate || !endDate) {
                alert('Pilih tanggal mulai dan akhir!');
                return;
            }

            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mencari...';

            fetch(`../../utils/get_transactions.php?start_date=${startDate}&end_date=${endDate}`)
                .then(response => response.json())
                .then(data => {
                    allTransactions = data;
                    displayTransactions(data);
                })
                .catch(error => {
                    console.error('Error fetching transactions:', error);
                    alert('Gagal mengambil data transaksi!');
                })
                .finally(() => {
                    this.disabled = false;
                    this.innerHTML = '<i class="fas fa-search me-1"></i> Cari';
                });
        });

        function displayTransactions(transactions) {
            const tbody = document.getElementById('transactionsBody');
            tbody.innerHTML = '';

            if (transactions.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4">Tidak ada transaksi ditemukan pada periode ini.</td></tr>';
                document.getElementById('transactionsContainer').style.display = 'block';
                return;
            }

            transactions.forEach(t => {
                const date = new Date(t.sale_date);
                const formattedDate = date.toLocaleDateString('id-ID') + ' ' + date.toLocaleTimeString('id-ID', {hour: '2-digit', minute:'2-digit'});
                
                const row = `
                    <tr>
                        <td class="text-center"><input type="checkbox" class="form-check-input transaction-checkbox" name="selected_transactions[]" value="${t.id}"></td>
                        <td>${formattedDate}</td>
                        <td class="fw-bold text-primary">${t.receipt_number}</td>
                        <td>${t.customer_name || 'umum'}</td>
                        <td>${t.product_name}</td>
                        <td class="text-center">${t.quantity}</td>
                        <td class="text-end fw-bold text-success">Rp ${parseInt(t.total).toLocaleString('id-ID')}</td>
                        <td class="text-center">${t.kasir_name || '<?php echo $_SESSION['username']; ?>'}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-preview" data-id="${t.id}">
                                <i class="fas fa-receipt me-1"></i> Struk
                            </button>
                        </td>
                    </tr>
                `;
                tbody.innerHTML += row;
            });

            document.getElementById('transactionsContainer').style.display = 'block';

            // Select all functionality
            document.getElementById('selectAll').addEventListener('change', function() {
                document.querySelectorAll('.transaction-checkbox').forEach(cb => cb.checked = this.checked);
            });

            // Preview single receipt via action button
            document.getElementById('transactionsTable').addEventListener('click', function(e) {
                const btn = e.target.closest('.btn-preview');
                if (!btn) return;
                const id = btn.getAttribute('data-id');
                if (!id) return;
                generateReceiptsPreview([id]);
                receiptModal.show();
            });
        }

        const receiptModal = new bootstrap.Modal(document.getElementById('receiptPreviewModal'));

        document.getElementById('printSelectedBtn').addEventListener('click', function() {
            const checkboxes = document.querySelectorAll('.transaction-checkbox:checked');
            if (checkboxes.length === 0) {
                alert('Pilih setidaknya satu transaksi untuk dicetak!');
                return;
            }

            const selectedIds = Array.from(checkboxes).map(cb => cb.value);
            generateReceiptsPreview(selectedIds);
            receiptModal.show();
        });

        document.getElementById('modalPrintBtn').addEventListener('click', function() {
            window.print();
        });

        function buildReceiptHtml(t) {
            const date = new Date(t.sale_date);
            const formattedDate = date.toLocaleDateString('id-ID') + ' ' + date.toLocaleTimeString('id-ID', {hour: '2-digit', minute:'2-digit'});
            const statusPembayaran = (t.payment_status || '').toLowerCase() === 'piutang' ? 'piutang' : 'cash';

            const pembagi = storeSettings.mode_pembulatan && !isNaN(parseInt(storeSettings.mode_pembulatan, 10))
                ? parseInt(storeSettings.mode_pembulatan, 10)
                : 0;
            const totalRaw = parseInt(t.total) || 0;
            const totalRounded = pembagi > 0 ? Math.ceil(totalRaw / pembagi) * pembagi : totalRaw;
            const roundingAmount = totalRounded - totalRaw;
            const roundingHTML = roundingAmount > 0 ? `
                        <div style="display:flex; justify-content:space-between; font-size:11px; margin-top:2px;">
                            <span>Pembulatan</span>
                            <span>Rp ${roundingAmount.toLocaleString('id-ID')}</span>
                        </div>
                        <div style="display:flex; justify-content:space-between; font-weight:bold;">
                            <span>Total Akhir</span>
                            <span>Rp ${totalRounded.toLocaleString('id-ID')}</span>
                        </div>
            ` : '';

            return `
                <div class="receipt-container">
                    <div class="receipt-header">
                        <h5>${storeSettings.nama_toko}</h5>
                        <p>${storeSettings.alamat_toko}</p>
                        ${storeSettings.no_tlp_toko ? `<p>Tel: ${storeSettings.no_tlp_toko}</p>` : ''}
                    </div>
                    <div class="receipt-info">
                        <table style="width:100%">
                            <tr><td>No Struk:</td><td style="text-align:right">${t.receipt_number}</td></tr>
                            <tr><td>Tanggal:</td><td style="text-align:right">${formattedDate}</td></tr>
                            <tr><td>Kasir:</td><td style="text-align:right">${t.kasir_name || '<?php echo $_SESSION['username']; ?>'}</td></tr>
                            <tr><td>Pelanggan:</td><td style="text-align:right">${t.customer_name || 'umum'}</td></tr>
                            <tr><td>Status:</td><td style="text-align:right; font-weight:bold;">${statusPembayaran}</td></tr>
                        </table>
                    </div>
                    <table class="receipt-table">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th style="text-align:center">Qty</th>
                                <th style="text-align:right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>${t.product_name}</td>
                                <td style="text-align:center">${t.quantity}</td>
                                <td style="text-align:right">Rp ${parseInt(t.total).toLocaleString('id-ID')}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="receipt-total">
                        <div style="display:flex; justify-content:space-between">
                            <span>TOTAL</span>
                            <span>Rp ${totalRaw.toLocaleString('id-ID')}</span>
                        </div>
                        ${roundingHTML}
                    </div>
                    <div class="receipt-footer">
                        <p>${storeSettings.footer_struk || 'Terima Kasih'}</p>
                        <p style="font-size: 8px;">Printed: ${new Date().toLocaleString('id-ID')}</p>
                    </div>
                </div>
            `;
        }

        function generateReceiptsPreview(ids) {
            const preview = document.getElementById('receiptPreview');
            const printArea = document.getElementById('printArea');
            preview.innerHTML = '';
            printArea.innerHTML = '';

            ids.forEach(id => {
                const t = allTransactions.find(item => item.id == id);
                if (!t) return;
                const html = buildReceiptHtml(t);
                preview.innerHTML += html;
                printArea.innerHTML += html;
            });
        }
    </script>
</body>
</html>
