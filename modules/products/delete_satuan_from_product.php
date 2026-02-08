<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = intval($_POST['id']);

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
        exit;
    }

    // Get produk_id and check if it's default
    $check = $conn->prepare("SELECT produk_id, is_default FROM produk_satuan WHERE id=?");
    $check->bind_param("i", $id);
    $check->execute();
    $result = $check->get_result();
    $row = $result->fetch_assoc();
    $check->close();

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
        exit;
    }

    $produk_id = $row['produk_id'];
    $is_default = $row['is_default'];

    // Delete
    $stmt = $conn->prepare("DELETE FROM produk_satuan WHERE id=?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        // If deleted was default, set another as default
        if ($is_default) {
            $conn->query("UPDATE produk_satuan SET is_default=1 WHERE produk_id=$produk_id LIMIT 1");
        }
        echo json_encode(['success' => true, 'message' => 'Satuan berhasil dihapus']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $stmt->error]);
    }
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}

$conn->close();
?>
