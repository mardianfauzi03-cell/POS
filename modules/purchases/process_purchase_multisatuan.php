<?php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Check menu access untuk purchases
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'purchases', $role)) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true);

$produk_id = (int)($payload['produk_id'] ?? 0);
$nama_satuan = trim($payload['nama_satuan'] ?? '');
$konversi = isset($payload['konversi']) ? (float)$payload['konversi'] : 0;
$berat_kg = isset($payload['berat_kg']) ? (float)$payload['berat_kg'] : 0;
$harga_jual = isset($payload['harga_jual']) ? (float)$payload['harga_jual'] : 0;
$make_default = !empty($payload['make_default']);

if ($produk_id <= 0 || $nama_satuan === '' || $konversi <= 0 || $berat_kg <= 0 || $harga_jual <= 0) {
    echo json_encode(['success' => false, 'message' => 'Data tidak lengkap atau tidak valid']);
    exit;
}

try {
    $tenantId = requireValidTenantContext(true);
    $storeId = getCurrentStoreId();
    if (!verifyRecordOwnership($conn, 'produk', $produk_id, true)) {
        throw new Exception('Produk tidak ditemukan atau bukan milik toko aktif');
    }
    $conn->begin_transaction();

    // Cari atau buat satuan baru di toko aktif (jangan ubah konversi master satuan yang sudah dipakai produk lain)
    $stmt = $conn->prepare('SELECT id, konversi FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?) LIMIT 1');
    if (!$stmt) {
        throw new Exception('Gagal prepare satuan: ' . $conn->error);
    }
    $stmt->bind_param('iis', $tenantId, $storeId, $nama_satuan);
    $stmt->execute();
    $result = $stmt->get_result();

    $konv_override = null;
    if ($row = $result->fetch_assoc()) {
        $satuan_id = (int)$row['id'];
        $master_konv = (float)($row['konversi'] ?? 1);
        $stmt->close();
        $upd = $conn->prepare('UPDATE satuan SET is_active = 1 WHERE id = ? AND tenant_id = ? AND store_id = ?');
        if ($upd) {
            $upd->bind_param('iii', $satuan_id, $tenantId, $storeId);
            $upd->execute();
            $upd->close();
        }
        if (abs($master_konv - (float)$konversi) > 0.0001) {
            $konv_override = (float)$konversi;
        }
    } else {
        $stmt->close();
        $ins = $conn->prepare('INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, konversi, is_active) VALUES (?, ?, ?, ?, ?, 1)');
        if (!$ins) {
            throw new Exception('Gagal insert satuan: ' . $conn->error);
        }
        $ins->bind_param('iisdd', $tenantId, $storeId, $nama_satuan, $berat_kg, $konversi);
        $ins->execute();
        $satuan_id = $ins->insert_id;
        $ins->close();
    }

    if ($make_default) {
        $clear = $conn->prepare('UPDATE produk_satuan SET is_default = 0 WHERE produk_id = ? AND tenant_id = ? AND store_id = ?');
        if (!$clear) {
            throw new Exception('Gagal reset default: ' . $conn->error);
        }
        $clear->bind_param('iii', $produk_id, $tenantId, $storeId);
        $clear->execute();
        $clear->close();
    }

    $is_default = $make_default ? 1 : 0;
    $upsert = $conn->prepare('INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, konversi_override, is_default) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE harga_jual = VALUES(harga_jual), konversi_override = VALUES(konversi_override), is_default = IF(VALUES(is_default)=1,1,is_default), updated_at = NOW()');
    if (!$upsert) {
        throw new Exception('Gagal simpan produk_satuan: ' . $conn->error);
    }
    $upsert->bind_param('iiiiddi', $tenantId, $storeId, $produk_id, $satuan_id, $harga_jual, $konv_override, $is_default);
    $upsert->execute();
    $upsert->close();

    // Ambil id produk_satuan
    $psIdStmt = $conn->prepare('SELECT id FROM produk_satuan WHERE produk_id = ? AND satuan_id = ? AND tenant_id = ? AND store_id = ? LIMIT 1');
    if (!$psIdStmt) {
        throw new Exception('Gagal ambil produk_satuan id: ' . $conn->error);
    }
    $psIdStmt->bind_param('iiii', $produk_id, $satuan_id, $tenantId, $storeId);
    $psIdStmt->execute();
    $psResult = $psIdStmt->get_result();
    $psRow = $psResult->fetch_assoc();
    $ps_id = $psRow ? (int)$psRow['id'] : 0;
    $psIdStmt->close();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Satuan konversi disimpan',
        'unit_name' => $nama_satuan,
        'konversi' => $konversi,
        'berat_kg' => $berat_kg,
        'ms_price' => $harga_jual,
        'ps_id' => $ps_id,
        'make_default' => $is_default
    ]);
} catch (Exception $e) {
    if ($conn) {
        $conn->rollback();
    }
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
