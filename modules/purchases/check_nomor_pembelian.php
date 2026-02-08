<?php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/db.php';

// Check if logged in
if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'exists' => false]);
    exit;
}

$no_sj = trim($_GET['no_sj'] ?? '');

if (empty($no_sj)) {
    echo json_encode(['success' => true, 'exists' => false]);
    exit;
}

try {
    $stmt = $conn->prepare("SELECT id FROM pembelian WHERE nomor_pembelian = ? LIMIT 1");
    if (!$stmt) {
        throw new Exception('Database error');
    }
    
    $stmt->bind_param('s', $no_sj);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $exists = $result->num_rows > 0;
    
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'exists' => $exists,
        'message' => $exists ? 'Nomor pembelian sudah ada di database' : 'Nomor pembelian tersedia'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'exists' => false,
        'message' => $e->getMessage()
    ]);
}
?>
