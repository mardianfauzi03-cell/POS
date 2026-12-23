<?php
ob_start();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', dirname(__DIR__) . '/../../tools/debug/error.log');

// Set custom error handler
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    error_log("Error [$errno]: $errstr at $errfile:$errline");
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => "Error: $errstr"]);
    exit;
});

// Set exception handler
set_exception_handler(function ($exception) {
    error_log("Exception: " . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $exception->getMessage()]);
    exit;
});

try {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION['loggedin'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
    
    require_once '../../../config/db.php';
    require_once '../../../helpers/menu_access_helper.php';
    require_once '../../../helpers/log_helper.php';
    require_once '../../../helpers/stock_mutation_helper.php';
    require_once '../../../helpers/feature_migration_helper.php';
    require_once '../../../helpers/tenant_helper.php';

    ensureTaxBundlePrintSchema($conn);
    $tenantId = requireValidTenantContext(true);
    $storeId = getCurrentStoreId();
    
    // Check menu access
    if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only admin can approve returns']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $id = (int)($data['id'] ?? 0);
    $status = $data['status'] ?? null;
    $keterangan_persetujuan = $data['keterangan_persetujuan'] ?? '';
    $user_id = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

    if (empty($id) || empty($status)) {
        echo json_encode(['success' => false, 'message' => 'Parameter tidak lengkap']);
        exit;
    }
    
    if ($user_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'User ID tidak valid']);
        exit;
    }
    
    if (!in_array($status, ['approved', 'rejected'])) {
        echo json_encode(['success' => false, 'message' => 'Status tidak valid']);
        exit;
    }
    
    // Get retur details
    $stmt = $conn->prepare("SELECT * FROM retur_penjualan WHERE id = ? AND tenant_id = ? AND store_id = ?");
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }
    
    $stmt->bind_param('iii', $id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Data retur tidak ditemukan']);
        exit;
    }
    
    $retur = $result->fetch_assoc();
    $stmt->close();
    
    $conn->begin_transaction();

    // Update status retur using prepared statement (hanya jika belum rejected sebelumnya agar tidak double-reverse stok)
    $prevStatus = strtolower((string)($retur['status'] ?? 'pending'));
    $update_stmt = $conn->prepare("UPDATE retur_penjualan 
            SET status = ?, 
                disetujui_oleh = ?, 
                tanggal_persetujuan = NOW(),
                keterangan_persetujuan = ?,
                updated_at = NOW()
            WHERE id = ? AND tenant_id = ? AND store_id = ?");
    
    if (!$update_stmt) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }
    
    $update_stmt->bind_param('sisiii', $status, $user_id, $keterangan_persetujuan, $id, $tenantId, $storeId);
    
    if ($update_stmt->execute()) {
        $update_stmt->close();

        // Jika retur DITOLAK dan sebelumnya status bukan rejected, batalkan pengembalian stok awal
        if ($status === 'rejected' && $prevStatus !== 'rejected') {
            $isBundleRet = ((int)($retur['is_bundle'] ?? 0) === 1);
            $retQty = (int)($retur['jumlah_retur'] ?? 0);
            $username = $_SESSION['username'] ?? 'Admin';
            if ($isBundleRet) {
                $kompId = !empty($retur['komponen_produk_id']) ? (int)$retur['komponen_produk_id'] : 0;
                $bsdSql = "SELECT * FROM bundle_sales_detail WHERE nomor_struk = ? AND bundle_product_id = ? AND tenant_id = ? AND store_id = ?"
                        . ($kompId > 0 ? " AND component_product_id = ?" : "") . " FOR UPDATE";
                $bsdStmt = $conn->prepare($bsdSql);
                if ($kompId > 0) $bsdStmt->bind_param('siiii', $retur['nomor_struk'], $retur['produk_id'], $tenantId, $storeId, $kompId);
                else $bsdStmt->bind_param('siii', $retur['nomor_struk'], $retur['produk_id'], $tenantId, $storeId);
                $bsdStmt->execute();
                $bRows = $bsdStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $bsdStmt->close();

                foreach ($bRows as $bRow) {
                    $revQty = ($kompId > 0)
                        ? ($retQty * max(0.001, (float)$bRow['konversi']))
                        : ($retQty * (float)$bRow['quantity_per_bundle'] * max(0.001, (float)$bRow['konversi']));
                    $revQty = min((float)$bRow['returned_qty'], $revQty);
                    if ($revQty > 0) {
                        $upBsd = $conn->prepare("UPDATE bundle_sales_detail SET returned_qty = GREATEST(0, returned_qty - ?) WHERE id = ? AND tenant_id = ? AND store_id = ?");
                        $upBsd->bind_param('diii', $revQty, $bRow['id'], $tenantId, $storeId);
                        $upBsd->execute();
                        $upBsd->close();

                        $revInt = (int)round($revQty);
                        $upStk = $conn->prepare("UPDATE produk SET stok = GREATEST(0, stok - ?) WHERE id = ? AND tenant_id = ? AND store_id = ?");
                        $upStk->bind_param('iiii', $revInt, $bRow['component_product_id'], $tenantId, $storeId);
                        $upStk->execute();
                        $upStk->close();

                        $sRes = $conn->query("SELECT stok, COALESCE(satuan_default,'pcs') AS sat FROM produk WHERE id=" . (int)$bRow['component_product_id'] . " AND tenant_id = {$tenantId} AND store_id = {$storeId}")->fetch_assoc();
                        logStockMutation($conn, (int)$bRow['component_product_id'], 'penyesuaian_stok', $retur['nomor_retur'], 0, $revQty, (float)($sRes['stok'] ?? 0), $sRes['sat'] ?? 'pcs', "Penolakan retur bundling {$retur['nomor_retur']}", $user_id, $username);
                    }
                }
            } else {
                $konv = max(0.001, (float)($retur['konversi_satuan'] ?? 1));
                $revBase = (int)round($retQty * $konv);
                $upStk = $conn->prepare("UPDATE produk SET stok = GREATEST(0, stok - ?) WHERE id = ? AND tenant_id = ? AND store_id = ?");
                $upStk->bind_param('iiii', $revBase, $retur['produk_id'], $tenantId, $storeId);
                $upStk->execute();
                $upStk->close();
                $sRes = $conn->query("SELECT stok, COALESCE(satuan_default,'pcs') AS sat FROM produk WHERE id=" . (int)$retur['produk_id'] . " AND tenant_id = {$tenantId} AND store_id = {$storeId}")->fetch_assoc();
                logStockMutation($conn, (int)$retur['produk_id'], 'penyesuaian_stok', $retur['nomor_retur'], 0, (float)$revBase, (float)($sRes['stok'] ?? 0), $sRes['sat'] ?? 'pcs', "Penolakan retur {$retur['nomor_retur']}", $user_id, $username);
            }
        }

        $conn->commit();

        // Log activity
        if ($user_id > 0) {
            try {
                $status_label = $status === 'approved' ? 'Setujui' : 'Tolak';
                $desc = "$status_label retur penjualan - {$retur['nomor_retur']} dari struk {$retur['nomor_struk']} (Rp " . number_format($retur['total_retur'], 0, ',', '.') . ")";
                logActivity($conn, $user_id, $desc, "retur_penjualan", $id);
            } catch (Exception $log_e) {
                error_log("Log activity error: " . $log_e->getMessage());
            }
        }
        
        echo json_encode([
            'success' => true, 
            'message' => "Retur berhasil " . ($status === 'approved' ? 'disetujui' : 'ditolak'),
            'status' => $status
        ]);
    } else {
        $err = $update_stmt->error;
        $update_stmt->close();
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Gagal mengupdate status: ' . $err]);
    }
    
    $conn->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

ob_end_flush();
?>
