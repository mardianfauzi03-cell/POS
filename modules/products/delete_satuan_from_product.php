<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = intval($_POST['id']);
    $user_id = $_SESSION['pengguna_id'] ?? null;

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
        exit;
    }

    // Get produk_id and check if it's default
    $check = $conn->prepare("SELECT produk_id, satuan_id, is_default FROM produk_satuan WHERE id=?");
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
    $satuan_id = $row['satuan_id'];
    $is_default = $row['is_default'];

    // Get product and satuan names for logging
    $getStmt = $conn->prepare("SELECT p.nama, s.nama_satuan FROM produk p JOIN satuan s ON p.id = ? AND s.id = ? LIMIT 1");
    $getStmt->bind_param("ii", $produk_id, $satuan_id);
    $getStmt->execute();
    $getResult = $getStmt->get_result();
    $dataForLog = $getResult->fetch_assoc();
    $getStmt->close();

    // Delete
    $stmt = $conn->prepare("DELETE FROM produk_satuan WHERE id=?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        // If deleted was default, set another as default
        if ($is_default) {
            $conn->query("UPDATE produk_satuan SET is_default=1 WHERE produk_id=$produk_id LIMIT 1");
        }
        
        // Log activity
        if ($user_id && $dataForLog) {
            $desc = "Hapus satuan dari produk - " . $dataForLog['nama'] . " (" . $dataForLog['nama_satuan'] . ")";
            logActivity($conn, $user_id, $desc, "produk_satuan", $id);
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
