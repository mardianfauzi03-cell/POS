<?php
// Ambil nama toko dari database untuk ditampilkan di sidebar
if (!isset($conn)) {
    require_once __DIR__ . '/../config/db.php';
}
$nama_toko = 'POS Toko Beras'; // Default value
if (isset($conn)) {
    $nama_toko_query = "SELECT nama_toko FROM pengaturan WHERE id = 1 LIMIT 1";
    try {
        $nama_toko_result = $conn->query($nama_toko_query);
        if ($nama_toko_result && $nama_toko_result->num_rows > 0) {
            $row = $nama_toko_result->fetch_assoc();
            if (isset($row['nama_toko']) && $row['nama_toko'] !== '') {
                $nama_toko = $row['nama_toko'];
            }
        }
    } catch (mysqli_sql_exception $e) {
        // Table missing or other DB error — fall back to default name
    } catch (Exception $e) {
        // Generic fallback
    }
}

// Dapatkan path dari URL untuk menentukan halaman aktif
$current_page = basename($_SERVER['PHP_SELF']);
$current_path = $_SERVER['REQUEST_URI'];

// Status untuk membuka dropdown secara server-side (lebih stabil daripada JS saja)
$is_management_active = (
    $current_page === 'products.php' || strpos($current_path, 'modules/products') !== false ||
    $current_page === 'suppliers.php' ||
    $current_page === 'users.php' || strpos($current_path, 'modules/users') !== false ||
    $current_page === 'purchases.php'
);

$is_report_active = (
    strpos($current_path, 'report') !== false ||
    $current_page === 'transactions.php'
);

$is_receivables_active = (
    $current_page === 'piutang.php' || strpos($current_path, 'modules/receivables') !== false
);

$is_administration_active = (
    $current_page === 'log_aktivitas.php' || strpos($current_path, 'modules/log_aktivitas') !== false ||
    $current_page === 'penyesuaian_stok.php' || strpos($current_path, 'modules/penyesuaian_stok') !== false
);

$is_delivery_active = (
    $current_page === 'po_barang.php' || 
    $current_page === 'pengiriman_antar_toko.php' ||
    $current_page === 'laporan_pengiriman.php' ||
    strpos($current_path, 'po_barang') !== false ||
    strpos($current_path, 'pengiriman_antar_toko') !== false
);

$is_expenses_active = (
    $current_page === 'pengeluaran.php' || strpos($current_path, 'modules/expenses') !== false
);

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
        
        <li><a href="<?php echo $base_url; ?>/modules/receivables/piutang.php" class="<?php echo $is_receivables_active ? 'active' : ''; ?>"><i class="fas fa-file-invoice-dollar"></i> Piutang</a></li>

        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
        <li class="dropdown <?php echo $is_management_active ? 'open' : ''; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_management_active ? 'active' : ''; ?>"><i class="fas fa-cogs"></i> Manajemen</a>
            <ul class="dropdown-menu">
                <li><a href="<?php echo $base_url; ?>/products.php" class="<?php echo ($current_page === 'products.php' || strpos($current_path, 'modules/products') !== false) ? 'active' : ''; ?>">Produk</a></li>
                <li><a href="<?php echo $base_url; ?>/modules/receivables/pelanggan.php" class="<?php echo ($current_page === 'pelanggan.php') ? 'active' : ''; ?>">Pelanggan</a></li>
                <li><a href="<?php echo $base_url; ?>/suppliers.php" class="<?php echo ($current_page === 'suppliers.php') ? 'active' : ''; ?>">Supplier</a></li>
                <li><a href="<?php echo $base_url; ?>/users.php" class="<?php echo ($current_page === 'users.php' || strpos($current_path, 'modules/users') !== false) ? 'active' : ''; ?>">Pengguna</a></li>
                <li><a href="<?php echo $base_url; ?>/purchases.php" class="<?php echo ($current_page === 'purchases.php') ? 'active' : ''; ?>">Pembelian</a></li>
            </ul>
        </li>
        <li class="dropdown <?php echo $is_report_active ? 'open' : ''; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_report_active ? 'active' : ''; ?>"><i class="fas fa-chart-bar"></i> Laporan</a>
            <ul class="dropdown-menu">
                <li><a href="<?php echo $base_url; ?>/sales_report.php" class="<?php echo ($current_page === 'sales_report.php') ? 'active' : ''; ?>">Laporan Penjualan</a></li>
                <li><a href="<?php echo $base_url; ?>/modules/reports/transaction_detail_report.php" class="<?php echo ($current_page === 'transaction_detail_report.php' || strpos($current_path, 'transaction_detail_report') !== false) ? 'active' : ''; ?>">Laporan Detail Transaksi</a></li>
                <li><a href="<?php echo $base_url; ?>/purchases_report.php" class="<?php echo ($current_page === 'purchases_report.php') ? 'active' : ''; ?>">Laporan Pembelian</a></li>
                <li><a href="<?php echo $base_url; ?>/stock_report.php" class="<?php echo ($current_page === 'stock_report.php') ? 'active' : ''; ?>">Laporan Stok</a></li>
                <li><a href="<?php echo $base_url; ?>/modules/reports/receivables_report.php" class="<?php echo ($current_page === 'receivables_report.php') ? 'active' : ''; ?>">Laporan Piutang</a></li>
                <li><a href="<?php echo $base_url; ?>/profit_report.php" class="<?php echo ($current_page === 'profit_report.php') ? 'active' : ''; ?>">Laporan Keuntungan</a></li>
                <li><a href="<?php echo $base_url; ?>/modules/reports/slip_keuangan.php" class="<?php echo ($current_page === 'slip_keuangan.php') ? 'active' : ''; ?>">Slip Pemasukan &amp; Pengeluaran</a></li>
            </ul>
        </li>
        <li class="dropdown <?php echo $is_administration_active ? 'open' : ''; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_administration_active ? 'active' : ''; ?>"><i class="fas fa-lock"></i> Administrasi</a>
            <ul class="dropdown-menu">
                <li><a href="<?php echo $base_url; ?>/modules/log_aktivitas/log_aktivitas.php" class="<?php echo ($current_page === 'log_aktivitas.php' || strpos($current_path, 'modules/log_aktivitas') !== false) ? 'active' : ''; ?>">Log Aktivitas</a></li>
                <li><a href="<?php echo $base_url; ?>/modules/penyesuaian_stok/penyesuaian_stok.php" class="<?php echo ($current_page === 'penyesuaian_stok.php' || strpos($current_path, 'modules/penyesuaian_stok') !== false) ? 'active' : ''; ?>">Penyesuaian Stok</a></li>
            </ul>
        </li>
        <li class="dropdown <?php echo $is_delivery_active ? 'open' : ''; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_delivery_active ? 'active' : ''; ?>"><i class="fas fa-boxes"></i> Pengiriman</a>
            <ul class="dropdown-menu">
                <li><a href="<?php echo $base_url; ?>/po_barang.php" class="<?php echo ($current_page === 'po_barang.php' || strpos($current_path, 'po_barang') !== false) ? 'active' : ''; ?>">PO BARANG</a></li>
                <li><a href="<?php echo $base_url; ?>/pengiriman_antar_toko.php" class="<?php echo ($current_page === 'pengiriman_antar_toko.php' || strpos($current_path, 'pengiriman_antar_toko') !== false) ? 'active' : ''; ?>">Pengiriman Antar Toko</a></li>
                <li><a href="<?php echo $base_url; ?>/laporan_pengiriman.php" class="<?php echo ($current_page === 'laporan_pengiriman.php') ? 'active' : ''; ?>">Laporan Pengiriman</a></li>
            </ul>
        </li>
        <li><a href="<?php echo $base_url; ?>/settings.php" class="<?php echo ($current_page === 'settings.php') ? 'active' : ''; ?>"><i class="fas fa-sliders-h"></i> Pengaturan</a></li>
        <li><a href="<?php echo $base_url; ?>/modules/expenses/pengeluaran.php" class="<?php echo $is_expenses_active ? 'active' : ''; ?>"><i class="fas fa-money-bill-wave"></i> Pengeluaran</a></li>
        <?php endif; ?>
    </ul>
    <div class="sidebar-footer">
        <div id="sidebarQZStatus" style="margin-bottom: 10px; padding: 8px; background: #f8f9fa; border-radius: 5px; border-left: 3px solid #0d6efd;">
            <small style="display: block; color: #666; margin-bottom: 5px;"><strong>Printer</strong></small>
            <div id="qzStatusBadge" style="display: flex; align-items: center; gap: 5px;">
                <span class="badge bg-secondary" style="font-size: 11px;">Cek...</span>
            </div>
        </div>
        <a href="<?php echo $base_url; ?>/logout.php" class="btn btn-danger w-100">Logout</a>
    </div>
</div>
