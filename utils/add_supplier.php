<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/menu_access_helper.php';
require_once __DIR__ . '/../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

// Enforce menu access untuk suppliers
ensureUserMenuAccessTable($conn);
$allowedMap = getUserAllowedMenuMap($conn, (int)($_SESSION['user_id'] ?? 0), strtolower((string)($_SESSION['role'] ?? '')));
if (!canUserAccessMenu($allowedMap, 'suppliers', strtolower((string)($_SESSION['role'] ?? '')))) {
    echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
    $kontak = isset($_POST['kontak']) ? trim($_POST['kontak']) : '';
    $alamat = isset($_POST['alamat']) ? trim($_POST['alamat']) : '';
    
    if (empty($nama)) {
        echo json_encode(['success' => false, 'message' => 'Nama supplier harus diisi']);
        exit;
    }
    
    // Check if aktif column exists
    $colCheck = $conn->query("SHOW COLUMNS FROM pemasok LIKE 'aktif'");
    $hasAktifColumn = ($colCheck && $colCheck->num_rows > 0);
    
    // Prepare SQL
    if ($hasAktifColumn) {
        $sql = "INSERT INTO pemasok (tenant_id, store_id, nama, kontak, alamat, aktif) VALUES (?, ?, ?, ?, ?, 1)";
    } else {
        $sql = "INSERT INTO pemasok (tenant_id, store_id, nama, kontak, alamat) VALUES (?, ?, ?, ?, ?)";
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iisss', $tenantId, $storeId, $nama, $kontak, $alamat);
    
    if ($stmt->execute()) {
        $supplier_id = $conn->insert_id;
        echo json_encode([
            'success' => true,
            'message' => 'Supplier berhasil ditambahkan',
            'id' => $supplier_id,
            'nama' => $nama
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Gagal menyimpan supplier: ' . $conn->error
        ]);
    }
    
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}

$conn->close();
?>
