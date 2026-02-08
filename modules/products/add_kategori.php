<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    
    if (empty($nama)) {
        echo json_encode(['success' => false, 'message' => 'Nama kategori tidak boleh kosong']);
        exit;
    }
    
    // Cek apakah kategori sudah ada
    $check = $conn->prepare("SELECT id FROM kategori WHERE nama = ?");
    $check->bind_param("s", $nama);
    $check->execute();
    $result = $check->get_result();
    
    if ($result->num_rows > 0) {
        $check->close();
        echo json_encode(['success' => false, 'message' => 'Kategori dengan nama "' . $nama . '" sudah ada']);
        exit;
    }
    $check->close();
    
    // Tambahkan kategori baru
    $stmt = $conn->prepare("INSERT INTO kategori (nama, deskripsi, is_active) VALUES (?, ?, 1)");
    $stmt->bind_param("ss", $nama, $deskripsi);
    
    if ($stmt->execute()) {
        $kategori_id = $conn->insert_id;
        $stmt->close();
        echo json_encode([
            'success' => true,
            'message' => 'Kategori berhasil ditambahkan',
            'id' => $kategori_id,
            'nama' => $nama
        ]);
    } else {
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}

$conn->close();
?>
