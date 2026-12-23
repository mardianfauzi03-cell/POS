<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once '../../../config/db.php';
require_once '../../../helpers/menu_access_helper.php';
require_once '../../../helpers/log_helper.php';

// Check menu access untuk retur penjualan
try {
    enforceMenuAccess($conn, 'retur_penjualan');
} catch (Exception $e) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $retur_id = $_POST['id'] ?? null;
    $alasan_retur = $_POST['alasan_retur'] ?? '';
    $keterangan = $_POST['keterangan'] ?? '';
    $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
    $selected_items_json = $_POST['selected_items'] ?? '[]';
    
    // Validate retur_id
    if (empty($retur_id)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID retur tidak valid']);
        exit;
    }
    
    $tenantId = requireValidTenantContext(true);
    $storeId = getCurrentStoreId();

    // Get existing retur record (scoped to active store)
    $stmt = $conn->prepare("SELECT * FROM retur_penjualan WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    $stmt->bind_param('iii', $retur_id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Retur tidak ditemukan']);
        exit;
    }
    
    $old_retur = $result->fetch_assoc();
    $stmt->close();
    
    // Parse selected items from JSON
    $selected_items = json_decode($selected_items_json, true);
    
    // Validate input
    if (empty($alasan_retur) || empty($selected_items) || !is_array($selected_items)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Semua field yang wajib harus diisi']);
        exit;
    }
    
    $error_messages = [];
    
    // Process each selected item (should be only one for update, but support multiple)
    foreach ($selected_items as $item) {
        $penjualan_id = $item['id'] ?? null;
        $jumlah_retur_baru = $item['jumlah_retur'] ?? 0;
        
        if (empty($penjualan_id) || empty($jumlah_retur_baru)) {
            $error_messages[] = 'Item tidak lengkap';
            continue;
        }

        // Get sale details (scoped to active store)
        $stmt = $conn->prepare("SELECT p.nomor_struk, p.produk_id, p.jumlah, p.total, p.nama_pelanggan, pd.nama as nama_produk, p.satuan_digunakan 
                               FROM penjualan p 
                               LEFT JOIN produk pd ON p.produk_id = pd.id 
                               WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ? LIMIT 1");
        $stmt->bind_param('iii', $penjualan_id, $tenantId, $storeId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $error_messages[] = 'Transaksi tidak ditemukan untuk ID ' . $penjualan_id;
            continue;
        }

        $sale = $result->fetch_assoc();
        $stmt->close();
        
        // CRITICAL VALIDATION: Check total retur against original sale
        // Get all other existing retur for this sales item (excluding current one being edited)
        $stmt = $conn->prepare("SELECT SUM(jumlah_retur) as total_existing FROM retur_penjualan 
                               WHERE penjualan_id = ? AND id != ? AND tenant_id = ? AND store_id = ? AND status IN ('pending', 'approved')");
        $stmt->bind_param('iiii', $penjualan_id, $retur_id, $tenantId, $storeId);
        $stmt->execute();
        $result = $stmt->get_result();
        $existing = $result->fetch_assoc();
        $stmt->close();
        
        $total_existing_retur = (int)($existing['total_existing'] ?? 0);
        $total_all_return = $total_existing_retur + (int)$jumlah_retur_baru;
        
        // Validate total return does not exceed sale quantity
        if ($total_all_return > (int)$sale['jumlah']) {
            http_response_code(400);
            echo json_encode([
                'success' => false, 
                'message' => 'Total retur (' . $total_all_return . ' pcs) melebihi jumlah penjualan asli (' . $sale['jumlah'] . ' pcs). Retur yang sudah ada: ' . $total_existing_retur . ' pcs'
            ]);
            exit;
        }
        
        // Calculate harga satuan from original sale
        $harga_satuan = ((float)($sale['jumlah'] ?? 0) > 0)
            ? ((float)$sale['total'] / (float)$sale['jumlah'])
            : (float)($sale['total'] ?? 0);

        // Calculate new total retur
        $total_retur_baru = $jumlah_retur_baru * $harga_satuan;
        
        // Calculate stok adjustment
        $jumlah_retur_lama = (int)$old_retur['jumlah_retur'];
        $perbedaan_retur = (int)$jumlah_retur_baru - $jumlah_retur_lama;
        
        // Escape strings
        $nama_produk_esc = $conn->real_escape_string($sale['nama_produk'] ?? 'Produk');
        $alasan_retur_esc = $conn->real_escape_string($alasan_retur);
        $keterangan_esc = $conn->real_escape_string($keterangan);
        $satuan_digunakan_esc = $conn->real_escape_string($sale['satuan_digunakan'] ?? '');

        // Update retur record using prepared statement
        $update_sql = "UPDATE retur_penjualan 
                       SET alasan_retur = ?, 
                           keterangan = ?, 
                           jumlah_retur = ?, 
                           total_retur = ?,
                           updated_at = NOW()
                       WHERE id = ? AND tenant_id = ? AND store_id = ?";
        
        $update_stmt = $conn->prepare($update_sql);
        if (!$update_stmt) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit;
        }
        
        $update_stmt->bind_param('ssidiii', $alasan_retur_esc, $keterangan_esc, $jumlah_retur_baru, $total_retur_baru, $retur_id, $tenantId, $storeId);
        
        if ($update_stmt->execute()) {
            // Update stok produk - adjust by difference
            if ($perbedaan_retur != 0) {
                $update_stok_sql = "UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
                $stok_stmt = $conn->prepare($update_stok_sql);
                $stok_stmt->bind_param('iiii', $perbedaan_retur, $sale['produk_id'], $tenantId, $storeId);
                $stok_stmt->execute();
                $stok_stmt->close();
            }
            
            // Log activity
            if ($user_id) {
                $desc = "Edit retur penjualan - {$old_retur['nomor_retur']} dari struk {$old_retur['nomor_struk']} | Jumlah: {$jumlah_retur_lama} → {$jumlah_retur_baru} pcs | Stok " . ($perbedaan_retur >= 0 ? '+' : '') . $perbedaan_retur;
                logActivity($conn, $user_id, $desc, "retur_penjualan", $retur_id);
            }
            
            http_response_code(200);
            echo json_encode([
                'success' => true, 
                'message' => 'Retur berhasil diperbarui' . (!empty($error_messages) ? '. Peringatan: ' . implode(', ', $error_messages) : '')
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui retur: ' . $update_stmt->error]);
            $update_stmt->close();
        }
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}
?>
