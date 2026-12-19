<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php'; 
require_once dirname(__DIR__, 2) . '/config/printers/sales.php';
require_once dirname(__DIR__, 2) . '/config/printers/transaction_layout.php';
require_once dirname(__DIR__, 2) . '/app/root-php/migrate_add_printer_layout.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';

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
$settings['logo_html'] = !empty($settings['logo_toko']) ? renderStoreLogoReceiptHtml($settings['logo_toko']) : '';

// Setting printer halaman CETAK TRANSAKSI PENJUALAN.
// Ubah key ini melalui tabel pengaturan -> printer_penjualan / nama_printer_penjualan.
$sales_printer = getSalesPrinterSettings($settings);
$printer_layout = getTransactionPrinterLayout($settings);
$ukuran_kertas = (string)$printer_layout['kertas_width'];
$dynamic_printer_css = generatePrinterLayoutCSS($printer_layout);
$dynamic_font_css = generatePrinterFontCSS($printer_layout);
$sales_print_css_url = getAppBasePath() . '/assets/css/print/sales-print.css';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Cetak Transaksi - <?php echo htmlspecialchars($settings['nama_toko']); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/sales/sales.css" rel="stylesheet">
    <link href="../../assets/css/print/print-transaction.css" rel="stylesheet">

    <!-- PRINTER LAYOUT & FONT SETTINGS - Dynamic CSS dari Pengaturan Transaksi -->
    <style>
        <?php echo $dynamic_printer_css; ?>
        <?php echo $dynamic_font_css; ?>
    </style>
    <style>
        /* ============================================================================
         * INLINE PRINT STYLES untuk Cetak Transaksi Penjualan
         * 
         * DOKUMENTASI SETTING STRUK:
         * ============================================================================
         * 
         * FILE YANG TERKAIT:
         * 1. modules/sales/print_transaction.php - File ini (Cetak transaksi penjualan)
         * 2. assets/css/print-transaction.css - CSS eksternal (preview + print media)
         * 3. assets/css/print/print-transaction.css - Chrome-specific styling
         * 4. assets/css/print/receipt-window.css - Reprint dari laporan detail
         * 
         * SPESIFIKASI PRINTER:
         * - Paper Size: 53mm (thermal printer - jangan diubah kecuali ada printer berbeda)
         * - Font Family: 'Courier New' (monospace - untuk alignment termal printer)
         * - Line Height: 1.15 (compact spacing untuk fit dalam 53mm)
         * 
         * UKURAN FONT:
         * Screen (Modal Preview): 9px-10px untuk header, 8px untuk detail
         * Print (@media print): 7px base, 6px detail (lebih kecil agar fit)
         * 
         * PADDING & MARGIN:
         * - Container: 1.5mm top/bottom, 0mm left/right
         * - Sections: 2px margin (header, info, table)
         * - Cells: 0.5px padding (minimal/compact)
         * 
         * UNTUK CUSTOM/REVISI:
         * 1. Ubah Paper Size: Cari "size: 53mm" ganti ke 58mm/65mm/80mm
         * 2. Ubah Font Size: Edit nilai px di setiap section font-size
         * 3. Kurangi/Tambah Padding: Edit margin/padding di section masing-masing
         * 
         * ============================================================================ */

        /* Screen Preview Styles - Ukuran normal untuk dibaca di layar modal */
        .receipt-container {
            max-width: 250px;        /* Width modal preview (proportional 53mm) */
            margin: 10px auto;
            border: 1px solid #ddd;
            background: white;
            font-family: 'Courier New', monospace;   /* Font: Courier untuk alignment */
            padding: 6px 0px 6px 2px;               /* Padding: top/bottom 6px, left/right 0px */
        }

        /* Print Styles - override dengan ukuran dari pengaturan printer */
        @media print {
            @page {
                size: <?php echo htmlspecialchars($ukuran_kertas); ?>mm auto;
                margin: 0;
                padding: 0;
            }

            html, body {
                width: 100%;
                margin: 0;
                padding: 0;
                background: white;
            }

            body * {
                visibility: hidden;
            }

            #printArea {
                display: block !important;
                width: <?php echo htmlspecialchars($ukuran_kertas); ?>mm;
                margin: 0;
                padding: 0;
            }

            #printArea, #printArea * {
                visibility: visible;
            }

            .receipt-header {
                text-align: center;
                border-bottom: 1px dashed #000;
                margin-bottom: 2px;
                padding-bottom: 2px;
            }

            .receipt-header h5 {
                margin: 0;
                padding: 0;
                font-size: 9px;
                font-weight: bold;
                line-height: 1.15;
            }

            .receipt-header p {
                margin: 0.5px 0;
                padding: 0;
                font-size: 6px;
                line-height: 1;
            }

            .receipt-info {
                margin-bottom: 2px;
                font-size: 6px;
                line-height: 1.15;
            }

            .receipt-info table {
                width: 100%;
                border-collapse: collapse;
                margin: 0;
                padding: 0;
            }

            .receipt-info table td {
                margin: 0;
                padding: 0;
                line-height: 1.1;
                font-size: 6px;
            }

            .receipt-table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 2px;
                font-size: 6px;
                padding: 0;
            }

            .receipt-table td {
                padding: 0.5px 0;
                font-size: 6px;
                margin: 0;
                line-height: 1.05;
                word-break: break-all;
                overflow-wrap: break-word;
            }

            .receipt-total {
                border-top: 1px dashed #000;
                padding-top: 2px;
                margin-bottom: 2px;
                font-weight: bold;
                font-size: 7px;
                line-height: 1.1;
            }

            .receipt-total > div {
                display: flex;
                justify-content: space-between;
                margin-bottom: 1px;
                line-height: 1.05;
            }

            .receipt-footer {
                text-align: center;
                margin-top: 2px;
                border-top: 1px dashed #000;
                padding-top: 1px;
                font-size: 6px;
                line-height: 1;
            }

            .receipt-footer p {
                margin: 0.5px 0;
                padding: 0;
                line-height: 1;
            }

            .receipt-cutter-feed {
                display: block;
                height: 45mm;
                min-height: 45mm;
                line-height: 11mm;
                font-size: 8px;
                color: #ffffff;
                background: #ffffff;
                clear: both;
                overflow: hidden;
                user-select: none;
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
        <nav class="navbar navbar-light bg-white shadow-sm mb-3 mb-md-4 px-2 px-md-4 sticky-top">
            <div class="container-fluid">
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <span class="navbar-brand mb-0 h1">Cetak Transaksi Penjualan</span>
                </div>
                <div class="top-info">
                    <span><i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['username']); ?></span>
                </div>
            </div>
        </nav>

        <div class="container-fluid px-2 px-md-4">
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
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <h5 class="mb-0">Daftar Hasil Penjualan</h5>
                                <button type="button" id="printSelectedBtn" class="btn btn-success">
                                    <i class="fas fa-print me-1"></i> Cetak Terpilih
                                </button>
                            </div>
                            <div class="card-body p-2 p-md-0">
                                <!-- Mobile Card List View -->
                                <div class="mobile-only-view">
                                    <div class="mobile-crud-list" id="mobilePrintTransactionsList"></div>
                                </div>
                                <div class="desktop-table-hide-mobile">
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
    <script src="../../assets/js/common.js"></script>
    <script>
        let allTransactions = [];
        const storeSettings = <?php echo json_encode($settings); ?>;

        function getQueryParam(name) {
            const params = new URLSearchParams(window.location.search);
            return params.get(name);
        }

        // Auto-load single transaction preview if id is provided, otherwise auto-load today's transactions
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
            } else {
                const loadBtn = document.getElementById('loadTransactionsBtn');
                if (loadBtn) loadBtn.click();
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
            const mobileList = document.getElementById('mobilePrintTransactionsList');
            tbody.innerHTML = '';
            if (mobileList) mobileList.innerHTML = '';

            if (!Array.isArray(transactions) || transactions.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4">Tidak ada transaksi ditemukan pada periode ini.</td></tr>';
                if (mobileList) {
                    mobileList.innerHTML = '<div class="mobile-crud-empty" style="display:block;"><i class="fas fa-receipt"></i>Tidak ada transaksi pada tanggal yang dipilih.</div>';
                }
                document.getElementById('transactionsContainer').style.display = 'block';
                return;
            }

            transactions.forEach(t => {
                const date = new Date(t.sale_date);
                const formattedDate = date.toLocaleDateString('id-ID') + ' ' + date.toLocaleTimeString('id-ID', {hour: '2-digit', minute:'2-digit'});
                const customerName = t.customer_name || 'Umum';
                const totalRp = parseInt(t.total || 0, 10).toLocaleString('id-ID');
                
                const row = `
                    <tr>
                        <td class="text-center"><input type="checkbox" class="form-check-input transaction-checkbox" name="selected_transactions[]" value="${t.id}"></td>
                        <td>${formattedDate}</td>
                        <td class="fw-bold text-primary">${t.receipt_number}</td>
                        <td>${customerName}${t.nama_level_pelanggan ? ' <span class="badge bg-light text-secondary border" style="font-size:10.5px;">' + t.nama_level_pelanggan + '</span>' : ''}</td>
                        <td>${t.product_name}</td>
                        <td class="text-center">${t.quantity}</td>
                        <td class="text-end fw-bold text-success">Rp ${totalRp}</td>
                        <td class="text-center">${t.kasir_name || '<?php echo htmlspecialchars($_SESSION['username'], ENT_QUOTES); ?>'}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-preview" data-id="${t.id}">
                                <i class="fas fa-receipt me-1"></i> Struk
                            </button>
                        </td>
                    </tr>
                `;
                tbody.innerHTML += row;

                if (mobileList) {
                    const card = `
                        <div class="mobile-crud-item">
                            <div class="pt-1 pe-1">
                                <input type="checkbox" class="form-check-input transaction-checkbox" value="${t.id}" style="width:20px;height:20px;">
                            </div>
                            <div class="crud-info" onclick="generateReceiptsPreview([${t.id}]); receiptModal.show();">
                                <div class="crud-title">${t.receipt_number}</div>
                                <div class="crud-sub">${customerName} &bull; ${formattedDate}</div>
                                <div class="crud-badges">
                                    <span class="crud-pill-tag status-primary">${t.product_name} (${t.quantity})</span>
                                </div>
                            </div>
                            <div class="crud-meta-right">
                                <div class="crud-metric-top text-success">Rp ${totalRp}</div>
                                <button type="button" class="btn btn-sm btn-outline-primary mt-1 btn-preview" data-id="${t.id}" style="min-height:36px;">
                                    <i class="fas fa-print"></i>
                                </button>
                            </div>
                        </div>
                    `;
                    mobileList.insertAdjacentHTML('beforeend', card);
                }
            });

            document.getElementById('transactionsContainer').style.display = 'block';

            const selectAllEl = document.getElementById('selectAll');
            if (selectAllEl) {
                selectAllEl.onchange = function() {
                    document.querySelectorAll('.transaction-checkbox').forEach(cb => cb.checked = this.checked);
                };
            }

            if (mobileList) {
                mobileList.onclick = function(e) {
                    const btn = e.target.closest('.btn-preview');
                    if (!btn) return;
                    const id = btn.getAttribute('data-id');
                    if (!id) return;
                    generateReceiptsPreview([id]);
                    receiptModal.show();
                };
            }

            document.getElementById('transactionsTable').onclick = function(e) {
                const btn = e.target.closest('.btn-preview');
                if (!btn) return;
                const id = btn.getAttribute('data-id');
                if (!id) return;
                generateReceiptsPreview([id]);
                receiptModal.show();
            };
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

        let currentPreviewStrukList = [];

        document.getElementById('modalPrintBtn').addEventListener('click', async function() {
            const btn = this;
            if (typeof window.PrintServiceClient !== 'undefined' && typeof window.PrintServiceClient.printDocument === 'function' && currentPreviewStrukList.length > 0) {
                const status = await window.PrintServiceClient.getLiveStatus();
                const useHardware = status && status.print_mode !== 'browser' && (
                    status.android_print_strategy === 'android_bluetooth' ||
                    status.android_print_strategy === 'android_bridge' ||
                    status.lan_printer_ip ||
                    (status.printer_name && status.printer_installed !== false)
                );
                if (useHardware) {
                    const origHtml = btn.innerHTML;
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mencetak...';
                    let okCount = 0;
                    const errList = [];
                    try {
                        for (const nomor of currentPreviewStrukList) {
                            const r = await window.PrintServiceClient.printDocument({
                                docType: 'reprint',
                                docRef: nomor,
                                preflight: true
                            });
                            if (r && r.success) {
                                okCount++;
                            } else {
                                errList.push(nomor + ': ' + ((r && r.error) || 'gagal'));
                            }
                        }
                    } finally {
                        btn.disabled = false;
                        btn.innerHTML = origHtml;
                    }
                    if (errList.length === 0) {
                        alert(okCount + ' struk berhasil dicetak.');
                    } else {
                        alert('Berhasil: ' + okCount + '. Gagal:\n' + errList.join('\n'));
                    }
                    return;
                }
            }

            const dynamicPrinterCss = <?php echo json_encode($dynamic_printer_css); ?>;
            const dynamicFontCss = <?php echo json_encode($dynamic_font_css); ?>;
            const salesPrintCssUrl = <?php echo json_encode($sales_print_css_url); ?>;
            const paperWidth = <?php echo json_encode($printer_layout['kertas_width'] . 'mm'); ?>;
            const printAreaHtml = document.getElementById('printArea').innerHTML;

            function triggerPrintAfterImages(win) {
                let printed = false;
                function doPrint() {
                    if (printed) return;
                    printed = true;
                    try {
                        win.focus();
                        win.print();
                    } catch (e) {}
                    setTimeout(function() {
                        try { win.close(); } catch (e) {}
                    }, 1200);
                }
                const doc = win.document;
                const imgs = Array.from(doc.querySelectorAll('img'));
                const pending = imgs.filter(function(img) { return !img.complete; });
                if (pending.length === 0) {
                    setTimeout(doPrint, 120);
                    return;
                }
                let remaining = pending.length;
                const fallbackTimer = setTimeout(doPrint, 2500);
                const onDone = function() {
                    remaining -= 1;
                    if (remaining <= 0) {
                        clearTimeout(fallbackTimer);
                        setTimeout(doPrint, 120);
                    }
                };
                pending.forEach(function(img) {
                    img.addEventListener('load', onDone, { once: true });
                    img.addEventListener('error', onDone, { once: true });
                });
            }

            setTimeout(function() {
                const printWindow = window.open('', 'PrintReceipt', 'width=450,height=650');
                if (printWindow) {
                    printWindow.document.open();
                    printWindow.document.write('<!DOCTYPE html><html><head><meta charset="UTF-8">');
                    printWindow.document.write('<title>Cetak Struk</title>');
                    printWindow.document.write('<link href="' + salesPrintCssUrl + '" rel="stylesheet">');
                    printWindow.document.write('<style>:root { --paper-width: ' + paperWidth + '; } ' + dynamicPrinterCss + ' ' + dynamicFontCss + '</style>');
                    printWindow.document.write('</head><body class="sales-print-preview">');
                    printWindow.document.write('<button class="close-btn" onclick="window.close()">✕ Tutup</button>');
                    printWindow.document.write('<button class="print-btn" onclick="window.print();">🖨 Cetak</button>');
                    printWindow.document.write('<div class="receipt-container">' + printAreaHtml + '</div>');
                    printWindow.document.write('</body></html>');
                    printWindow.document.close();
                    printWindow.focus();
                    triggerPrintAfterImages(printWindow);
                } else {
                    window.print();
                }
            }, 100);
        });

        function buildReceiptHtml(t) {
            const date = new Date(t.sale_date);
            const formattedDate = date.toLocaleDateString('id-ID') + ' ' + date.toLocaleTimeString('id-ID', {hour: '2-digit', minute:'2-digit'});
            const statusPembayaran = (t.payment_status || '').toLowerCase() === 'piutang' ? 'piutang' : 'cash';

            const pembagi = storeSettings.mode_pembulatan && !isNaN(parseInt(storeSettings.mode_pembulatan, 10))
                ? parseInt(storeSettings.mode_pembulatan, 10)
                : 0;
            const totalRaw = parseInt(t.total) || 0;
            const biayaOngkir = parseInt(t.biaya_ongkir) || 0;
            const diskonTransaksi = parseInt(t.diskon_transaksi) || 0;
            const subtotalGross = diskonTransaksi > 0 ? (totalRaw + diskonTransaksi) : totalRaw;
            const totalRounded = pembagi > 0 ? Math.ceil(totalRaw / pembagi) * pembagi : totalRaw;
            const roundingAmount = totalRounded - totalRaw;
            
            const diskonHTML = diskonTransaksi > 0 ? `
                        <div style="display:flex; justify-content:space-between; margin-top:2px;">
                            <span>Sub Total</span>
                            <span>${subtotalGross.toLocaleString('id-ID')}</span>
                        </div>
                        <div style="display:flex; justify-content:space-between; margin-top:2px;">
                            <span>Diskon Transaksi</span>
                            <span>- ${diskonTransaksi.toLocaleString('id-ID')}</span>
                        </div>
            ` : '';

            const ongkirHTML = biayaOngkir > 0 ? `
                        <div style="display:flex; justify-content:space-between; margin-top:2px;">
                            <span>Ongkos Kirim</span>
                            <span>+ ${biayaOngkir.toLocaleString('id-ID')}</span>
                        </div>
            ` : '';
            
            const roundingHTML = roundingAmount > 0 ? `
                        <div style="display:flex; justify-content:space-between; margin-top:2px;">
                            <span>Pembulatan</span>
                            <span>${roundingAmount.toLocaleString('id-ID')}</span>
                        </div>
                        <div style="display:flex; justify-content:space-between; font-weight:bold;">
                            <span>Total Akhir</span>
                            <span>${totalRounded.toLocaleString('id-ID')}</span>
                        </div>
            ` : '';

            const isCancelled = String(t.status || '').toLowerCase() === 'cancelled';
            const cancelledHTML = isCancelled ? `
                <div class="receipt-cancelled-banner" style="border: 2px solid #dc2626; background: #fef2f2; color: #991b1b; padding: 6px 8px; margin: 6px 0; border-radius: 4px; text-align: left; font-size: 11px; line-height: 1.35;">
                    <div style="text-align: center; font-weight: 800; font-size: 12px; color: #dc2626; margin-bottom: 3px;">STATUS: TRANSAKSI DIBATALKAN</div>
                    <div><strong>No. Transaksi:</strong> ${t.receipt_number || '-'}</div>
                    <div><strong>Dibatalkan oleh:</strong> ${t.cancelled_by_name || '-'}</div>
                    <div><strong>Waktu Batal:</strong> ${t.cancelled_at ? new Date(t.cancelled_at).toLocaleString('id-ID') : '-'}</div>
                    ${t.cancel_reason ? `<div><strong>Alasan:</strong> ${String(t.cancel_reason).replace(/</g, '&lt;')}</div>` : ''}
                </div>
            ` : '';

            return `
                <div class="receipt-container">
                    <div class="receipt-header">
                        ${storeSettings.logo_html ? storeSettings.logo_html : ''}
                        <h5>${storeSettings.nama_toko}</h5>
                        <p>${storeSettings.alamat_toko}</p>
                        ${storeSettings.no_tlp_toko ? `<p>Tel: ${storeSettings.no_tlp_toko}</p>` : ''}
                    </div>
                    ${cancelledHTML}
                    <div class="receipt-info">
                        <table style="width:100%; font-size:inherit;">
                            <tr><td>No Struk</td><td style="text-align:right">${t.receipt_number}</td></tr>
                            <tr><td>Tanggal</td><td style="text-align:right">${formattedDate}</td></tr>
                            <tr><td>Kasir</td><td style="text-align:right">${t.kasir_name || '<?php echo $_SESSION['username']; ?>'}</td></tr>
                            <tr><td>Pelanggan</td><td style="text-align:right">${t.customer_name || 'umum'}${t.nama_level_pelanggan ? ' (' + t.nama_level_pelanggan + ')' : ''}</td></tr>
                            <tr><td>Status</td><td style="text-align:right; font-weight:bold;">${statusPembayaran}</td></tr>
                        </table>
                    </div>
                    <table class="receipt-table">
                        <tbody>
                            <tr>
                                <td colspan="3" style="font-weight:bold; border-bottom:1px dashed #000; padding-bottom:2px;">${t.product_name}</td>
                            </tr>
                            <tr>
                                <td style="width:60%;">Qty: ${t.quantity}</td>
                                <td style="width:40%; text-align:right; font-weight:bold;">${parseInt(t.total).toLocaleString('id-ID')}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="receipt-total">
                        ${diskonHTML}
                        <div style="display:flex; justify-content:space-between; margin-bottom:2px; font-weight:bold;">
                            <span>TOTAL</span>
                            <span>${totalRaw.toLocaleString('id-ID')}</span>
                        </div>
                        ${ongkirHTML}
                        ${roundingHTML}
                    </div>
                    <div class="receipt-footer">
                        <p>${storeSettings.footer_struk || 'Terima Kasih'}</p>
                        <p style="font-size: 7px;">Printed: ${new Date().toLocaleString('id-ID')}</p>
                    </div>
                    <div class="receipt-cutter-feed" style="height: 45mm; min-height: 45mm; line-height: 11mm; font-size: 8px; color: #ffffff; background: #ffffff; text-align: center; clear: both; overflow: hidden; user-select: none;">.<br>.<br>.<br>.</div>
                </div>
            `;
        }

        async function generateReceiptsPreview(ids) {
            const preview = document.getElementById('receiptPreview');
            const printArea = document.getElementById('printArea');
            preview.innerHTML = '<div class="text-center py-3 text-muted small">Memuat preview struk...</div>';
            printArea.innerHTML = '';

            const seenStruk = new Set();
            const blocks = [];
            currentPreviewStrukList = [];

            for (const id of ids) {
                const t = allTransactions.find(item => item.id == id);
                if (!t) continue;
                const nomorStruk = (t.receipt_number || '').trim();
                if (nomorStruk && seenStruk.has(nomorStruk)) continue;
                if (nomorStruk) {
                    seenStruk.add(nomorStruk);
                    currentPreviewStrukList.push(nomorStruk);
                }

                let html = '';
                if (nomorStruk) {
                    try {
                        const res = await fetch(`sales.php?get_receipt=1&nomor_struk=${encodeURIComponent(nomorStruk)}`);
                        if (res.ok) {
                            const text = await res.text();
                            if (text && text.indexOf('receipt-paper-box') !== -1) {
                                html = text;
                            }
                        }
                    } catch (err) {
                        console.warn('Fallback ke buildReceiptHtml:', err);
                    }
                }
                if (!html) {
                    html = buildReceiptHtml(t);
                }
                blocks.push(html);
            }

            const combined = blocks.join('');
            preview.innerHTML = combined;
            printArea.innerHTML = combined;
        }
    </script>
    <script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="../../assets/js/print-service-client.js?v=20261214"></script>
</body>
</html>
