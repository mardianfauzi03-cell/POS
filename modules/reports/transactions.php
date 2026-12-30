<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header('Location: ../../auth/login.php'); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/report_mobile_helper.php';
require_once __DIR__ . '/../../helpers/cancel_transaction_helper.php';
ensureCancelTransactionSchema($conn);

// Enforce menu access - izinkan user jika memiliki akses ke menu 'transaction_detail_report'
enforceMenuAccess($conn, 'transaction_detail_report'); 

require_once __DIR__ . '/../../helpers/store_helper.php';
$settings = getStoreSettings($conn);
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Riwayat Transaksi - <?php echo htmlspecialchars($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=2.0" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/mobile-report-list.css?v=<?php echo time(); ?>" rel="stylesheet">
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
            <?php
            $sql = "SELECT pj.id, pj.nomor_struk, COALESCE(pj.status, 'completed') AS sale_status, p.nama, pj.jumlah, pj.total, pg.nama_lengkap, pj.tanggal_penjualan 
                    FROM penjualan pj 
                    LEFT JOIN produk p ON pj.produk_id = p.id AND p.tenant_id = pj.tenant_id
                    LEFT JOIN pengguna pg ON pj.kasir_id = pg.id AND pg.tenant_id = pj.tenant_id
                    WHERE pj.tenant_id = $repTid AND pj.store_id = $repSid AND COALESCE(pj.status, 'completed') != 'cancelled'
                    ORDER BY pj.tanggal_penjualan DESC";
            $result = $conn->query($sql);
            $trx_rows = [];
            $mobile_trx_items = [];

            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $trx_rows[] = $row;
                    $prod_name = $row['nama'] ?? '-';
                    $kasir_name = $row['nama_lengkap'] ?? '-';
                    $tgl_short = date('d/m H:i', strtotime($row['tanggal_penjualan']));
                    $qty_fmt = formatReportQty($row['jumlah']);
                    $mobile_trx_items[] = [
                        'avatar' => getReportInitials($prod_name, 'TX'),
                        'title' => $prod_name,
                        'badge' => $tgl_short . ' • #' . $row['nomor_struk'] . ' • ' . $kasir_name,
                        'rightTop' => $qty_fmt . ' item',
                        'rightBottom' => 'Rp ' . number_format($row['total'], 0, ',', '.'),
                        'search' => $prod_name . ' ' . $row['nomor_struk'] . ' ' . $kasir_name,
                        'filter' => 'all',
                        'detail' => [
                            'avatar' => getReportInitials($prod_name, 'TX'),
                            'title' => $prod_name,
                            'statusLabel' => '#' . $row['nomor_struk'],
                            'statusClass' => 'status-info',
                            'subtitle' => 'Kasir: ' . $kasir_name,
                            'highlights' => [
                                ['label' => 'Jumlah', 'value' => $qty_fmt . ' item', 'bgClass' => 'bg-stock', 'valClass' => 'text-success'],
                                ['label' => 'Total', 'value' => 'Rp ' . number_format($row['total'], 0, ',', '.'), 'bgClass' => 'bg-price', 'valClass' => 'text-primary']
                            ],
                            'sections' => [[
                                'title' => 'Detail Transaksi',
                                'icon' => 'fas fa-receipt text-primary',
                                'fields' => [
                                    ['label' => 'Nomor Struk', 'value' => $row['nomor_struk']],
                                    ['label' => 'Tanggal', 'value' => date('d/m/Y H:i', strtotime($row['tanggal_penjualan']))],
                                    ['label' => 'Kasir', 'value' => $kasir_name, 'fullWidth' => true]
                                ]
                            ]],
                            'action' => [
                                'label' => 'Lihat / Cetak Struk',
                                'icon' => 'fa-receipt',
                                'type' => 'link',
                                'href' => '../../modules/sales/print_transaction.php?id=' . intval($row['id']),
                                'target' => '_blank'
                            ]
                        ]
                    ];
                }
            }

            renderMobileReportList([
                'id' => 'transactionsHistory',
                'searchPlaceholder' => 'Cari no. struk, produk, atau kasir...',
                'items' => $mobile_trx_items,
                'emptyTitle' => 'Tidak ada transaksi',
                'emptyText' => 'Belum ada riwayat transaksi penjualan.'
            ]);
            ?>

            <div class="card desktop-report-table hide-in-mobile">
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
                            if (!empty($trx_rows)) {
                                foreach ($trx_rows as $row) {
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

    <?php include dirname(__DIR__, 2) . '/templates/mobile_report_detail_modal.php'; ?>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/reports/mobile-report-list.js?v=<?php echo time(); ?>"></script>
</body>
</html>
