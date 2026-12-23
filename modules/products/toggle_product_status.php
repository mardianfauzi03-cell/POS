<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

enforceMenuAccess($conn, 'products');

$id = isset($_POST['id']) ? (int)$_POST['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
$status = isset($_POST['status']) ? (int)$_POST['status'] : (isset($_GET['status']) ? (int)$_GET['status'] : -1);

if ($id <= 0 || ($status !== 0 && $status !== 1)) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Parameter status produk tidak valid.'];
    header('Location: products.php');
    exit;
}

try {
    $colActive = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
    if (!$colActive || $colActive->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER stok");
    }

    $tenantId = requireValidTenantContext(false);
    $storeId = getCurrentStoreId();

    $getStmt = $conn->prepare('SELECT id, kode, nama, is_active FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1');
    if (!$getStmt) {
        throw new Exception('Gagal menyiapkan query produk: ' . $conn->error);
    }

    $getStmt->bind_param('iii', $id, $tenantId, $storeId);
    $getStmt->execute();
    $result = $getStmt->get_result();

    if (!$result || $result->num_rows === 0) {
        $getStmt->close();
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Produk tidak ditemukan.'];
        header('Location: products.php');
        exit;
    }

    $produk = $result->fetch_assoc();
    $getStmt->close();

    if ((int)$produk['is_active'] === $status) {
        $_SESSION['alert'] = ['type' => 'info', 'message' => 'Status produk sudah sesuai.'];
        header('Location: products.php');
        exit;
    }

    $updateStmt = $conn->prepare('UPDATE produk SET is_active = ? WHERE id = ? AND tenant_id = ? AND store_id = ?');
    if (!$updateStmt) {
        throw new Exception('Gagal menyiapkan update status: ' . $conn->error);
    }

    $updateStmt->bind_param('iiii', $status, $id, $tenantId, $storeId);
    if (!$updateStmt->execute()) {
        $updateStmt->close();
        throw new Exception('Gagal menyimpan status produk: ' . $updateStmt->error);
    }
    $updateStmt->close();

    $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
    if ($user_id) {
        $aksi = $status === 1 ? 'Aktifkan' : 'Nonaktifkan';
        logProduct($conn, (int)$user_id, $aksi, $produk['kode'] ?? '-', $produk['nama'] ?? '-', $id);
    }

    $pesan = $status === 1
        ? 'Produk berhasil diaktifkan dan akan tampil di transaksi serta laporan stok.'
        : 'Produk berhasil dinonaktifkan dan disembunyikan dari transaksi serta laporan stok.';

    $_SESSION['alert'] = ['type' => 'success', 'message' => $pesan];
} catch (Exception $e) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => $e->getMessage()];
}

header('Location: products.php');
exit;
