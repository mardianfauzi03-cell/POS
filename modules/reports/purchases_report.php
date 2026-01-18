<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } if ($_SESSION['role'] !== 'admin') { header("Location: ../../index.php"); exit; } require_once dirname(__DIR__, 2) . '/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Pembelian - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h4>POS Toko Beras</h4>
        </div>
        <ul class="sidebar-menu">
            <li><a href="../../index.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle"><i class="fas fa-cogs"></i> Manajemen</a>
                <ul class="dropdown-menu">
                    <li><a href="../../products.php">Produk</a></li>
                    <li><a href="../../kategori.php">Kategori</a></li>
                    <li><a href="../../multisatuan.php">Multisatuan</a></li>
                    <li><a href="../../suppliers.php">Supplier</a></li>
                    <li><a href="../../purchases.php">Pembelian</a></li>
                </ul>
            </li>
            <li class="dropdown open">
                <a href="#" class="dropdown-toggle"><i class="fas fa-chart-bar"></i> Laporan</a>
                <ul class="dropdown-menu">
                    <li><a href="../../sales_report.php">Laporan Penjualan</a></li>
                    <li><a href="../../purchases_report.php" class="active">Laporan Pembelian</a></li>
                    <li><a href="../../receivables_report.php">Laporan Piutang</a></li>
                    <li><a href="../../profit_report.php">Laporan Keuntungan</a></li>
                    <li><a href="../../stock_report.php">Laporan Stok</a></li>
                    <li><a href="../../transactions.php">Riwayat Transaksi</a></li>
                </ul>
            </li>
            <?php endif; ?>
        </ul>
        <div class="sidebar-footer">
            <div class="user-info">
                <span><?php echo $_SESSION['username']; ?></span>
                <a href="../../settings.php"><i class="fas fa-cog"></i></a>
                <a href="../../logout.php"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>
    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <h2>Laporan Pembelian</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
    <div class="container mt-4">
        <h2>Laporan Pembelian</h2>
        <button class="btn btn-primary mb-3" onclick="window.print()">Cetak Laporan</button>
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Supplier</th>
                    <th>Produk</th>
                    <th>Jumlah</th>
                    <th>Biaya Total</th>
                    <th>Tanggal</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sql = "SELECT pembelian.id, suppliers.nama AS supplier, produk.nama AS product, pembelian.jumlah, (pembelian.jumlah * pembelian.biaya) AS total_cost, pembelian.tanggal_pembelian FROM pembelian LEFT JOIN suppliers ON pembelian.pemasok_id = suppliers.id JOIN produk ON pembelian.produk_id = produk.id ORDER BY pembelian.tanggal_pembelian DESC";
                $result = $conn->query($sql);
                $total_biaya = 0;
                if ($result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        echo "<tr><td>" . $row["id"]. "</td><td>" . $row["supplier"]. "</td><td>" . $row["product"]. "</td><td>" . $row["jumlah"]. "</td><td>Rp " . number_format($row["total_cost"], 0, ',', '.') . "</td><td>" . $row["tanggal_pembelian"]. "</td></tr>";
                        $total_biaya += $row["total_cost"];
                    }
                } else {
                    echo "<tr><td colspan='6'>Tidak ada data pembelian</td></tr>";
                }
                ?>
            </tbody>
        </table>
        <h4>Total Biaya Pembelian: Rp <?php echo number_format($total_biaya, 0, ',', '.'); ?></h4>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/script.js"></script>
</body>
</html>
