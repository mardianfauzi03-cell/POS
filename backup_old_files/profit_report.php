<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: login.php"); exit; } include 'db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuntungan - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container">
            <a class="navbar-brand" href="#">POS Toko Beras</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link" href="index.php">Dashboard</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="managementDropdown" role="button" data-bs-toggle="dropdown">
                            Manajemen
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="products.php">Produk</a></li>
                            <li><a class="dropdown-item" href="kategori.php">Kategori</a></li>
                            <li><a class="dropdown-item" href="multisatuan.php">Multisatuan</a></li>
                            <li><a class="dropdown-item" href="suppliers.php">Supplier</a></li>
                            <li><a class="dropdown-item" href="purchases.php">Pembelian</a></li>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle active" href="#" id="reportsDropdown" role="button" data-bs-toggle="dropdown">
                            Laporan
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="sales_report.php">Laporan Penjualan</a></li>
                            <li><a class="dropdown-item" href="purchases_report.php">Laporan Pembelian</a></li>
                            <li><a class="dropdown-item" href="receivables_report.php">Laporan Piutang</a></li>
                            <li><a class="dropdown-item active" href="profit_report.php">Laporan Keuntungan</a></li>
                            <li><a class="dropdown-item" href="stock_report.php">Laporan Stok</a></li>
                            <li><a class="dropdown-item" href="transactions.php">Riwayat Transaksi</a></li>
                        </ul>
                    </li>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <?php echo $_SESSION['username']; ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="settings.php">Pengaturan</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <div class="container mt-4">
        <h2>Laporan Keuntungan</h2>
        <button class="btn btn-primary mb-3" onclick="window.print()">Cetak Laporan</button>
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Produk</th>
                    <th>Omset</th>
                    <th>Biaya</th>
                    <th>Keuntungan</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sql = "SELECT produk.name, SUM(penjualan.total) AS omset, SUM(pembelian.cost * penjualan.quantity) AS biaya FROM penjualan JOIN produk ON penjualan.product_id = produk.id LEFT JOIN pembelian ON pembelian.product_id = produk.id GROUP BY produk.id";
                $result = $conn->query($sql);
                $total_keuntungan = 0;
                if ($result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        $keuntungan = $row["omset"] - ($row["biaya"] ?? 0);
                        echo "<tr><td>" . $row["name"]. "</td><td>Rp " . number_format($row["omset"], 0, ',', '.') . "</td><td>Rp " . number_format($row["biaya"] ?? 0, 0, ',', '.') . "</td><td>Rp " . number_format($keuntungan, 0, ',', '.') . "</td></tr>";
                        $total_keuntungan += $keuntungan;
                    }
                } else {
                    echo "<tr><td colspan='4'>Tidak ada data</td></tr>";
                }
                ?>
            </tbody>
        </table>
        <h4>Total Keuntungan: Rp <?php echo number_format($total_keuntungan, 0, ',', '.'); ?></h4>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>