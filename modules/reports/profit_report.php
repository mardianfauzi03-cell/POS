<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } require_once dirname(__DIR__, 2) . '/config/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuntungan - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/style.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .main-content { margin-left: 250px; padding: 20px; }
    </style>
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content">
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Laporan Keuntungan</h2>
            <button class="btn btn-primary" onclick="window.print()"><i class="fas fa-print me-2"></i>Cetak Laporan</button>
        </div>
        <div class="card shadow-sm">
            <div class="card-body">
                <table class="table table-hover mb-0">
                    <thead style="background: #f8f9fa;">
                        <tr>
                            <th>Produk</th>
                            <th>Qty</th>
                            <th>Omset</th>
                            <th>Modal</th>
                            <th>Keuntungan</th>
                        </tr>
                    </thead>
            <tbody>
                <?php
                // Laporan keuntungan hanya menggunakan data transaksi_detail, jangan bergantung pada tabel produk
                $sql = "SELECT nama_produk, SUM(jumlah) as total_qty, SUM(subtotal) as omset, SUM(subtotal - keuntungan) as modal, SUM(keuntungan) as total_keuntungan FROM transaksi_detail GROUP BY produk_id ORDER BY total_keuntungan DESC";
                $result = $conn->query($sql);
                $grand_total_keuntungan = 0;
                if ($result && $result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        $keuntungan = $row["total_keuntungan"] ?? 0;
                        echo "<tr><td>" . htmlspecialchars($row["nama_produk"]). "</td><td>" . $row["total_qty"] . "</td><td>Rp " . number_format($row["omset"] ?? 0, 0, ',', '.') . "</td><td>Rp " . number_format($row["modal"] ?? 0, 0, ',', '.') . "</td><td>Rp " . number_format($keuntungan, 0, ',', '.') . "</td></tr>";
                        $grand_total_keuntungan += $keuntungan;
                    }
                } else {
                    echo "<tr><td colspan='5'>Tidak ada data</td></tr>";
                }
                ?>
            </tbody>
        </table>
            </div>
        </div>
        <div class="mt-4">
            <h5 class="text-muted">Ringkasan Keuntungan</h5>
            <div class="card border-success">
                <div class="card-body">
                    <h4 class="text-success">Total Keuntungan: Rp <?php echo number_format($grand_total_keuntungan, 0, ',', '.'); ?></h4>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/script.js"></script>
</body>
</html>