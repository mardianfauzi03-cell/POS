<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'receivables'
enforceMenuAccess($conn, 'receivables');

$action = $_POST['action'] ?? '';

if ($action === 'add') {
    $pelanggan_id = $_POST['pelanggan_id'];
    $nomor_struk = $_POST['nomor_struk'] ?? null;
    $total_jumlah = $_POST['total_jumlah'];
    $tanggal_jatuh_tempo = $_POST['tanggal_jatuh_tempo'];
    $catatan = $_POST['catatan'] ?? null;
    $dibuat_oleh = $_SESSION['user_id'];
    
    // Generate nomor faktur: PIU + YYYYMMDD + 4 digit
    $today = date('Ymd');
    $last_faktur = $conn->query("SELECT nomor_faktur FROM piutang WHERE nomor_faktur LIKE 'PIU{$today}%' ORDER BY nomor_faktur DESC LIMIT 1")->fetch_assoc();
    
    if ($last_faktur) {
        $last_number = intval(substr($last_faktur['nomor_faktur'], -4));
        $new_number = str_pad($last_number + 1, 4, '0', STR_PAD_LEFT);
    } else {
        $new_number = '0001';
    }
    
    $nomor_faktur = "PIU{$today}{$new_number}";
    
    $stmt = $conn->prepare("INSERT INTO piutang (nomor_faktur, pelanggan_id, nomor_struk, total_jumlah, jumlah_dibayar, sisa_jumlah, tanggal_jatuh_tempo, status, catatan, dibuat_oleh) VALUES (?, ?, ?, ?, 0, ?, ?, 'unpaid', ?, ?)");
    $stmt->bind_param("sisddssi", $nomor_faktur, $pelanggan_id, $nomor_struk, $total_jumlah, $total_jumlah, $tanggal_jatuh_tempo, $catatan, $dibuat_oleh);
    
    if ($stmt->execute()) {
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Piutang berhasil ditambahkan dengan nomor ' . $nomor_faktur];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Gagal menambahkan piutang: ' . $conn->error];
    }
    
    $stmt->close();
}

header("Location: piutang.php");
exit;
?>