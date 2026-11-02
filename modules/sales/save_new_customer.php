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
$check_query = "SELECT p.id, p.nama, p.level_id, COALESCE(lp.nama, 'Eceran') as nama_level, COALESCE(lp.kode, 'ECERAN') as kode_level 
                FROM pelanggan p 
                LEFT JOIN level_pelanggan lp ON p.level_id = lp.id
                WHERE LOWER(p.nama) = LOWER(?) AND (p.aktif = 1 OR p.aktif IS NULL)";
$stmt = $conn->prepare($check_query);
$stmt->bind_param('s', $nama_pelanggan);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo json_encode([
        'success' => true,
        'message' => 'Customer sudah ada',
        'id' => $row['id'],
        'level_id' => $row['level_id'],
        'nama_level' => $row['nama_level'],
        'kode_level' => $row['kode_level']
    ]);
    $stmt->close();
    exit;
}
$stmt->close();

// Ambil default level untuk pelanggan baru
$level_id = intval($_POST['level_id'] ?? 0);
if ($level_id <= 0) {
    $defLvlRes = $conn->query("SELECT id, nama, kode FROM level_pelanggan WHERE is_default_baru = 1 LIMIT 1");
    if ($defLvlRes && $defLvlRes->num_rows > 0) {
        $defLvl = $defLvlRes->fetch_assoc();
        $level_id = (int)$defLvl['id'];
        $level_nama = $defLvl['nama'];
        $level_kode = $defLvl['kode'];
    } else {
        $level_id = 1;
        $level_nama = 'Eceran';
        $level_kode = 'ECERAN';
    }
} else {
    $lvlStmt = $conn->prepare("SELECT nama, kode FROM level_pelanggan WHERE id = ?");
    $lvlStmt->bind_param("i", $level_id);
    $lvlStmt->execute();
    $lvlInfo = $lvlStmt->get_result()->fetch_assoc();
    $lvlStmt->close();
    $level_nama = $lvlInfo['nama'] ?? 'Eceran';
    $level_kode = $lvlInfo['kode'] ?? 'ECERAN';
}

// Insert customer baru dengan level
$insert_query = "INSERT INTO pelanggan (nama, level_id, aktif) VALUES (?, ?, 1)";
$stmt = $conn->prepare($insert_query);
$stmt->bind_param('si', $nama_pelanggan, $level_id);

if ($stmt->execute()) {
    $customer_id = $stmt->insert_id;
    echo json_encode([
        'success' => true,
        'message' => 'Customer berhasil dibuat',
        'id' => $customer_id,
        'level_id' => $level_id,
        'nama_level' => $level_nama,
        'kode_level' => $level_kode
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal membuat customer: ' . $conn->error]);
}

$stmt->close();
$conn->close();
?>
