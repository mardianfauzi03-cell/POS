<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: auth/login.php"); 
    exit; 
} 
// Load DB config directly
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
enforceMenuAccess($conn, 'dashboard');

// Fetch pengaturan toko
$settings = getStoreSettings($conn);
$nama_toko = !empty($settings['nama_toko']) ? $settings['nama_toko'] : 'POS Toko Beras';
$logo_url = getStoreLogoUrl($settings['logo_toko'] ?? '');

// Get dashboard stats dari transaksi_detail (single source of truth)
$omset_query = "SELECT COALESCE(SUM(subtotal), 0) as omset FROM transaksi_detail WHERE DATE(tanggal_transaksi) = CURDATE()";
$omset_result = $conn->query($omset_query);
$omset = ($omset_result && $omset_result->num_rows > 0) ? $omset_result->fetch_assoc()['omset'] : 0;

$profit_query = "SELECT COALESCE(SUM(keuntungan), 0) AS keuntungan FROM transaksi_detail WHERE DATE(tanggal_transaksi) = CURDATE()";
$profit_result = $conn->query($profit_query);
$profit = ($profit_result && $profit_result->num_rows > 0) ? $profit_result->fetch_assoc()['keuntungan'] : 0;

$total_piutang_query = "SELECT COALESCE(SUM(sisa_jumlah), 0) as total_piutang_belum_lunas FROM piutang WHERE status IN ('unpaid', 'partial', 'overdue')";
$total_piutang_result = $conn->query($total_piutang_query);
$total_piutang_belum_lunas = ($total_piutang_result && $total_piutang_result->num_rows > 0) ? $total_piutang_result->fetch_assoc()['total_piutang_belum_lunas'] : 0;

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
    <meta name="theme-color" content="#667eea">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="POS Beras">
    <title>Dashboard - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link rel="manifest" href="../../manifest.json">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 192 192'><rect fill='%23667eea' width='192' height='192'/><text x='50%' y='50%' font-size='100' font-weight='bold' text-anchor='middle' dominant-baseline='middle' fill='white' font-family='Arial'>POS</text></svg>">
    <link rel="apple-touch-icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 192 192'><rect fill='%23667eea' width='192' height='192'/><text x='50%' y='50%' font-size='100' font-weight='bold' text-anchor='middle' dominant-baseline='middle' fill='white' font-family='Arial'>POS</text></svg>">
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
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-3 px-md-4 sticky-top d-flex align-items-center justify-content-between" style="position: relative; min-height: 60px;">
            <div class="d-flex align-items-center" style="gap: 12px; flex-shrink: 0;">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar" style="position: static;">
                    <i class="fas fa-bars"></i>
                </button>
                <?php if (!empty($logo_url)): ?>
                    <img src="<?php echo htmlspecialchars($logo_url); ?>" alt="Logo Toko" style="max-height: 38px; max-width: 120px; object-fit: contain;">
                <?php endif; ?>
            </div>
            
            <!-- Posisi Tengah: Teks Berjalan (Marquee) dari Kanan ke Kiri -->
            <div class="dashboard-marquee-container flex-grow-1 mx-3" title="Pengumuman Toko">
                <span class="dashboard-marquee-text text-primary fs-5">
                    ✨ Selamat Datang di <?php echo htmlspecialchars($nama_toko); ?> ✨
                </span>
            </div>

            <div class="user-info d-lg-flex align-items-center d-none ms-auto flex-shrink-0">
                <span class="me-3 text-dark fw-semibold"><i class="fas fa-user-circle me-1 text-primary"></i> <?php echo htmlspecialchars($_SESSION['username']); ?></span>
                <a href="logout.php" class="btn btn-sm btn-outline-danger"><i class="fas fa-sign-out-alt me-1"></i>Logout</a>
            </div>
        </nav>

        <!-- Dashboard Content -->
        <div class="container-fluid">
            <div class="welcome-header d-flex justify-content-between align-items-center mb-4 position-relative">
                <div class="d-flex align-items-center gap-3">
                    <?php if (!empty($logo_url)): ?>
                        <div class="dashboard-store-logo p-2 bg-white rounded shadow-sm border d-sm-none">
                            <img src="<?php echo htmlspecialchars($logo_url); ?>" alt="Logo" style="max-height: 38px; max-width: 100px; object-fit: contain;">
                        </div>
                    <?php endif; ?>
                    <div>
                        <h3 class="mb-0 fw-bold text-dark"><?php echo htmlspecialchars($nama_toko); ?></h3>
                    </div>
                </div>

                <!-- Posisi Tengah: TimeDate Badge Realtime -->
                <div class="pos-timedate-center pos-live-clock shadow-sm mx-auto my-2 my-md-0" title="Waktu & Tanggal Sistem">
                    <i class="fas fa-clock"></i>
                    <span class="clock-date"><?php echo date('d M Y'); ?></span>
                    <span class="clock-time font-monospace fw-bold"><?php echo date('H:i:s'); ?></span>
                </div>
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
                        <h3>💳 Total Piutang</h3>
                        <div class="value"><?php echo 'Rp ' . number_format($total_piutang_belum_lunas, 0, ',', '.'); ?></div>
                        <small>Piutang yang belum dilunasi</small>
                    </div>
                    <i class="fas fa-file-invoice-dollar"></i>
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
        <script src="assets/vendor/qz-tray/sha256-compat.js"></script>
        <script src="assets/vendor/qz-tray/qz-tray.js"></script>
        <script src="assets/vendor/qz-tray/qz-tray-config.js"></script>
    <?php endif; ?>
    <script src="assets/js/qz-tray-checker.js"></script>
    
    <script src="assets/js/common.js"></script>
    <script src="assets/js/modules/dashboard/index.js"></script>
    
    <!-- Service Worker Registration -->
    <script>
        // Register service worker for PWA functionality
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('../../assets/js/service-worker.js', {
                    scope: '/pos%20beras/'
                }).then(registration => {
                    console.log('Service Worker registered successfully:', registration);
                }).catch(error => {
                    console.log('Service Worker registration failed:', error);
                });
            });
        }

        // Detect online/offline status
        window.addEventListener('online', () => {
            console.log('Back online!');
            // Show notification
            if ('Notification' in window && Notification.permission === 'granted') {
                new Notification('POS Toko Beras', {
                    body: 'Koneksi kembali, aplikasi siap digunakan kembali',
                    icon: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 192 192"><rect fill="%23667eea" width="192" height="192"/><text x="50%" y="50%" font-size="100" font-weight="bold" text-anchor="middle" dominant-baseline="middle" fill="white" font-family="Arial">POS</text></svg>'
                });
            }
        });

        window.addEventListener('offline', () => {
            console.log('Gone offline!');
            // Show notification
            if ('Notification' in window && Notification.permission === 'granted') {
                new Notification('Mode Offline Aktif', {
                    body: 'Anda sedang dalam mode offline. Data akan tersinkronisasi saat online kembali.'
                });
            }
        });

        // Request notification permission
        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission();
        }
    </script>
</body>
</html>

