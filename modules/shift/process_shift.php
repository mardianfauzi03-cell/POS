<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';
require_once __DIR__ . '/../../helpers/shift_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

enforceMenuAccess($conn, 'shift');
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$user_id = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
$username = $_SESSION['username'] ?? 'Kasir';
$role = strtolower($_SESSION['role'] ?? 'user');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'open_shift') {
    $modal_awal = isset($_POST['modal_awal']) ? floatval($_POST['modal_awal']) : 0;
    $catatan = trim($_POST['catatan'] ?? '');

    $result = openShift($conn, $user_id, $username, $modal_awal, $catatan);
    echo json_encode($result);
    exit;
}

if ($action === 'get_summary') {
    $shift_id = isset($_GET['shift_id']) ? intval($_GET['shift_id']) : 0;
    if ($shift_id <= 0) {
        $active = getActiveShift($conn, $user_id);
        $shift_id = $active ? (int)$active['id'] : 0;
    }

    if ($shift_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Shift tidak ditemukan']);
        exit;
    }

    $summary = calculateShiftSummary($conn, $shift_id);
    if (!$summary) {
        echo json_encode(['success' => false, 'message' => 'Data shift tidak ditemukan']);
        exit;
    }
    if ($role !== 'admin' && (int)($summary['shift']['user_id'] ?? 0) !== $user_id) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak: Anda tidak berhak melihat shift kasir lain.']);
        exit;
    }

    echo json_encode(['success' => true, 'data' => $summary]);
    exit;
}

if ($action === 'close_shift') {
    $shift_id = isset($_POST['shift_id']) ? intval($_POST['shift_id']) : 0;
    if ($shift_id <= 0) {
        $active = getActiveShift($conn, $user_id);
        $shift_id = $active ? (int)$active['id'] : 0;
    }

    if ($shift_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Tidak ada shift aktif untuk ditutup']);
        exit;
    }

    if ($role !== 'admin') {
        $chkOwn = $conn->prepare("SELECT user_id FROM shift_kasir WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        $chkOwn->bind_param("iii", $shift_id, $tenantId, $storeId);
        $chkOwn->execute();
        $ownRow = $chkOwn->get_result()->fetch_assoc();
        $chkOwn->close();
        if (!$ownRow || (int)$ownRow['user_id'] !== $user_id) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak: Anda tidak berhak menutup shift kasir lain.']);
            exit;
        }
    }

    $kas_aktual = isset($_POST['kas_aktual']) ? floatval($_POST['kas_aktual']) : 0;
    $catatan = trim($_POST['catatan'] ?? '');

    $result = closeShift($conn, $shift_id, $kas_aktual, $catatan);
    echo json_encode($result);
    exit;
}

if ($action === 'correct_shift') {
    // Hanya admin yang boleh koreksi shift
    if ($role !== 'admin') {
        echo json_encode(['success' => false, 'message' => 'Hanya Admin yang berhak melakukan koreksi shift.']);
        exit;
    }

    $shift_id = intval($_POST['shift_id'] ?? 0);
    $alasan_koreksi = trim($_POST['alasan_koreksi'] ?? '');
    $kas_aktual_baru = isset($_POST['kas_aktual']) ? floatval($_POST['kas_aktual']) : null;

    if ($shift_id <= 0 || empty($alasan_koreksi) || $kas_aktual_baru === null) {
        echo json_encode(['success' => false, 'message' => 'ID Shift, Alasan Koreksi, dan Kas Aktual Baru wajib diisi.']);
        exit;
    }

    require_once __DIR__ . '/../../helpers/tenant_helper.php';
    $tenantId = requireValidTenantContext(true);
    $storeId = getCurrentStoreId();

    // Ambil data shift lama (scoped to active store)
    $stmt = $conn->prepare("SELECT * FROM shift_kasir WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmt->bind_param("iii", $shift_id, $tenantId, $storeId);
    $stmt->execute();
    $shift = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$shift) {
        echo json_encode(['success' => false, 'message' => 'Shift tidak ditemukan']);
        exit;
    }

    $kas_seharusnya = (float)$shift['kas_seharusnya'];
    $selisih_baru = $kas_aktual_baru - $kas_seharusnya;
    $catatan_update = $shift['catatan'] . " | [Koreksi Admin " . date('Y-m-d H:i') . " oleh $username]: " . $alasan_koreksi . " (Uang fisik: " . number_format($shift['kas_aktual'],0,',','.') . " -> " . number_format($kas_aktual_baru,0,',','.') . ")";

    $upd = $conn->prepare("UPDATE shift_kasir SET kas_aktual = ?, selisih = ?, catatan = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $upd->bind_param("ddsiii", $kas_aktual_baru, $selisih_baru, $catatan_update, $shift_id, $tenantId, $storeId);
    if ($upd->execute()) {
        $upd->close();
        logActivity($conn, $user_id, 'Koreksi Shift', "Admin $username mengoreksi Shift #" . $shift['shift_number'] . ": $alasan_koreksi");
        echo json_encode(['success' => true, 'message' => 'Koreksi shift berhasil disimpan dan dicatat pada log aktivitas.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal mengupdate shift: ' . $conn->error]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Action tidak dikenali']);

