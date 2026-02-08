<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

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
        $sql = "INSERT INTO pemasok (nama, kontak, alamat, aktif) VALUES (?, ?, ?, 1)";
    } else {
        $sql = "INSERT INTO pemasok (nama, kontak, alamat) VALUES (?, ?, ?)";
    }
    
    $stmt = $conn->prepare($sql);
    
    if ($hasAktifColumn) {
        $stmt->bind_param('sss', $nama, $kontak, $alamat);
    } else {
        $stmt->bind_param('sss', $nama, $kontak, $alamat);
    }
    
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
