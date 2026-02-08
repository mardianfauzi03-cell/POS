<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } 
require_once dirname(__DIR__, 2) . '/config/db.php'; 
require_once dirname(__DIR__, 2) . '/helpers/price_calculator.php';

// Fetch printer settings
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? ['printer_laporan' => 'A4'];
$ukuran_kertas = $settings['printer_laporan'] ?? 'A4';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Stok - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/stock-report.css" rel="stylesheet">
    
    <!-- Dynamic Print Styles Based on Settings -->
    <style>
        @media print {
            @page {
                size: <?php echo $ukuran_kertas; ?>mm auto;
                margin: <?php echo $ukuran_kertas == '80' ? '5mm' : '3mm'; ?>;
            }

            body {
                font-size: <?php echo $ukuran_kertas == '58' ? '10px' : ($ukuran_kertas == '65' ? '11px' : '12px'); ?>;
                width: <?php echo $ukuran_kertas; ?>mm;
                margin: 0 auto;
            }

            .print-container {
                width: 100%;
                padding: <?php echo $ukuran_kertas == '58' ? '2mm' : ($ukuran_kertas == '65' ? '3mm' : '4mm'); ?>;
            }

            .print-container h2 {
                font-size: <?php echo $ukuran_kertas == '58' ? '14px' : ($ukuran_kertas == '65' ? '16px' : '18px'); ?>;
                text-align: center;
            }

            table {
                font-size: <?php echo $ukuran_kertas == '58' ? '9px' : ($ukuran_kertas == '65' ? '10px' : '11px'); ?>;
            }

            th, td {
                padding: <?php echo $ukuran_kertas == '58' ? '2px' : ($ukuran_kertas == '65' ? '3px' : '4px'); ?> !important;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <h2>Laporan Stok</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>

        <!-- Filter Card -->
        <div class="filter-card" style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
            <form method="GET" action="">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Tanggal Mulai</label>
                        <input type="date" class="form-control" name="start_date" value="<?php echo isset($_GET['start_date']) ? htmlspecialchars($_GET['start_date']) : ''; ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tanggal Akhir</label>
                        <input type="date" class="form-control" name="end_date" value="<?php echo isset($_GET['end_date']) ? htmlspecialchars($_GET['end_date']) : ''; ?>">
                    </div>
                    <div class="col-md-4" style="display: flex; gap: 10px; align-items: flex-end;">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        <a href="" class="btn btn-secondary flex-grow-1">
                            <i class="fas fa-redo"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <?php
        $start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : date('Y-m-d');
        $end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : date('Y-m-d');
        $show_report = true;
        ?>
        
        <?php if ($show_report): ?>
        <div class="no-print mb-3">
            <button class="btn btn-secondary" onclick="printPage({title: 'Laporan Stok'})">
                <i class="fas fa-print me-2"></i> Cetak
            </button>
        </div>

        <div class="print-container">
            <h2>Laporan Stok Produk</h2>
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Produk</th>
                        <th style="text-align: right;">Harga Beli</th>
                        <th style="text-align: right;">Harga Jual</th>
                        <th style="text-align: center;">Stok</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $sql = "SELECT * FROM produk ORDER BY nama";
                    $result = $conn->query($sql);
                    while ($row = $result->fetch_assoc()) {
                        $status = $row['stok'] > 10 ? 'Tersedia' : ($row['stok'] > 0 ? 'Sedikit' : 'Habis');
                        $price_per_kg = format_price_per_kg($row['harga_beli'], $row['nama']);
                        
                        echo "<tr>";
                        echo "<td>" . $row['kode'] . "</td>";
                        echo "<td>" . $row['nama'];
                        if (!empty($price_per_kg)) {
                            echo "<br><small style='font-style: italic; color: #666;'>(" . $price_per_kg . ")</small>";
                        }
                        echo "</td>";
                        echo "<td style='text-align: right;'>Rp " . number_format($row['harga_beli'], 0, ',', '.') . "</td>";
                        echo "<td style='text-align: right;'>Rp " . number_format($row['harga_jual'], 0, ',', '.') . "</td>";
                        echo "<td style='text-align: center;'>" . $row['stok'] . "</td>";
                        echo "<td>" . $status . "</td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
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
    <script src="../../assets/js/modules/reports/stock-report.js"></script>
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