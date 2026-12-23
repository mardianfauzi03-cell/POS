<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'purchases'
enforceMenuAccess($conn, 'purchases');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id         = (int)$_POST['id'];
    $pemasok_id = (int)$_POST['pemasok_id'];
    $produk_id  = (int)$_POST['produk_id'];
    $jumlah     = (int)$_POST['jumlah'];
    $biaya      = (float)$_POST['biaya'];

    // Validasi kepemilikan pemasok & produk milik toko aktif
    $chkPem = $conn->prepare("SELECT id FROM pemasok WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    $chkPem->bind_param('iii', $pemasok_id, $tenantId, $storeId);
    $chkPem->execute();
    if (!$chkPem->get_result()->fetch_assoc()) {
        $chkPem->close();
        die("Error: Supplier tidak valid atau bukan milik toko aktif.");
    }
    $chkPem->close();

    $chkPrd = $conn->prepare("SELECT id FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    $chkPrd->bind_param('iii', $produk_id, $tenantId, $storeId);
    $chkPrd->execute();
    if (!$chkPrd->get_result()->fetch_assoc()) {
        $chkPrd->close();
        die("Error: Produk tidak valid atau bukan milik toko aktif.");
    }
    $chkPrd->close();

    $stmt = $conn->prepare("UPDATE pembelian SET supplier_id = ?, produk_id = ?, quantity = ?, cost = ?, total_cost = (? * ?) WHERE id = ? AND tenant_id = ? AND store_id = ?");
    if ($stmt) {
        $stmt->bind_param('iiidiiiii', $pemasok_id, $produk_id, $jumlah, $biaya, $jumlah, $biaya, $id, $tenantId, $storeId);
        if ($stmt->execute()) {
            echo "<script>alert('Pembelian berhasil diupdate'); window.location='purchases.php';</script>";
        } else {
            echo "Error: Gagal mengupdate pembelian.";
        }
        $stmt->close();
    } else {
        echo "Error: " . $conn->error;
    }
}
?>