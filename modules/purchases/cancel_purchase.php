<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/stock_mutation_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/expiry_helper.php';

ensureCancelTransactionSchema($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$auth = verifyAdminForCancellation($conn);
if (!$auth['ok']) {
    http_response_code($auth['code']);
    echo json_encode(['success' => false, 'message' => $auth['message']]);
    exit;
}

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$nomorPembelian = trim((string)($raw['nomor_pembelian'] ?? ($raw['no_sj'] ?? '')));
$reason = trim((string)($raw['cancel_reason'] ?? ''));

if ($nomorPembelian === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nomor pembelian (No SJ) wajib diisi.']);
    exit;
}
if (mb_strlen($reason, 'UTF-8') < 3) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Alasan pembatalan wajib diisi minimal 3 karakter.']);
    exit;
}

$adminId = $auth['user_id'];
$adminName = $auth['display_name'];
$tenantId = requireValidTenantContext(true);
$storeId = (int)getCurrentStoreId();
if ($storeId <= 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Konteks toko aktif tidak valid.']);
    exit;
}

$conn->begin_transaction();
try {
    $pStmt = $conn->prepare("SELECT * FROM pembelian WHERE nomor_pembelian = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
    $pStmt->bind_param('sii', $nomorPembelian, $tenantId, $storeId);
    $pStmt->execute();
    $rows = $pStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $pStmt->close();

    if (empty($rows)) {
        throw new Exception('Data pembelian #' . $nomorPembelian . ' tidak ditemukan.');
    }
    foreach ($rows as $r) {
        if (strtolower((string)($r['status'] ?? 'completed')) === 'cancelled') {
            throw new Exception('Pembelian #' . $nomorPembelian . ' sudah dibatalkan sebelumnya.');
        }
    }

    // Check active/approved purchase returns before allowing cancel
    $retChk = $conn->prepare("SELECT COUNT(*) AS c FROM retur_pembelian WHERE nomor_pembelian = ? AND tenant_id = ? AND store_id = ? AND status IN ('pending','approved')");
    if ($retChk) {
        $retChk->bind_param('sii', $nomorPembelian, $tenantId, $storeId);
        $retChk->execute();
        $rc = (int)($retChk->get_result()->fetch_assoc()['c'] ?? 0);
        $retChk->close();
        if ($rc > 0) {
            throw new Exception('Pembelian ini memiliki retur pembelian aktif/disetujui. Tolak/hapus retur terlebih dahulu sebelum membatalkan pembelian.');
        }
    }

    $totalAmount = 0.0;
    $reversedCount = 0;
    foreach ($rows as $row) {
        $totalAmount += (float)($row['total_biaya'] ?? 0);
        $prodId = (int)($row['produk_id'] ?? 0);
        $qtyRev = (float)($row['jumlah_konversi'] ?? 0);
        if ($qtyRev <= 0) {
            $qtyRev = (float)($row['jumlah'] ?? 0) * max(0.001, (float)($row['konversi_satuan'] ?? 1));
        }

        if ($prodId > 0 && $qtyRev > 0) {
            $lockStmt = $conn->prepare("SELECT stok, COALESCE(satuan_default,'pcs') AS sat FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
            if ($lockStmt) {
                $lockStmt->bind_param('iii', $prodId, $tenantId, $storeId);
                $lockStmt->execute();
                $sRes = $lockStmt->get_result()->fetch_assoc();
                $lockStmt->close();
            } else {
                $sRes = null;
            }

            $upStk = $conn->prepare("UPDATE produk SET stok = stok - ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $upStk->bind_param('diii', $qtyRev, $prodId, $tenantId, $storeId);
            $upStk->execute();
            $upStk->close();

            $newStok = isset($sRes['stok']) ? ((float)$sRes['stok'] - $qtyRev) : 0;
            logStockMutation(
                $conn,
                $prodId,
                'penyesuaian_stok',
                $nomorPembelian,
                0,
                $qtyRev,
                $newStok,
                (string)($row['satuan_digunakan'] ?? ($sRes['sat'] ?? 'pcs')),
                "Pembatalan Pembelian {$nomorPembelian}: {$reason}",
                $adminId,
                $adminName
            );
            $reversedCount++;
        }
    }

    $upPb = $conn->prepare("UPDATE pembelian SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?, cancelled_by_name = ?, cancel_reason = ? WHERE nomor_pembelian = ? AND tenant_id = ? AND store_id = ?");
    $upPb->bind_param('isssii', $adminId, $adminName, $reason, $nomorPembelian, $tenantId, $storeId);
    if (!$upPb->execute()) {
        throw new Exception('Gagal memperbarui status pembatalan pembelian: ' . $upPb->error);
    }
    $upPb->close();

    cancelPurchaseExpiryBatches($conn, $nomorPembelian);

    $summaryStr = "Stok dikurangi kembali ({$reversedCount} item pembelian)";
    recordTransactionCancellation($conn, 'pembelian', $nomorPembelian, $totalAmount, $reason, $adminId, $adminName, $summaryStr);

    $conn->commit();

    if (function_exists('logActivity')) {
        logActivity($conn, $adminId, "BATAL PEMBELIAN #{$nomorPembelian} (Rp " . number_format($totalAmount, 0, ',', '.') . ") — Alasan: {$reason}", 'pembelian', (int)$rows[0]['id']);
    }

    echo json_encode([
        'success' => true,
        'message' => "Pembelian #{$nomorPembelian} berhasil dibatalkan. {$summaryStr}",
        'nomor_pembelian' => $nomorPembelian,
        'status' => 'cancelled',
        'reversal_summary' => $summaryStr
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
