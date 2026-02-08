<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

ini_set('display_errors', 0);
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
ob_start();

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    if (ob_get_length()) { ob_clean(); }
    echo json_encode(['success' => false, 'products' => []]);
    exit;
}

$query = isset($_GET['q']) ? trim($_GET['q']) : '';

if (empty($query)) {
    // Return all products if no query
    $sql = "SELECT id, nama, kode, stok, satuan_default FROM produk ORDER BY nama LIMIT 20";
    $stmt = $conn->prepare($sql);
} else {
    // Search products by name or code
    $search = "%$query%";
    $sql = "SELECT id, nama, kode, stok, satuan_default FROM produk 
            WHERE (nama LIKE ? OR kode LIKE ?)
            ORDER BY nama LIMIT 20";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $search, $search);
}

$stmt->execute();
$result = $stmt->get_result();
$products = [];

while ($row = $result->fetch_assoc()) {
    $products[] = [
        'id' => intval($row['id']),
        'nama' => htmlspecialchars($row['nama']),
        'kode' => htmlspecialchars($row['kode'] ?? '-'),
        'stok' => intval($row['stok'] ?? 0),
        'satuan_default' => htmlspecialchars($row['satuan_default'] ?? 'pcs')
    ];
}

echo json_encode([
    'success' => true,
    'products' => $products
]);

$stmt->close();
$conn->close();
?>
