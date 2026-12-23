<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'pengiriman_antar_toko'
enforceMenuAccess($conn, 'pengiriman_antar_toko');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$pengiriman_id = intval($_GET['id'] ?? 0);
if (!$pengiriman_id) {
    header("Location: pengiriman_antar_toko.php");
    exit;
}

// Get pengiriman data (scoped to active tenant & store)
$query = "SELECT * FROM pengiriman_antar_toko WHERE id = ? AND tenant_id = ? AND (store_id = ? OR source_store_id = ?)";
$stmt = $conn->prepare($query);
$stmt->bind_param("iiii", $pengiriman_id, $tenantId, $storeId, $storeId);
$stmt->execute();
$result = $stmt->get_result();
$pengiriman = $result->fetch_assoc();

if (!$pengiriman || $pengiriman['status'] !== 'Draft') {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Hanya pengiriman Draft yang dapat diedit'];
    header("Location: pengiriman_antar_toko.php");
    exit;
}

$storeSettings = getStoreSettings($conn, $tenantId, $storeId);
$nama_toko = !empty($storeSettings['nama_toko']) ? $storeSettings['nama_toko'] : 'Toko';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Edit Pengiriman - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
    <link href="assets/css/modules/mobile-crud-list.css" rel="stylesheet">
</head>
<body>
    <?php include 'templates/sidebar.php'; ?>

    <div class="main-content">
        <nav class="top-navbar mb-3 sticky-top">
            <div class="top-navbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h3 class="h5 mb-0 text-truncate">✏️ Edit Pengiriman #<?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></h3>
            </div>
            <div class="top-info d-none d-md-flex align-items-center gap-2">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            </div>
        </nav>

        <div class="container-fluid px-2 px-md-4">
            <div class="alert alert-info">
                <strong>ℹ️ Info:</strong> Fitur edit untuk pengiriman Draft sedang dikembangkan. Gunakan tombol Hapus untuk menghapus dan buat pengiriman baru.
            </div>

            <a href="pengiriman_antar_toko.php" class="btn btn-secondary">← Kembali</a>
        </div>
    </div>

    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/common.js"></script>
</body>
</html>
