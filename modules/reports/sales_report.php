<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } if ($_SESSION['role'] !== 'admin') { header("Location: ../../index.php"); exit; } require_once dirname(__DIR__, 2) . '/config/db.php'; 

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
    <title>Laporan Penjualan - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/sales-report.css" rel="stylesheet">
    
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
            <h2>Laporan Penjualan</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        <!-- Filter Card -->
        <div class="filter-card" style="background: #f8f9fa; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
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
        $search = isset($_GET['search']) ? $_GET['search'] : '';
        $show_report = true;
        ?>
        
        <?php if ($show_report): ?>
        <div class="no-print mb-3 d-flex gap-2 align-items-center">
            <button class="btn btn-primary" onclick="printReport()"><i class="fas fa-print me-2"></i>Cetak Laporan</button>
            <div class="d-flex" style="flex: 1; max-width: 400px;">
                <input type="text" class="form-control" id="searchInput" placeholder="Cari produk, kasir, atau satuan..." style="border-top-right-radius: 0; border-bottom-right-radius: 0; height: 38px;">
                <button class="btn btn-primary" style="border-top-left-radius: 0; border-bottom-left-radius: 0; height: 38px;">
                    <i class="fas fa-search"></i> Cari
                </button>
            </div>
        </div>
        <div class="print-container">
            <h2>Laporan Penjualan</h2>
            <p style="text-align: right; margin-bottom: 15px; color: #666;">Periode: <?php echo date('d/m/Y', strtotime($start_date)); ?> - <?php echo date('d/m/Y', strtotime($end_date)); ?></p>
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th style="text-align: center;">Jumlah</th>
                        <th style="text-align: center;">Satuan</th>
                        <th style="text-align: right;">Total</th>
                        <th>Kasir</th>
                        <th>Tanggal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Check and add satuan_digunakan column if not exists
                    $check_column = $conn->query("SHOW COLUMNS FROM transaksi_detail LIKE 'satuan_digunakan'");
                    if ($check_column->num_rows == 0) {
                        $conn->query("ALTER TABLE transaksi_detail ADD COLUMN satuan_digunakan VARCHAR(255) DEFAULT NULL");
                    }
                    
                    $sql = "SELECT id, kode_produk, nama_produk, jumlah, subtotal, nama_kasir, tanggal_transaksi, satuan_digunakan 
                            FROM transaksi_detail 
                            WHERE DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'
                            ORDER BY tanggal_transaksi DESC";
                    $result = $conn->query($sql);
                    $total_omset = 0;
                    if ($result && $result->num_rows > 0) {
                        while($row = $result->fetch_assoc()) {
                            $satuan_display = !empty($row["satuan_digunakan"]) ? $row["satuan_digunakan"] : '-';
                            echo "<tr>
                                <td>" . $row["nama_produk"]. "</td>
                                <td style='text-align: center;'>" . $row["jumlah"]. "</td>
                                <td style='text-align: center;'>" . $satuan_display . "</td>
                                <td style='text-align: right;'>Rp " . number_format($row["subtotal"], 0, ',', '.') . "</td>
                                <td>" . $row["nama_kasir"] . "</td>
                                <td>" . $row["tanggal_transaksi"]. "</td>
                            </tr>";
                            $total_omset += $row["subtotal"];
                        }
                    } else {
                        echo "<tr><td colspan='6'>Tidak ada data penjualan</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
            <div class="print-summary">
                <div class="total-line">Total Omset: Rp <?php echo number_format($total_omset, 0, ',', '.'); ?></div>
            </div>
        </div>
        <?php else: ?>
        <div class="alert alert-info mt-4">
            <i class="fas fa-info-circle"></i> Silakan pilih tanggal mulai dan tanggal akhir, lalu klik <strong>Filter</strong> untuk menampilkan laporan.
        </div>
        <?php endif; ?>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    
    <!-- QZ Tray Dependencies for Direct Print -->
    <?php if (file_exists(__DIR__ . '/../../assets/vendor/qz-tray/qz-tray.js')): ?>
        <script src="../../assets/vendor/qz-tray/rsvp.min.js"></script>
        <script src="../../assets/vendor/qz-tray/sha256.min.js"></script>
        <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
    <?php endif; ?>
    
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/reports/sales-report.js"></script>
    <script>
        // Get printer settings from PHP
        <?php
        $settings_query = "SELECT * FROM pengaturan WHERE id = 1";
        $settings_result = $conn->query($settings_query);
        $settings = $settings_result->fetch_assoc() ?? [];
        $nama_printer = $settings['nama_printer_laporan'] ?? '';
        ?>
        
        window.PRINTER_CONFIG = {
            printerName: <?php echo json_encode($nama_printer); ?>
        };
        
        /**
         * Print report using QZ Tray (direct print) with fallback to browser print
         */
        function printReport() {
            const printContent = document.querySelector('.print-container');
            if (!printContent) {
                alert('Konten laporan tidak ditemukan!');
                return;
            }
            
            // Get HTML content for printing
            const htmlContent = `
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset="UTF-8">
                    <title>Laporan Penjualan</title>
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                        h2 { text-align: center; margin-bottom: 10px; }
                        p { text-align: right; margin-bottom: 15px; color: #666; }
                        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        th { background-color: #f2f2f2; font-weight: bold; }
                        tfoot td { font-weight: bold; background-color: #f9f9f9; }
                        @media print {
                            body { margin: 10px; }
                        }
                    </style>
                </head>
                <body>
                    ${printContent.innerHTML}
                </body>
                </html>
            `;
            
            const printerName = window.PRINTER_CONFIG.printerName;
            
            // Try QZ Tray first for direct print
            if (typeof qz !== 'undefined' && qz.websocket) {
                qz.websocket.connect()
                    .then(function() {
                        console.log('QZ Tray connected for report print');
                        return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
                    })
                    .then(function(printer) {
                        console.log('Printing report to:', printer);
                        const config = qz.configs.create(printer, { scaleContent: false });
                        const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                        return qz.print(config, data);
                    })
                    .then(function() {
                        console.log('Report printed successfully via QZ Tray');
                        alert('Laporan berhasil dicetak!');
                    })
                    .catch(function(err) {
                        console.error('QZ Tray error, using fallback:', err);
                        // Fallback to browser print
                        if (confirm('QZ Tray tidak aktif.\n\nGunakan browser print dialog?')) {
                            printReportFallback(htmlContent);
                        }
                    });
            } else {
                // QZ Tray not available - use browser print
                console.log('QZ Tray not available, using browser print');
                printReportFallback(htmlContent);
            }
        }
        
        /**
         * Fallback print using browser print dialog
         */
        function printReportFallback(htmlContent) {
            const printWindow = window.open('', '', 'width=800,height=600');
            if (!printWindow) {
                alert('Popup diblokir. Mohon izinkan popup untuk mencetak.');
                return;
            }
            
            printWindow.document.write(htmlContent);
            printWindow.document.close();
            printWindow.focus();
            printWindow.print();
            
            // Auto-close after print dialog (optional)
            setTimeout(function() {
                printWindow.close();
            }, 500);
        }
        
        // Live search functionality
        document.getElementById('searchInput')?.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const tableRows = document.querySelectorAll('.table tbody tr');
            
            tableRows.forEach(row => {
                const text = row.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>