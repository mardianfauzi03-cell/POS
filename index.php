<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: auth/login.php"); 
    exit; 
} 
require_once 'db.php'; 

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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        /* Dashboard specific styles */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border-left: 4px solid #28a745;
        }

        .stat-card.success { border-left-color: #28a745; }
        .stat-card.info { border-left-color: #17a2b8; }
        .stat-card.warning { border-left-color: #ffc107; }

        .stat-card h3 {
            margin: 0 0 10px 0;
            font-size: 14px;
            color: #6c757d;
            text-transform: uppercase;
            font-weight: 600;
        }

        .stat-card .value {
            font-size: 28px;
            font-weight: 700;
            color: #495057;
            margin: 0;
        }

        .chart-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }

        .chart-container h3 {
            margin-bottom: 20px;
            color: #495057;
        }

        .welcome-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        @media (max-width: 768px) {
            .welcome-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4 sticky-top">
            <h3 class="h4 mb-0">Selamat Datang di SUMBER NEGERI</h3>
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
                <div class="stat-card success">
                    <h3>Omset Hari Ini</h3>
                    <div class="value"><?php echo 'Rp ' . number_format($omset, 0, ',', '.'); ?></div>
                    <small class="text-muted">Total penjualan hari ini</small>
                </div>
                <div class="stat-card info">
                    <h3>Keuntungan Hari Ini</h3>
                    <div class="value"><?php echo 'Rp ' . number_format($profit, 0, ',', '.'); ?></div>
                    <small class="text-muted">Total keuntungan hari ini</small>
                </div>
                <div class="stat-card warning">
                    <h3>Total Produk</h3>
                    <div class="value"><?php echo $product_count; ?></div>
                    <small class="text-muted">Jumlah produk terdaftar</small>
                </div>
            </div>

            <!-- Best Sellers & Low Stock Tables -->
            <div class="row mt-4">
                <!-- Barang Terlaris -->
                <div class="col-md-6">
                    <div class="chart-container">
                        <h3><i class="fas fa-fire text-warning"></i> Barang Terlaris (30 Hari Terakhir)</h3>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-light">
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
                                                <td class='text-end'><strong>" . $row['total_terjual'] . "</strong></td>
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
                        <h3><i class="fas fa-exclamation-circle text-danger"></i> Barang Stok Paling Sedikit</h3>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-light">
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
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/script.js"></script>
</body>
</html>

