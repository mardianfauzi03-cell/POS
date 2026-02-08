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
    <title>Laporan Keuntungan - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/profit-report.css" rel="stylesheet">
    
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
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content">
        <!-- Filter Card -->
        <div class="filter-card" style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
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
        $start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : date('Y-m-d');
        $end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : date('Y-m-d');
        $show_report = true;
        ?>
        
        <?php if ($show_report): ?>
        <div class="no-print d-flex justify-content-between align-items-center mb-4">
            <h2>Laporan Keuntungan</h2>
            <button class="btn btn-primary" onclick="printPage({title: 'Laporan Keuntungan'})"><i class="fas fa-print me-2"></i>Cetak Laporan</button>
        </div>
        <div class="print-container">
            <h2 style="text-align: center; margin-bottom: 20px;">Laporan Keuntungan</h2>
            <p style="text-align: right; margin-bottom: 15px; color: #666;">Periode: <?php echo date('d/m/Y', strtotime($start_date)); ?> - <?php echo date('d/m/Y', strtotime($end_date)); ?></p>
            <table class="table table-hover mb-0" style="border-collapse: collapse;">
                <thead style="background: #f0f0f0; border: 1px solid #333;">
                    <tr>
                        <th style="border: 1px solid #333; padding: 7px;">Produk</th>
                        <th style="border: 1px solid #333; padding: 7px; text-align: center;">Qty</th>
                        <th style="border: 1px solid #333; padding: 7px; text-align: right;">Omset</th>
                        <th style="border: 1px solid #333; padding: 7px; text-align: right;">Modal</th>
                        <th style="border: 1px solid #333; padding: 7px; text-align: right;">Keuntungan</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                // Laporan keuntungan hanya menggunakan data transaksi_detail
                // Jumlah sudah disimpan dalam satuan dasar (pcs) saat transaksi
                // Jadi tidak perlu dikali konversi lagi agar tidak double count
                $sql = "SELECT produk_id, nama_produk, 
                    CAST(SUM(jumlah) AS UNSIGNED) as total_qty, 
                    SUM(subtotal) as omset, 
                    SUM(subtotal - keuntungan) as modal, 
                    SUM(keuntungan) as total_keuntungan 
                    FROM transaksi_detail 
                    WHERE DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date' 
                    GROUP BY produk_id, nama_produk 
                    ORDER BY total_keuntungan DESC";
                $result = $conn->query($sql);
                $grand_total_keuntungan = 0;
                   $grand_total_qty = 0;
                   $grand_total_omset = 0;
                   $grand_total_modal = 0;
                   if ($result && $result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        $keuntungan = $row["total_keuntungan"] ?? 0;
                           $omset = $row["omset"] ?? 0;
                           $modal = $row["modal"] ?? 0;
                           $qty = $row["total_qty"] ?? 0;
                        $total_qty = number_format($row["total_qty"], 0, ',', '.');
                        $price_per_kg = format_price_per_kg($modal, $row["nama_produk"]);
                        
                           echo "<tr style='border: 1px solid #ccc;'>";
                           echo "<td style='border: 1px solid #ccc; padding: 7px;'>" . htmlspecialchars($row["nama_produk"]);
                        if (!empty($price_per_kg)) {
                            echo "<br><small style='font-style: italic; color: #666;'>(" . $price_per_kg . ")</small>";
                        }
                        echo "</td>";
                        echo "<td style='border: 1px solid #ccc; padding: 7px; text-align: center;'>" . $total_qty . "</td>";
                        echo "<td style='border: 1px solid #ccc; padding: 7px; text-align: right;'>Rp " . number_format($omset, 0, ',', '.') . "</td>";
                        echo "<td style='border: 1px solid #ccc; padding: 7px; text-align: right;'>Rp " . number_format($modal, 0, ',', '.') . "</td>";
                        echo "<td style='border: 1px solid #ccc; padding: 7px; text-align: right;'>Rp " . number_format($keuntungan, 0, ',', '.') . "</td>";
                        echo "</tr>";
                        $grand_total_keuntungan += $keuntungan;
                           $grand_total_qty += $qty;
                           $grand_total_omset += $omset;
                           $grand_total_modal += $modal;
                    }
                } else {
                    echo "<tr><td colspan='5'>Tidak ada data</td></tr>";
                }
                ?>
                </tbody>
                <tfoot>
                    <tr style="border: 1px solid #333; background: #f0f0f0;">
                        <td style="border: 1px solid #333; padding: 7px; text-align: left; font-weight: bold;">TOTAL</td>
                        <td style="border: 1px solid #333; padding: 7px; text-align: center; font-weight: bold;"><?php echo number_format($grand_total_qty, 0, ',', '.'); ?></td>
                        <td style="border: 1px solid #333; padding: 7px; text-align: right; font-weight: bold;">Rp <?php echo number_format($grand_total_omset, 0, ',', '.'); ?></td>
                        <td style="border: 1px solid #333; padding: 7px; text-align: right; font-weight: bold;">Rp <?php echo number_format($grand_total_modal, 0, ',', '.'); ?></td>
                        <td style="border: 1px solid #333; padding: 7px; text-align: right; font-weight: bold;">Rp <?php echo number_format($grand_total_keuntungan, 0, ',', '.'); ?></td>
                    </tr>
                </tfoot>
            </table>
            </div>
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
    <script src="../../assets/js/modules/reports/profit-report.js"></script>
    <?php
    $settings_query = "SELECT * FROM pengaturan WHERE id = 1";
    $settings_result = $conn->query($settings_query);
    $settings = $settings_result->fetch_assoc() ?? [];
    ?>
    <script>
        window.PRINTER_CONFIG = {
            printerName: <?php echo json_encode($settings['nama_printer_laporan'] ?? ''); ?>
        };
    </script>
</body>
</html>