<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}
require_once '../../../config/db.php';
require_once '../../../helpers/menu_access_helper.php';

header('Content-Type: application/json');

// Check menu access untuk retur penjualan
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'retur_penjualan', $role)) {
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
}

$id = $_GET['id'] ?? null;

if (empty($id)) {
    echo json_encode(['error' => 'ID tidak valid']);
    exit;
}

$stmt = $conn->prepare("SELECT 
                            p.id, 
                            p.nomor_struk, 
                            pd.nama as nama_produk, 
                            pd.harga_jual, 
                            p.satuan_digunakan,
                            p.jumlah
                        FROM penjualan p 
                        LEFT JOIN produk pd ON p.produk_id = pd.id 
                        WHERE p.id = ? 
                        LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $data = $result->fetch_assoc();
    echo json_encode($data);
} else {
    echo json_encode(['error' => 'Data tidak ditemukan']);
}

$stmt->close();
?>
