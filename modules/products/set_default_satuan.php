<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

header('Content-Type: application/json');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = intval($_POST['id']);

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
        exit;
    }

    // Get produk_id
    $check = $conn->prepare("SELECT produk_id FROM produk_satuan WHERE id=? AND tenant_id=? AND store_id=?");
    $check->bind_param("iii", $id, $tenantId, $storeId);
    $check->execute();
    $result = $check->get_result();
    $row = $result->fetch_assoc();
    $check->close();

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
        exit;
    }

    $produk_id = $row['produk_id'];

    // Reset all defaults for this product
    $stmt = $conn->prepare("UPDATE produk_satuan SET is_default=0 WHERE produk_id=? AND tenant_id=? AND store_id=?");
    $stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
    $stmt->execute();
    $stmt->close();

    // Set this one as default
    $stmt2 = $conn->prepare("UPDATE produk_satuan SET is_default=1 WHERE id=? AND tenant_id=? AND store_id=?");
    $stmt2->bind_param("iii", $id, $tenantId, $storeId);
    
    if ($stmt2->execute()) {
        echo json_encode(['success' => true, 'message' => 'Default berhasil diubah']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $stmt2->error]);
    }
    $stmt2->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}

$conn->close();
?>
