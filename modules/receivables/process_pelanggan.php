<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';

$action = $_POST['action'] ?? '';

if ($action === 'add') {
    $nama = trim($_POST['nama'] ?? '');
    $telepon = trim($_POST['telepon'] ?? '');
    $surel = trim($_POST['surel'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $kota = trim($_POST['kota'] ?? '');
    
    // Generate kode pelanggan: PLG + 4 digit
    // Get last kode safely
    $last_row = $conn->query("SELECT kode FROM pelanggan ORDER BY id DESC LIMIT 1");
    $last_pelanggan = $last_row ? $last_row->fetch_assoc() : null;
    $last_code = $last_pelanggan['kode'] ?? '';

    if (preg_match('/PLG(\d{4})/', $last_code, $matches)) {
        $last_number = intval($matches[1]);
        $new_number = $last_number + 1;
    } else {
        $new_number = 1;
    }

    // Ensure kode is unique (handle race or gaps)
    do {
        $candidate = 'PLG' . str_pad($new_number, 4, '0', STR_PAD_LEFT);
        $chk = $conn->prepare('SELECT COUNT(*) as cnt FROM pelanggan WHERE kode = ?');
        $chk->bind_param('s', $candidate);
        $chk->execute();
        $res = $chk->get_result();
        $exists = ($res && ($r = $res->fetch_assoc()) && $r['cnt'] > 0);
        $chk->close();
        if ($exists) $new_number++;
    } while ($exists);

    $kode = $candidate;
    
    $stmt = $conn->prepare("INSERT INTO pelanggan (kode, nama, telepon, surel, alamat, kota) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssss", $kode, $nama, $telepon, $surel, $alamat, $kota);
    
    if ($stmt->execute()) {
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Pelanggan berhasil ditambahkan dengan kode ' . $kode];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Gagal menambahkan pelanggan: ' . $conn->error];
    }
    
    $stmt->close();
    header("Location: " . ($_SERVER['HTTP_REFERER'] ?? 'piutang.php'));
    exit;
}

if ($action === 'edit') {
    $id = $_POST['id'];
    $nama = $_POST['nama'];
    $telepon = $_POST['telepon'] ?? null;
    $surel = $_POST['surel'] ?? null;
    $alamat = $_POST['alamat'] ?? null;
    $kota = $_POST['kota'] ?? null;
    $aktif = $_POST['aktif'] ?? 1;
    
    $stmt = $conn->prepare("UPDATE pelanggan SET nama = ?, telepon = ?, surel = ?, alamat = ?, kota = ?, aktif = ? WHERE id = ?");
    $stmt->bind_param("sssssii", $nama, $telepon, $surel, $alamat, $kota, $aktif, $id);
    
    if ($stmt->execute()) {
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Data pelanggan berhasil diupdate'];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Gagal mengupdate pelanggan: ' . $conn->error];
    }
    
    $stmt->close();
    header("Location: pelanggan.php");
    exit;
}
?>