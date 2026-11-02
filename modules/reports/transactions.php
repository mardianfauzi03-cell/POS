<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header('Location: ../../auth/login.php'); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce menu access - izinkan user jika memiliki akses ke menu 'transaction_detail_report'
enforceMenuAccess($conn, 'transaction_detail_report'); 

$settings_query = "SELECT nama_toko FROM pengaturan WHERE id = 1 LIMIT 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi - <?php echo htmlspecialchars($settings['nama_toko'] ?? 'POS Toko Beras'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=2.0" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Riwayat Transaksi</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            </div>
        </nav>
        
        <div class="container-fluid mt-4">
            <div class="card">
                <div class="card-header">
                    <h5>Daftar Semua Transaksi</h5>
                </div>
                <div class="card-body">
                    <div class="table-scroll-container">
                        <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>No. Struk</th>
                                <th>Produk</th>
                                <th>Jumlah</th>
                                <th>Total</th>
                                <th>Kasir</th>
                                <th>Tanggal</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT pj.id, pj.nomor_struk, p.nama, pj.jumlah, pj.total, pg.nama_lengkap, pj.tanggal_penjualan 
                                    FROM penjualan pj 
                                    LEFT JOIN produk p ON pj.produk_id = p.id 
                                    LEFT JOIN pengguna pg ON pj.kasir_id = pg.id 
                                    ORDER BY pj.tanggal_penjualan DESC";
                            $result = $conn->query($sql);
                            if ($result && $result->num_rows > 0) {
                                while($row = $result->fetch_assoc()) {
                                    echo "<tr>";
                                    echo "<td data-label='Nomor Struk'><strong>" . htmlspecialchars($row['nomor_struk']) . "</strong></td>";
                                    echo "<td data-label='Produk'>" . htmlspecialchars($row['nama'] ?? '-') . "</td>";
                                    echo "<td data-label='Jumlah'>" . $row['jumlah'] . "</td>";
                                    echo "<td data-label='Total' style='color: #4f46e5; font-weight: 700;'>Rp " . number_format($row['total'], 0, ',', '.') . "</td>";
                                    echo "<td data-label='Kasir'>" . htmlspecialchars($row['nama_lengkap'] ?? '-') . "</td>";
                                    echo "<td data-label='Tanggal'>" . date('d/m/Y H:i', strtotime($row['tanggal_penjualan'])) . "</td>";
                                    echo "<td data-label='Aksi' class='text-center'>";
                                    echo "<a class='btn btn-sm btn-outline-primary' href='../../modules/sales/print_transaction.php?id=" . intval($row['id']) . "' target='_blank'>";
                                    echo "<i class='fas fa-receipt me-1'></i> Struk";
                                    echo "</a>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='7' class='text-center'>Tidak ada transaksi</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
</body>
</html>
