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

$piutang_id = intval($_POST['piutang_id'] ?? 0);
$jumlah_pembayaran = floatval($_POST['jumlah_pembayaran'] ?? 0);
$metode_pembayaran = trim((string)($_POST['metode_pembayaran'] ?? 'cash'));
$catatan = $_POST['catatan'] ?? null;
$dibuat_oleh = $_SESSION['user_id'] ?? null;
$redirect_target = (($_POST['redirect_to'] ?? '') === 'detail' && $piutang_id > 0)
    ? ("detail_piutang.php?id=" . $piutang_id)
    : "piutang.php";

if ($piutang_id <= 0 || $jumlah_pembayaran <= 0) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Data pembayaran tidak valid'];
    header("Location: " . $redirect_target);
    exit;
}

$tenantId = requireValidTenantContext(false);
$storeId = (int)getCurrentStoreId();
if ($storeId <= 0) {
    die('Konteks toko aktif tidak valid.');
}

// Get current piutang data with prepared statement (scoped to tenant & store)
$piutang = null;
$stmtGet = $conn->prepare("SELECT * FROM piutang WHERE id = ? AND tenant_id = ? AND store_id = ?");
if ($stmtGet) {
    $stmtGet->bind_param("iii", $piutang_id, $tenantId, $storeId);
    $stmtGet->execute();
    $resGet = $stmtGet->get_result();
    $piutang = $resGet ? $resGet->fetch_assoc() : null;
    $stmtGet->close();
}

if (!$piutang) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Piutang tidak ditemukan'];
    header("Location: piutang.php");
    exit;
}

if ($jumlah_pembayaran > floatval($piutang['sisa_jumlah'])) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Jumlah pembayaran melebihi sisa piutang'];
    header("Location: " . $redirect_target);
    exit;
}

// Start transaction
$conn->begin_transaction();

try {
    // Insert pembayaran
    $stmt = $conn->prepare("INSERT INTO pembayaran_piutang (tenant_id, store_id, piutang_id, jumlah_pembayaran, metode_pembayaran, catatan, dibuat_oleh) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iiidssi", $tenantId, $storeId, $piutang_id, $jumlah_pembayaran, $metode_pembayaran, $catatan, $dibuat_oleh);
    $stmt->execute();
    $stmt->close();
    
    // Update piutang
    $jumlah_dibayar_baru = $piutang['jumlah_dibayar'] + $jumlah_pembayaran;
    $sisa_jumlah_baru = $piutang['total_jumlah'] - $jumlah_dibayar_baru;
    
    // Determine status
    if ($sisa_jumlah_baru <= 0) {
        $status = 'paid';
    } elseif ($jumlah_dibayar_baru > 0) {
        $status = 'partial';
    } else {
        $status = 'unpaid';
    }
    
    $stmt = $conn->prepare("UPDATE piutang SET jumlah_dibayar = ?, sisa_jumlah = ?, status = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmt->bind_param("ddsiii", $jumlah_dibayar_baru, $sisa_jumlah_baru, $status, $piutang_id, $tenantId, $storeId);
    $stmt->execute();
    $stmt->close();
    
    $conn->commit();
    $_SESSION['alert'] = ['type' => 'success', 'message' => 'Pembayaran berhasil diproses'];
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Gagal memproses pembayaran: ' . $e->getMessage()];
}

header("Location: " . $redirect_target);
exit;
?>