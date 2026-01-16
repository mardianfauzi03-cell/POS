<?php
// Ambil nama toko dari database untuk ditampilkan di sidebar
require_once dirname(__DIR__) . '/db.php'; // Use require_once to prevent re-inclusion issues
$nama_toko = 'POS Toko Beras'; // Default value
if (isset($conn)) {
    $nama_toko_query = "SELECT nama_toko FROM pengaturan WHERE id = 1 LIMIT 1";
    $nama_toko_result = $conn->query($nama_toko_query);
    if ($nama_toko_result && $nama_toko_result->num_rows > 0) {
        $nama_toko = $nama_toko_result->fetch_assoc()['nama_toko'];
    }
}

// Dapatkan path dari URL untuk menentukan halaman aktif
$current_page = basename($_SERVER['PHP_SELF']);
$current_path = $_SERVER['REQUEST_URI'];

// Dapatkan base URL dinamis dengan URL encode untuk spasi
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$base_url = $protocol . $_SERVER['HTTP_HOST'] . '/pos%20beras';
?>
<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <h4><?php echo htmlspecialchars($nama_toko); ?></h4>
    </div>
    <ul class="sidebar-menu">
        <li><a href="<?php echo $base_url; ?>/index.php" class="<?php echo ($current_page === 'index.php') ? 'active' : ''; ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
        
        <li><a href="<?php echo $base_url; ?>/sales.php" class="<?php echo ($current_page === 'sales.php') ? 'active' : ''; ?>"><i class="fas fa-shopping-cart"></i> Penjualan</a></li>

        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
        <li class="dropdown">
            <a href="#" class="dropdown-toggle"><i class="fas fa-cogs"></i> Manajemen</a>
            <ul class="dropdown-menu">
                <li><a href="<?php echo $base_url; ?>/products.php" class="<?php echo ($current_page === 'products.php' || strpos($current_path, 'modules/products') !== false) ? 'active' : ''; ?>">Produk</a></li>
                <li><a href="<?php echo $base_url; ?>/kategori.php" class="<?php echo ($current_page === 'kategori.php') ? 'active' : ''; ?>">Kategori</a></li>
                <li><a href="<?php echo $base_url; ?>/multisatuan.php" class="<?php echo ($current_page === 'multisatuan.php') ? 'active' : ''; ?>">Multisatuan</a></li>
                <li><a href="<?php echo $base_url; ?>/suppliers.php" class="<?php echo ($current_page === 'suppliers.php') ? 'active' : ''; ?>">Supplier</a></li>
                <li><a href="<?php echo $base_url; ?>/users.php" class="<?php echo ($current_page === 'users.php') ? 'active' : ''; ?>">Pengguna</a></li>
            </ul>
        </li>
        <li><a href="<?php echo $base_url; ?>/purchases.php" class="<?php echo ($current_page === 'purchases.php') ? 'active' : ''; ?>"><i class="fas fa-truck"></i> Pembelian</a></li>
        <li class="dropdown">
            <a href="#" class="dropdown-toggle"><i class="fas fa-chart-bar"></i> Laporan</a>
            <ul class="dropdown-menu">
                <li><a href="<?php echo $base_url; ?>/sales_report.php" class="<?php echo ($current_page === 'sales_report.php') ? 'active' : ''; ?>">Laporan Penjualan</a></li>
                <li><a href="<?php echo $base_url; ?>/purchases_report.php" class="<?php echo ($current_page === 'purchases_report.php') ? 'active' : ''; ?>">Laporan Pembelian</a></li>
                <li><a href="<?php echo $base_url; ?>/profit_report.php" class="<?php echo ($current_page === 'profit_report.php') ? 'active' : ''; ?>">Laporan Keuntungan</a></li>
                <li><a href="<?php echo $base_url; ?>/stock_report.php" class="<?php echo ($current_page === 'stock_report.php') ? 'active' : ''; ?>">Laporan Stok</a></li>
                <li><a href="<?php echo $base_url; ?>/transactions.php" class="<?php echo ($current_page === 'transactions.php') ? 'active' : ''; ?>">Riwayat Transaksi</a></li>
            </ul>
        </li>
        <li><a href="<?php echo $base_url; ?>/settings.php" class="<?php echo ($current_page === 'settings.php') ? 'active' : ''; ?>"><i class="fas fa-sliders-h"></i> Pengaturan</a></li>
        <?php endif; ?>
    </ul>
    <div class="sidebar-footer">
        <a href="<?php echo $base_url; ?>/logout.php" class="btn btn-danger w-100">Logout</a>
    </div>
</div>
