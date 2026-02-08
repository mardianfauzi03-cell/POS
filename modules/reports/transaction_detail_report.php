<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
if ($_SESSION['role'] !== 'admin') { 
    header("Location: ../../index.php"); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Detail Transaksi - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/transaction-detail-report.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4" style="margin-left: -30px; margin-right: -30px; margin-top: -30px;">
            <h2 class="h4 mb-0">Laporan Detail Transaksi</h2>
            <div class="user-info d-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
                <a href="../../logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <div class="container-fluid">
            <!-- Filter Card -->
            <div class="filter-card">
                <form method="GET" action="">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Tanggal Mulai</label>
                            <input type="date" class="form-control" name="start_date" value="<?php echo isset($_GET['start_date']) ? htmlspecialchars($_GET['start_date']) : ''; ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tanggal Akhir</label>
                            <input type="date" class="form-control" name="end_date" value="<?php echo isset($_GET['end_date']) ? htmlspecialchars($_GET['end_date']) : ''; ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Nomor Struk</label>
                            <input type="text" class="form-control" name="nomor_struk" placeholder="Cari nomor struk..." value="<?php echo isset($_GET['nomor_struk']) ? htmlspecialchars($_GET['nomor_struk']) : ''; ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">&nbsp;</label>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search"></i> Filter
                            </button>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">&nbsp;</label>
                            <a href="" class="btn btn-secondary w-100">
                                <i class="fas fa-redo"></i> Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <?php
            // Build query - always show today's data by default
            $start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : date('Y-m-d');
            $end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : date('Y-m-d');
            $nomor_struk = isset($_GET['nomor_struk']) ? $_GET['nomor_struk'] : '';
            $show_report = true;

            // Get total summary
            $total_query = "SELECT 
                            COUNT(DISTINCT nomor_struk) as total_transaksi,
                            SUM(jumlah) as total_qty,
                            SUM(subtotal) as total_penjualan,
                            SUM(harga_beli * jumlah) as total_modal,
                            SUM(keuntungan) as total_keuntungan
                            FROM transaksi_detail
                            WHERE DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'";
            
            if (!empty($nomor_struk)) {
                $nomor_struk = $conn->real_escape_string($nomor_struk);
                $total_query .= " AND nomor_struk LIKE '%$nomor_struk%'";
            }
            
            $total_result = $conn->query($total_query);
            $total_row = $total_result->fetch_assoc();
            ?>

            <!-- Total Summary -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="total-card">
                        <h5>Total Penjualan</h5>
                        <div class="total-amount">Rp <?php echo number_format($total_row['total_penjualan'] ?? 0, 0, ',', '.'); ?></div>
                        <small><?php echo ($total_row['total_transaksi'] ?? 0) . ' transaksi • ' . ($total_row['total_qty'] ?? 0) . ' item'; ?></small>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="total-card">
                        <h5>Total Keuntungan</h5>
                        <div class="total-amount">Rp <?php echo number_format($total_row['total_keuntungan'] ?? 0, 0, ',', '.'); ?></div>
                        <small>Modal: Rp <?php echo number_format($total_row['total_modal'] ?? 0, 0, ',', '.'); ?></small>
                    </div>
                </div>
            </div>

            <!-- Detail Table -->
            <div class="table-card">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th style="width: 120px;">Nomor Struk</th>
                                <th style="width: 150px;">Tanggal</th>
                                <th style="width: 180px;">Nama Produk</th>
                                <th style="width: 80px;" class="text-center">Qty</th>
                                <th style="width: 120px;" class="text-right">Harga Jual</th>
                                <th style="width: 120px;" class="text-right">Harga Modal</th>
                                <th style="width: 120px;" class="text-right">Total</th>
                                <th style="width: 120px;" class="text-right">Keuntungan</th>
                                <th style="width: 150px;">Kasir</th>
                                <th style="width: 100px;" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $detail_query = "SELECT 
                                            td.nomor_struk,
                                            td.tanggal_transaksi,
                                            td.nama_produk,
                                            td.satuan_digunakan,
                                            td.harga_jual,
                                            td.harga_beli,
                                            td.jumlah,
                                            td.subtotal,
                                            td.keuntungan,
                                            td.nama_kasir AS kasir_name
                                            FROM transaksi_detail td
                                            WHERE DATE(td.tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'";
                            
                            if (!empty($nomor_struk)) {
                                $nomor_struk_esc = $conn->real_escape_string($nomor_struk);
                                $detail_query .= " AND td.nomor_struk LIKE '%$nomor_struk_esc%'";
                            }
                            
                            $detail_query .= " ORDER BY td.tanggal_transaksi DESC, td.nomor_struk DESC";
                            
                            $detail_result = $conn->query($detail_query);
                            
                            if ($detail_result && $detail_result->num_rows > 0) {
                                while ($row = $detail_result->fetch_assoc()) {
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="badge badge-info"><?php echo htmlspecialchars($row['nomor_struk']); ?></span>
                                        </td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($row['tanggal_transaksi'])); ?></td>
                                        <td>
                                            <?php 
                                            $nama_produk_display = htmlspecialchars($row['nama_produk']);
                                            if (!empty($row['satuan_digunakan'])) {
                                                $nama_produk_display .= ' (' . htmlspecialchars($row['satuan_digunakan']) . ')';
                                            }
                                            echo $nama_produk_display;
                                            ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-secondary"><?php echo $row['jumlah']; ?></span>
                                        </td>
                                        <td class="text-end">Rp <?php echo number_format($row['harga_jual'], 0, ',', '.'); ?></td>
                                        <td class="text-end">Rp <?php echo number_format($row['harga_beli'], 0, ',', '.'); ?></td>
                                        <td class="text-end">
                                            <strong>Rp <?php echo number_format($row['subtotal'], 0, ',', '.'); ?></strong>
                                        </td>
                                        <td class="text-end">
                                            <span class="<?php echo $row['keuntungan'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                <strong>Rp <?php echo number_format($row['keuntungan'], 0, ',', '.'); ?></strong>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['kasir_name'] ?? '-'); ?></td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-success btn-reprint px-2 py-1" data-nomor-struk="<?php echo htmlspecialchars($row['nomor_struk']); ?>" title="Cetak ulang struk">
                                                <i class="fas fa-print"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                echo '<tr><td colspan="10" class="text-center py-4">Tidak ada data transaksi</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Print Button -->
            <div class="mt-3">
                <button class="btn btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Cetak Laporan
                </button>
            </div>
        </div>
    </div>

    <!-- Receipt Preview Modal -->
    <div class="modal fade" id="receiptPreviewModal" tabindex="-1" aria-labelledby="receiptPreviewLabel">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 350px;">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="receiptPreviewLabel" style="font-size: 14px;">
                        <i class="fas fa-receipt me-2"></i>Pratinjau Struk (65mm)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="receiptContent" class="p-3" style="max-width: 100%; margin: auto; font-family: Arial, sans-serif; font-size: 11px; line-height: 1.4; background: white; width: 65mm;">
                        <!-- Receipt content akan diisi via JavaScript -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary btn-sm" id="modalPrintBtn" onclick="printReceipt()">
                        <i class="fas fa-print me-2"></i>Cetak
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <!-- QZ Tray Dependencies -->
    <?php if (file_exists(__DIR__ . '/../../assets/vendor/qz-tray/qz-tray.js')): ?>
        <script src="../../assets/vendor/qz-tray/rsvp.min.js"></script>
        <script src="../../assets/vendor/qz-tray/sha256.min.js"></script>
        <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
    <?php endif; ?>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/qz-print-helper.js"></script>
    <script src="../../assets/js/modules/reports/transaction-detail-report.js"></script>
    <?php
    $settings_query = "SELECT * FROM pengaturan WHERE id = 1";
    $settings_result = $conn->query($settings_query);
    $settings = $settings_result->fetch_assoc() ?? [];
    ?>
    <script>
        window.PRINTER_CONFIG = {printerName: <?php echo json_encode($settings['nama_printer_laporan'] ?? ''); ?>};
    </script>
</body>
</html>