<?php
// Handle adding new satuan unit
header('Content-Type: application/json');
session_start();

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Tidak terautentikasi']);
    exit;
}

// Include database connection
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

// Check if request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get and validate input
$nama_satuan = isset($_POST['nama_satuan']) ? trim($_POST['nama_satuan']) : '';
$deskripsi = isset($_POST['deskripsi']) ? trim($_POST['deskripsi']) : '';
$konversi = isset($_POST['konversi']) ? floatval($_POST['konversi']) : 1.0;

// Validation
if (empty($nama_satuan)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nama satuan tidak boleh kosong']);
    exit;
}

if ($konversi <= 0) {
    $konversi = 1.0; // Default value if not provided or invalid
}

// Check if satuan already exists in active store
$check_query = "SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?)";
$stmt = $conn->prepare($check_query);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit;
}

$stmt->bind_param('iis', $tenantId, $storeId, $nama_satuan);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Satuan "' . htmlspecialchars($nama_satuan) . '" sudah ada']);
    $stmt->close();
    exit;
}

$stmt->close();

// Insert new satuan
$insert_query = "INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, deskripsi, is_active) VALUES (?, ?, ?, ?, ?, 1)";
$insert_stmt = $conn->prepare($insert_query);

if (!$insert_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit;
}

$insert_stmt->bind_param('iisds', $tenantId, $storeId, $nama_satuan, $konversi, $deskripsi);

if ($insert_stmt->execute()) {
    echo json_encode([
        'success' => true,
        'message' => 'Satuan berhasil ditambahkan',
        'id' => $insert_stmt->insert_id,
        'nama_satuan' => $nama_satuan
    ]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal menambahkan satuan: ' . $insert_stmt->error]);
}

$insert_stmt->close();
$conn->close();
?>

