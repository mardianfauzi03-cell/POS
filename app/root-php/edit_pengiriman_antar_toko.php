<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'pengiriman_antar_toko'
enforceMenuAccess($conn, 'pengiriman_antar_toko');

$pengiriman_id = intval($_GET['id'] ?? 0);
if (!$pengiriman_id) {
    header("Location: pengiriman_antar_toko.php");
    exit;
}

// Get pengiriman data
$query = "SELECT * FROM pengiriman_antar_toko WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $pengiriman_id);
$stmt->execute();
$result = $stmt->get_result();
$pengiriman = $result->fetch_assoc();

if (!$pengiriman || $pengiriman['status'] !== 'Draft') {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Hanya pengiriman Draft yang dapat diedit'];
    header("Location: pengiriman_antar_toko.php");
    exit;
}

$nama_toko = 'POS Toko Beras';
$nama_toko_query = "SELECT nama_toko FROM pengaturan WHERE id = 1 LIMIT 1";
$result_toko = $conn->query($nama_toko_query);
if ($result_toko && $result_toko->num_rows > 0) {
    $row = $result_toko->fetch_assoc();
    if ($row['nama_toko']) {
        $nama_toko = $row['nama_toko'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Pengiriman - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
</head>
<body>
    <?php include 'templates/sidebar.php'; ?>

    <div class="main-content">
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4 sticky-top">
            <h3 class="h4 mb-0">✏️ Edit Pengiriman #<?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></h3>
            <div class="user-info d-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
                <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <div class="container-fluid px-4">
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
