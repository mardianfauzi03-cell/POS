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
require '../../db.php';

// Check if request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Ensure satuan table has kode_barcode column if needed
$check_col = $conn->query("SHOW COLUMNS FROM satuan LIKE 'kode_barcode'");
if (!$check_col || $check_col->num_rows === 0) {
    // Column doesn't exist, add it (optional barcode field)
    $conn->query("ALTER TABLE satuan ADD COLUMN kode_barcode VARCHAR(100) UNIQUE NULL AFTER nama_satuan");
}

// Get and validate input
$nama_satuan = isset($_POST['nama_satuan']) ? trim($_POST['nama_satuan']) : '';
$kode_barcode = isset($_POST['kode_barcode']) ? trim($_POST['kode_barcode']) : '';

// Validation
if (empty($nama_satuan)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nama satuan tidak boleh kosong']);
    exit;
}

// Check if satuan already exists
$check_query = "SELECT id FROM satuan WHERE LOWER(nama_satuan) = LOWER(?)";
$stmt = $conn->prepare($check_query);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit;
}

$stmt->bind_param('s', $nama_satuan);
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
$insert_query = "INSERT INTO satuan (nama_satuan, kode_barcode, created_at) VALUES (?, ?, NOW())";
$insert_stmt = $conn->prepare($insert_query);

if (!$insert_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit;
}

$insert_stmt->bind_param('ss', $nama_satuan, $kode_barcode);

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

