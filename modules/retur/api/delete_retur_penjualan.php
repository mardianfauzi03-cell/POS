<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}
require_once '../../../config/db.php';
require_once '../../../helpers/menu_access_helper.php';
require_once '../../../helpers/log_helper.php';

// Check menu access untuk retur penjualan
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'retur_penjualan', $role)) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$id = $data['id'] ?? null;
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;

if (empty($id)) {
    echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
    exit;
}

// Get retur details for logging and stok reversal
$stmt = $conn->prepare("SELECT nomor_retur, nomor_struk, total_retur, produk_id, jumlah_retur FROM retur_penjualan WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
    exit;
}

$retur = $result->fetch_assoc();
$stmt->close();

// Delete retur
$stmt = $conn->prepare("DELETE FROM retur_penjualan WHERE id = ?");
$stmt->bind_param('i', $id);

if ($stmt->execute()) {
    // CRITICAL: Reverse stok that was added when retur was created
    // Retur penjualan adds stok, so delete should subtract stok
    $jumlah_retur = (int)($retur['jumlah_retur'] ?? 0);
    $produk_id = $retur['produk_id'] ?? null;
    
    if ($jumlah_retur > 0 && !empty($produk_id)) {
        $reverse_sql = "UPDATE produk SET stok = stok - ? WHERE id = ?";
        $reverse_stmt = $conn->prepare($reverse_sql);
        if ($reverse_stmt) {
            $reverse_stmt->bind_param('is', $jumlah_retur, $produk_id);
            $reverse_stmt->execute();
            $reverse_stmt->close();
        }
    }
    
    // Log activity
    if ($user_id) {
        $desc = "Hapus retur penjualan - {$retur['nomor_retur']} dari struk {$retur['nomor_struk']} | Stok -{$jumlah_retur}";
        logActivity($conn, $user_id, $desc, "retur_penjualan", $id);
    }
    echo json_encode(['success' => true, 'message' => 'Retur berhasil dihapus']);
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal menghapus retur']);
}

$stmt->close();
?>
