<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } if ($_SESSION['role'] !== 'admin') { header("Location: ../../index.php"); exit; } require_once __DIR__ . '/../../config/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Piutang - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <h2>Laporan Piutang</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
    <div class="print-container container mt-4">
        <h2>Laporan Piutang</h2>
        
        <!-- Filter Card -->
        <div class="filter-card no-print" style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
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
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search"></i> Filter
                        </button>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label>
                        <a href="" class="btn btn-secondary w-100">
                            <i class="fas fa-redo"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>
        
        <?php
        $start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : '';
        $end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : '';
        $has_date_filter = $start_date !== '' && $end_date !== '';
        $show_report = true;
        ?>
        
        <?php if ($show_report): ?>
        <button class="btn btn-primary mb-3 no-print" onclick="printPage({title: 'Laporan Piutang'})">Cetak Laporan</button>
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>No. Faktur</th>
                    <th>Pelanggan</th>
                    <th>No. Referensi</th>
                    <th>Total</th>
                    <th>Terbayar</th>
                    <th>Sisa Piutang</th>
                    <th>Status</th>
                    <th>Jatuh Tempo</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Query untuk piutang dari tabel piutang
                if ($has_date_filter) {
                    $sql = "SELECT p.id, p.nomor_faktur, pel.nama as nama_pelanggan, 
                            p.total_jumlah, p.jumlah_dibayar, p.sisa_jumlah, p.status,
                            p.tanggal_jatuh_tempo, p.dibuat_pada 
                            FROM piutang p
                            LEFT JOIN pelanggan pel ON p.pelanggan_id = pel.id 
                            WHERE p.status != 'paid' AND DATE(p.dibuat_pada) BETWEEN '$start_date' AND '$end_date'
                            ORDER BY p.dibuat_pada DESC";
                } else {
                    $sql = "SELECT p.id, p.nomor_faktur, pel.nama as nama_pelanggan, 
                            p.total_jumlah, p.jumlah_dibayar, p.sisa_jumlah, p.status,
                            p.tanggal_jatuh_tempo, p.dibuat_pada 
                            FROM piutang p
                            LEFT JOIN pelanggan pel ON p.pelanggan_id = pel.id 
                            WHERE p.status != 'paid'
                            ORDER BY p.dibuat_pada DESC";
                }
                $result = $conn->query($sql);
                $total_piutang = 0;
                if ($result && $result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        $status_class = [
                            'unpaid' => 'danger',
                            'partial' => 'warning',
                            'overdue' => 'dark'
                        ];
                        $status_label = [
                            'unpaid' => 'Belum Dibayar',
                            'partial' => 'Sebagian',
                            'overdue' => 'Lewat Tempo'
                        ];
                        
                        echo "<tr>
                            <td>" . htmlspecialchars($row["nomor_faktur"]). "</td>
                            <td>" . htmlspecialchars($row["nama_pelanggan"] ?: '-'). "</td>
                            <td>" . htmlspecialchars($row["nomor_faktur"]). "</td>
                            <td>Rp " . number_format($row["total_jumlah"], 0, ',', '.') . "</td>
                            <td>Rp " . number_format($row["jumlah_dibayar"], 0, ',', '.') . "</td>
                            <td>Rp " . number_format($row["sisa_jumlah"], 0, ',', '.') . "</td>
                            <td><span class='badge bg-" . $status_class[$row["status"]] . "'>" . $status_label[$row["status"]] . "</span></td>
                            <td>" . date('d/m/Y', strtotime($row["tanggal_jatuh_tempo"])). "</td>
                        </tr>";
                        $total_piutang += $row["sisa_jumlah"];
                    }
                } else {
                    echo "<tr><td colspan='8' class='text-center'>Tidak ada piutang</td></tr>";
                }
                ?>
            </tbody>
        </table>
        <h4 class="mt-3">Total Piutang: <span class='text-danger'>Rp <?php echo number_format($total_piutang, 0, ',', '.'); ?></span></h4>
        <?php else: ?>
        <div class="alert alert-info mt-4">
            <i class="fas fa-info-circle"></i> Silakan pilih tanggal mulai dan tanggal akhir, lalu klik <strong>Filter</strong> untuk menampilkan laporan.
        </div>
        <?php endif; ?>
    </div>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <!-- QZ Tray Dependencies -->
    <?php if (file_exists(__DIR__ . '/../../assets/vendor/qz-tray/qz-tray.js')): ?>
        <script src="../../assets/vendor/qz-tray/rsvp.min.js"></script>
        <script src="../../assets/vendor/qz-tray/sha256.min.js"></script>
        <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
    <?php endif; ?>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/qz-print-helper.js"></script>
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
