<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$nama_pelanggan = isset($_POST['nama']) ? trim($_POST['nama']) : '';

if (empty($nama_pelanggan) || strlen($nama_pelanggan) < 3) {
    echo json_encode(['success' => false, 'message' => 'Nama pelanggan minimal 3 karakter']);
    exit;
}

// Cek apakah customer sudah ada
$check_query = "SELECT id FROM pelanggan WHERE LOWER(nama) = LOWER(?) AND aktif = 1";
$stmt = $conn->prepare($check_query);
$stmt->bind_param('s', $nama_pelanggan);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo json_encode(['success' => true, 'message' => 'Customer sudah ada', 'id' => $row['id']]);
    $stmt->close();
    exit;
}

// Insert customer baru
$insert_query = "INSERT INTO pelanggan (nama, aktif) VALUES (?, 1)";
$stmt = $conn->prepare($insert_query);
$stmt->bind_param('s', $nama_pelanggan);

if ($stmt->execute()) {
    $customer_id = $stmt->insert_id;
    echo json_encode(['success' => true, 'message' => 'Customer berhasil dibuat', 'id' => $customer_id]);
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal membuat customer: ' . $conn->error]);
}

$stmt->close();
$conn->close();
?>
