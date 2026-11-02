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

$piutang_id = $_POST['piutang_id'];
$jumlah_pembayaran = $_POST['jumlah_pembayaran'];
$metode_pembayaran = $_POST['metode_pembayaran'];
$catatan = $_POST['catatan'] ?? null;
$dibuat_oleh = $_SESSION['user_id'];

// Get current piutang data
$piutang = $conn->query("SELECT * FROM piutang WHERE id = $piutang_id")->fetch_assoc();

if (!$piutang) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Piutang tidak ditemukan'];
    header("Location: piutang.php");
    exit;
}

if ($jumlah_pembayaran > $piutang['sisa_jumlah']) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Jumlah pembayaran melebihi sisa piutang'];
    header("Location: piutang.php");
    exit;
}

// Start transaction
$conn->begin_transaction();

try {
    // Insert pembayaran
    $stmt = $conn->prepare("INSERT INTO pembayaran_piutang (piutang_id, jumlah_pembayaran, metode_pembayaran, catatan, dibuat_oleh) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("idssi", $piutang_id, $jumlah_pembayaran, $metode_pembayaran, $catatan, $dibuat_oleh);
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
    
    $stmt = $conn->prepare("UPDATE piutang SET jumlah_dibayar = ?, sisa_jumlah = ?, status = ? WHERE id = ?");
    $stmt->bind_param("ddsi", $jumlah_dibayar_baru, $sisa_jumlah_baru, $status, $piutang_id);
    $stmt->execute();
    $stmt->close();
    
    $conn->commit();
    $_SESSION['alert'] = ['type' => 'success', 'message' => 'Pembayaran berhasil diproses'];
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Gagal memproses pembayaran: ' . $e->getMessage()];
}

header("Location: piutang.php");
exit;
?>