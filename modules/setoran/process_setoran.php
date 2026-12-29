<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/shift_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

enforceMenuAccess($conn, 'setoran');

$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$username = $_SESSION['username'] ?? 'Kasir';

$action = $_POST['action'] ?? '';

if ($action === 'create_setoran') {
    $nominal = isset($_POST['nominal']) ? parseRupiahNominal($_POST['nominal']) : 0;
    $metode_setoran = trim($_POST['metode_setoran'] ?? 'tunai');
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($nominal <= 0) {
        echo json_encode(['success' => false, 'message' => 'Nominal setoran harus lebih besar dari 0.']);
        exit;
    }

    // Ambil shift aktif kasir jika ada
    $tenantId = requireValidTenantContext(true);
    $storeId = (int)getCurrentStoreId();
    if ($storeId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Konteks toko aktif tidak valid.']);
        exit;
    }
    $active_shift = getActiveShift($conn, $user_id);
    $shift_id = $active_shift ? (int)$active_shift['id'] : null;

    // Generate Nomor Setoran: STR-YYYYMMDD-XXXX
    $date_prefix = 'STR' . date('Ymd');
    $cntStmt = $conn->prepare("SELECT COUNT(*) as count FROM setoran_kas WHERE tenant_id = ? AND store_id = ? AND DATE(tanggal_jam) = CURDATE()");
    $count = 0;
    if ($cntStmt) {
        $cntStmt->bind_param("ii", $tenantId, $storeId);
        $cntStmt->execute();
        $r = $cntStmt->get_result()->fetch_assoc();
        $count = $r ? (int)$r['count'] : 0;
        $cntStmt->close();
    }
    $nomor_setoran = $date_prefix . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);

    // Handle Upload Bukti Lampiran jika ada (terisolasi per tenant)
    $bukti_lampiran = null;
    if (isset($_FILES['bukti']) && $_FILES['bukti']['error'] === UPLOAD_ERR_OK) {
        $allowed_exts = ['jpg', 'jpeg', 'png', 'pdf'];
        $ext = strtolower(pathinfo($_FILES['bukti']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed_exts)) {
            $relDir = getTenantUploadRelDir('receipts', $tenantId);
            $upload_dir = dirname(__DIR__, 2) . '/' . $relDir . '/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $filename = 'setoran_' . time() . '_' . uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['bukti']['tmp_name'], $upload_dir . $filename)) {
                $bukti_lampiran = $relDir . '/' . $filename;
            }
        }
    }

    $stmt = $conn->prepare("INSERT INTO setoran_kas 
        (tenant_id, store_id, nomor_setoran, shift_id, user_id, nama_kasir, tanggal_jam, nominal, metode_setoran, keterangan, bukti_lampiran, status) 
        VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, 'confirmed')");

    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Gagal menyiapkan query: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param("iisiisdsss", $tenantId, $storeId, $nomor_setoran, $shift_id, $user_id, $username, $nominal, $metode_setoran, $keterangan, $bukti_lampiran);
    if ($stmt->execute()) {
        $setoran_id = $conn->insert_id;
        $stmt->close();

        // Update shift total setoran tunai jika shift aktif ada dan metode setoran tunai
        if ($shift_id && strtolower($metode_setoran) === 'tunai') {
            $updStmt = $conn->prepare("UPDATE shift_kasir SET total_setoran_tunai = total_setoran_tunai + ?, kas_seharusnya = kas_seharusnya - ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
            if ($updStmt) {
                $updStmt->bind_param("ddiii", $nominal, $nominal, $shift_id, $tenantId, $storeId);
                $updStmt->execute();
                $updStmt->close();
            }
        }

        logActivity($conn, $user_id, 'Setoran Kas', "Setoran $nomor_setoran sebesar Rp " . number_format($nominal,0,',','.') . " (" . ($active_shift ? "Shift #" . $active_shift['shift_number'] : "Tanpa Shift") . ")");

        echo json_encode([
            'success' => true,
            'message' => 'Setoran kas berhasil disimpan.',
            'setoran_id' => $setoran_id,
            'nomor_setoran' => $nomor_setoran
        ]);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Gagal menyimpan setoran: ' . $err]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Action tidak dikenali']);

