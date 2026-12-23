<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'receivables'
enforceMenuAccess($conn, 'receivables');
$tenantId = (int)requireValidTenantContext(false);
$storeId = (int)getCurrentStoreId();

$action = $_POST['action'] ?? '';

if ($action === 'add') {
    $pelanggan_id = intval($_POST['pelanggan_id'] ?? 0);
    $nomor_struk = $_POST['nomor_struk'] ?? null;
    $total_jumlah = floatval($_POST['total_jumlah'] ?? 0);
    $tanggal_jatuh_tempo = $_POST['tanggal_jatuh_tempo'];
    $catatan = $_POST['catatan'] ?? null;
    $dibuat_oleh = $_SESSION['user_id'];

    // Validasi kepemilikan pelanggan milik toko aktif
    $chkPel = $conn->prepare("SELECT id FROM pelanggan WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    $chkPel->bind_param("iii", $pelanggan_id, $tenantId, $storeId);
    $chkPel->execute();
    $pelOk = $chkPel->get_result()->fetch_assoc();
    $chkPel->close();
    if (!$pelOk) {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Pelanggan tidak valid atau bukan milik toko aktif.'];
        header("Location: piutang.php");
        exit;
    }
    
    // Generate nomor faktur: PIU + YYYYMMDD + 4 digit per toko
    $today = date('Ymd');
    $lfStmt = $conn->prepare("SELECT nomor_faktur FROM piutang WHERE tenant_id = ? AND store_id = ? AND nomor_faktur LIKE CONCAT('PIU', ?, '%') ORDER BY nomor_faktur DESC LIMIT 1");
    $lfStmt->bind_param("iis", $tenantId, $storeId, $today);
    $lfStmt->execute();
    $last_faktur = $lfStmt->get_result()->fetch_assoc();
    $lfStmt->close();
    
    if ($last_faktur) {
        $last_number = intval(substr($last_faktur['nomor_faktur'], -4));
        $new_number = str_pad($last_number + 1, 4, '0', STR_PAD_LEFT);
    } else {
        $new_number = '0001';
    }
    
    $nomor_faktur = "PIU{$today}{$new_number}";
    
    $stmt = $conn->prepare("INSERT INTO piutang (tenant_id, store_id, nomor_faktur, pelanggan_id, nomor_struk, total_jumlah, jumlah_dibayar, sisa_jumlah, tanggal_jatuh_tempo, status, catatan, dibuat_oleh) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, 'unpaid', ?, ?)");
    $stmt->bind_param("iisisddssi", $tenantId, $storeId, $nomor_faktur, $pelanggan_id, $nomor_struk, $total_jumlah, $total_jumlah, $tanggal_jatuh_tempo, $catatan, $dibuat_oleh);
    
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