<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once __DIR__ . '/config/db.php';

// Get settings
$settings_result = $conn->query("SELECT * FROM pengaturan WHERE id = 1");
$settings = $settings_result->fetch_assoc() ?? [];

// Count of each printer type
$counts = [
    'struk' => 0,
    'pembelian' => 0,
    'laporan' => 0,
    'hutang' => 0,
];

// Printer names
$printers = [
    'kecil' => $settings['nama_printer_kecil'] ?? '',
    'besar' => $settings['nama_printer_besar'] ?? '',
];

// Get settings
$printer_types = [
    'struk' => $settings['printer_struk_type'] ?? 'small',
    'pembelian' => $settings['printer_pembelian_type'] ?? 'small',
    'laporan' => $settings['printer_laporan_type'] ?? 'large',
    'hutang' => $settings['printer_hutang_type'] ?? 'large',
];

// Helper function to get printer name from type
function getPrinterName($type, $printers) {
    $size_key = ($type === 'small') ? 'kecil' : 'besar';
    return $printers[$size_key] ?? '';
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Semua Menu Cetak - POS Toko Beras</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h4><i class="fas fa-print"></i> Test Semua Menu Cetak</h4>
            </div>
            <div class="card-body">
                
                <!-- Current Settings Display -->
                <div class="alert alert-info mb-4">
                    <h5>Konfigurasi Printer Saat Ini</h5>
                    <table class="table table-sm mb-0">
                        <tr>
                            <td><strong>Printer Kecil (58mm):</strong></td>
                            <td><code><?php echo htmlspecialchars($printers['kecil']); ?></code></td>
                        </tr>
                        <tr>
                            <td><strong>Printer Besar (80mm):</strong></td>
                            <td><code><?php echo htmlspecialchars($printers['besar']); ?></code></td>
                        </tr>
                    </table>
                </div>

                <!-- Test Print Menus -->
                <div class="row">
                    
                    <!-- 1. PNJUALAN / SALES -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-info">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="fas fa-shopping-cart"></i> Cetak Penjualan (Sales Receipt)
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/sales/sales.php</small></p>
                                <p><strong>Config:</strong> printer_struk_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['struk']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['struk'], $printers)); ?></code>
                                </p>
                                <a href="modules/sales/sales.php?preview=1" class="btn btn-sm btn-primary" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                                <small class="text-muted d-block mt-2">Catatan: Butuh data transaksi untuk test</small>
                            </div>
                        </div>
                    </div>

                    <!-- 2. PEMBELIAN / PURCHASES -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-success">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">
                                    <i class="fas fa-cube"></i> Cetak Pembelian (Purchase Receipt)
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/purchases/purchases.php</small></p>
                                <p><strong>Config:</strong> printer_pembelian_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['pembelian']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['pembelian'], $printers)); ?></code>
                                </p>
                                <a href="modules/purchases/purchases.php" class="btn btn-sm btn-success" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                                <small class="text-muted d-block mt-2">Catatan: Butuh data pembelian untuk test</small>
                            </div>
                        </div>
                    </div>

                    <!-- 3. LAPORAN PENJUALAN / SALES REPORT -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-warning">
                            <div class="card-header bg-warning text-dark">
                                <h5 class="mb-0">
                                    <i class="fas fa-chart-bar"></i> Laporan Penjualan (Sales Report)
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/reports/sales_report.php</small></p>
                                <p><strong>Config:</strong> printer_laporan_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['laporan']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['laporan'], $printers)); ?></code>
                                </p>
                                <a href="modules/reports/sales_report.php" class="btn btn-sm btn-warning" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- 4. LAPORAN TRANSAKSI / TRANSACTION DETAIL -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-warning">
                            <div class="card-header bg-warning text-dark">
                                <h5 class="mb-0">
                                    <i class="fas fa-receipt"></i> Laporan Detail Transaksi
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/reports/transaction_detail_report.php</small></p>
                                <p><strong>Config:</strong> printer_laporan_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['laporan']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['laporan'], $printers)); ?></code>
                                </p>
                                <a href="modules/reports/transaction_detail_report.php" class="btn btn-sm btn-warning" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- 5. SLIP KEUANGAN / FINANCIAL SLIP -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-danger">
                            <div class="card-header bg-danger text-white">
                                <h5 class="mb-0">
                                    <i class="fas fa-file-invoice"></i> Slip Keuangan (Financial Slip)
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/reports/slip_keuangan.php</small></p>
                                <p><strong>Config:</strong> printer_laporan_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['laporan']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['laporan'], $printers)); ?></code>
                                </p>
                                <a href="modules/reports/slip_keuangan.php" class="btn btn-sm btn-danger" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- 6. LAPORAN STOK / STOCK REPORT -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-danger">
                            <div class="card-header bg-danger text-white">
                                <h5 class="mb-0">
                                    <i class="fas fa-boxes"></i> Laporan Stok (Stock Report)
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/reports/stock_report.php</small></p>
                                <p><strong>Config:</strong> printer_laporan_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['laporan']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['laporan'], $printers)); ?></code>
                                </p>
                                <a href="modules/reports/stock_report.php" class="btn btn-sm btn-danger" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- 7. LAPORAN PEMBELIAN / PURCHASES REPORT -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-secondary">
                            <div class="card-header bg-secondary text-white">
                                <h5 class="mb-0">
                                    <i class="fas fa-inbox"></i> Laporan Pembelian (Purchases Report)
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/reports/purchases_report.php</small></p>
                                <p><strong>Config:</strong> printer_laporan_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['laporan']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['laporan'], $printers)); ?></code>
                                </p>
                                <a href="modules/reports/purchases_report.php" class="btn btn-sm btn-secondary" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- 8. LAPORAN KEUNTUNGAN / PROFIT REPORT -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-secondary">
                            <div class="card-header bg-secondary text-white">
                                <h5 class="mb-0">
                                    <i class="fas fa-money-bill-wave"></i> Laporan Keuntungan (Profit Report)
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/reports/profit_report.php</small></p>
                                <p><strong>Config:</strong> printer_laporan_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['laporan']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['laporan'], $printers)); ?></code>
                                </p>
                                <a href="modules/reports/profit_report.php" class="btn btn-sm btn-secondary" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- 9. LAPORAN PIUTANG / RECEIVABLES REPORT -->
                    <div class="col-md-6 mb-4">
                        <div class="card border-dark">
                            <div class="card-header bg-dark text-white">
                                <h5 class="mb-0">
                                    <i class="fas fa-handshake"></i> Laporan Piutang (Receivables Report)
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="text-muted"><small>Module: modules/reports/receivables_report.php</small></p>
                                <p><strong>Config:</strong> printer_hutang_type</p>
                                <p>
                                    Setting: <code><?php echo $printer_types['hutang']; ?></code> → 
                                    Printer: <code><?php echo htmlspecialchars(getPrinterName($printer_types['hutang'], $printers)); ?></code>
                                </p>
                                <a href="modules/reports/receivables_report.php" class="btn btn-sm btn-dark" target="_blank">
                                    <i class="fas fa-print"></i> Test Print
                                </a>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Summary -->
                <div class="alert alert-light mt-4">
                    <h5>📋 Instruksi Testing</h5>
                    <ol class="mb-0">
                        <li>Klik "Test Print" pada setiap menu di atas</li>
                        <li>Di setiap menu, arahkan cursor ke tombol cetak dan tekan tombol tersebut</li>
                        <li>Pastikan notifikasi sukses muncul (alert "...berhasil dicetak")</li>
                        <li>Cek Windows Printer Queue untuk memverifikasi job muncul di printer yang benar:
                            <ul>
                                <li><strong>Canon G3010 series</strong> untuk setting "large"</li>
                                <li><strong>POS58</strong> untuk setting "small"</li>
                            </ul>
                        </li>
                        <li>Jika print tidak muncul di queue Windows, alert akan tetapi job tidak tercetak berarti ada issue dengan PowerShell/printer driver</li>
                    </ol>
                </div>

            </div>
        </div>
    </div>

    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
