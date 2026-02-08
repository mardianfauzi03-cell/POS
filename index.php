<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: auth/login.php"); 
    exit; 
} 
// Load DB config directly
require_once __DIR__ . '/config/db.php';

// Fetch nama toko dari database pengaturan
$nama_toko_query = "SELECT nama_toko FROM pengaturan WHERE id = 1 LIMIT 1";
$nama_toko_result = $conn->query($nama_toko_query);
$nama_toko = ($nama_toko_result && $nama_toko_result->num_rows > 0) 
    ? $nama_toko_result->fetch_assoc()['nama_toko'] 
    : 'POS Toko Beras';

// Get dashboard stats dari transaksi_detail (single source of truth)
$omset_query = "SELECT COALESCE(SUM(subtotal), 0) as omset FROM transaksi_detail WHERE DATE(tanggal_transaksi) = CURDATE()";
$omset_result = $conn->query($omset_query);
$omset = ($omset_result && $omset_result->num_rows > 0) ? $omset_result->fetch_assoc()['omset'] : 0;

$profit_query = "SELECT COALESCE(SUM(keuntungan), 0) AS keuntungan FROM transaksi_detail WHERE DATE(tanggal_transaksi) = CURDATE()";
$profit_result = $conn->query($profit_query);
$profit = ($profit_result && $profit_result->num_rows > 0) ? $profit_result->fetch_assoc()['keuntungan'] : 0;

$product_count_query = "SELECT COUNT(*) as count FROM produk";
$product_count_result = $conn->query($product_count_query);
$product_count = ($product_count_result && $product_count_result->num_rows > 0) ? $product_count_result->fetch_assoc()['count'] : 0;

// Get barang terlaris (best sellers)
$best_sellers_query = "SELECT p.id, p.nama, p.kode, SUM(td.jumlah) as total_terjual 
                       FROM transaksi_detail td 
                       JOIN produk p ON td.produk_id = p.id 
                       WHERE DATE(td.tanggal_transaksi) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                       GROUP BY p.id 
                       ORDER BY total_terjual DESC 
                       LIMIT 10";
$best_sellers_result = $conn->query($best_sellers_query);

// Get barang dengan stok paling sedikit (low stock)
$low_stock_query = "SELECT id, nama, kode, stok 
                    FROM produk 
                    ORDER BY stok ASC 
                    LIMIT 10";
$low_stock_result = $conn->query($low_stock_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
    <link href="assets/css/modules/dashboard/index.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar Template -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4 sticky-top">
            <h3 class="h4 mb-0">Selamat Datang di <?php echo htmlspecialchars($nama_toko); ?></h3>
            <div class="user-info d-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
                <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <!-- Dashboard Content -->
        <div class="container-fluid">
            <div class="welcome-header">
                <div class="text-muted"><?php echo date('d F Y'); ?></div>
            </div>

            <!-- Stats Cards -->
            <div class="stats-cards">
                <div class="stats-card success">
                    <div class="stats-card-content">
                        <h3>💰 Omset Hari Ini</h3>
                        <div class="value"><?php echo 'Rp ' . number_format($omset, 0, ',', '.'); ?></div>
                        <small>Total penjualan hari ini</small>
                    </div>
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stats-card info">
                    <div class="stats-card-content">
                        <h3>📈 Keuntungan Hari Ini</h3>
                        <div class="value"><?php echo 'Rp ' . number_format($profit, 0, ',', '.'); ?></div>
                        <small>Total keuntungan hari ini</small>
                    </div>
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="stats-card warning">
                    <div class="stats-card-content">
                        <h3>📦 Total Produk</h3>
                        <div class="value"><?php echo $product_count; ?></div>
                        <small>Jumlah produk terdaftar</small>
                    </div>
                    <i class="fas fa-boxes"></i>
                </div>
            </div>

            <!-- Best Sellers & Low Stock Tables -->
            <div class="row mt-4">
                <!-- Barang Terlaris -->
                <div class="col-md-6">
                    <div class="chart-container">
                        <h3><i class="fas fa-fire"></i> Barang Terlaris (30 Hari Terakhir)</h3>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Nama Barang</th>
                                        <th class="text-end">Terjual</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if ($best_sellers_result && $best_sellers_result->num_rows > 0) {
                                        while ($row = $best_sellers_result->fetch_assoc()) {
                                            echo "<tr>
                                                <td>" . htmlspecialchars($row['nama']) . "</td>
                                                <td class='text-end'><span class='badge bg-success'>" . $row['total_terjual'] . "</span></td>
                                            </tr>";
                                        }
                                    } else {
                                        echo "<tr><td colspan='2' class='text-center text-muted'>Belum ada transaksi</td></tr>";
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Barang dengan Stok Paling Sedikit -->
                <div class="col-md-6">
                    <div class="chart-container">
                        <h3><i class="fas fa-exclamation-circle"></i> Barang Stok Paling Sedikit</h3>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Nama Barang</th>
                                        <th class="text-end">Stok</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if ($low_stock_result && $low_stock_result->num_rows > 0) {
                                        while ($row = $low_stock_result->fetch_assoc()) {
                                            $stock_color = $row['stok'] == 0 ? 'danger' : ($row['stok'] < 5 ? 'warning' : 'success');
                                            echo "<tr>
                                                <td>" . htmlspecialchars($row['nama']) . "</td>
                                                <td class='text-end'><span class='badge bg-" . $stock_color . "'>" . $row['stok'] . "</span></td>
                                            </tr>";
                                        }
                                    } else {
                                        echo "<tr><td colspan='2' class='text-center text-muted'>Belum ada produk</td></tr>";
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    
    <!-- QZ Tray Dependencies & Checker -->
    <?php if (file_exists(__DIR__ . '/assets/vendor/qz-tray/qz-tray.js')): ?>
        <script src="assets/vendor/qz-tray/rsvp.min.js"></script>
        <script src="assets/vendor/qz-tray/sha256.min.js"></script>
        <script src="assets/vendor/qz-tray/qz-tray.js"></script>
    <?php endif; ?>
    <script src="assets/js/qz-tray-checker.js"></script>
    
    <script src="assets/js/common.js"></script>
    <script src="assets/js/modules/dashboard/index.js"></script>
</body>
</html>

