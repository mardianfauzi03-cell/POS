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
require_once '../../../helpers/stock_mutation_helper.php';

// Check menu access untuk retur pembelian
try {
    enforceMenuAccess($conn, 'retur_pembelian');
} catch (Exception $e) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

function ensure_retur_pembelian_columns($conn) {
    $table_check = $conn->query("SHOW TABLES LIKE 'retur_pembelian'");
    if (!$table_check || $table_check->num_rows === 0) {
        return;
    }

    $column_defs = [
        'nama_produk' => "ALTER TABLE retur_pembelian ADD COLUMN nama_produk VARCHAR(255) NULL AFTER produk_id"
    ];

    foreach ($column_defs as $column => $alter_sql) {
        $col_check = $conn->query("SHOW COLUMNS FROM retur_pembelian LIKE '{$column}'");
        if ($col_check && $col_check->num_rows === 0) {
            $conn->query($alter_sql);
        }
    }
}

ensure_retur_pembelian_columns($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $alasan_retur = $_POST['alasan_retur'] ?? '';
    $keterangan = $_POST['keterangan'] ?? '';
    $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
    $selected_items_json = $_POST['selected_items'] ?? '[]';
    
    // Parse selected items from JSON
    $selected_items = json_decode($selected_items_json, true);
    
    // Validate input
    if (empty($alasan_retur) || empty($selected_items) || !is_array($selected_items)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Semua field yang wajib harus diisi']);
        exit;
    }
    
    $success_count = 0;
    $error_messages = [];
    
    // Process each selected item
    foreach ($selected_items as $item) {
        $pembelian_id = $item['id'] ?? null;
        $jumlah_retur = $item['jumlah_retur'] ?? 0;
        $harga_satuan = 0;
        
        if (empty($pembelian_id) || empty($jumlah_retur)) {
            $error_messages[] = 'Item tidak lengkap';
            continue;
        }

        $tenantId = requireValidTenantContext(true);
        $storeId = getCurrentStoreId();

        // Get purchase details (scoped to active store)
        $stmt = $conn->prepare("SELECT p.nomor_pembelian, p.produk_id, p.jumlah, p.biaya, p.total_biaya, p.pemasok_id, pd.nama as nama_produk, p.satuan_digunakan 
                               FROM pembelian p 
                               LEFT JOIN produk pd ON p.produk_id = pd.id 
                               WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ? LIMIT 1");
        $stmt->bind_param('iii', $pembelian_id, $tenantId, $storeId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $error_messages[] = 'Transaksi tidak ditemukan untuk ID ' . $pembelian_id;
            continue;
        }

        $purchase = $result->fetch_assoc();
        $stmt->close();

        // Validate return quantity does not exceed purchase quantity
        if ((int)$jumlah_retur > (int)$purchase['jumlah']) {
            $error_messages[] = 'Jumlah retur (' . $jumlah_retur . ') melebihi jumlah pembelian (' . $purchase['jumlah'] . ')';
            continue;
        }

        // CRITICAL VALIDATION: total retur existing + retur baru tidak boleh melebihi jumlah pembelian asli
        $stmt = $conn->prepare("SELECT COALESCE(SUM(jumlah_retur), 0) as total_existing
                               FROM retur_pembelian
                               WHERE pembelian_id = ? AND tenant_id = ? AND store_id = ? AND status IN ('pending', 'approved')");
        $stmt->bind_param('iii', $pembelian_id, $tenantId, $storeId);
        $stmt->execute();
        $result = $stmt->get_result();
        $existing = $result->fetch_assoc();
        $stmt->close();

        $total_existing_retur = (int)($existing['total_existing'] ?? 0);
        $total_all_return = $total_existing_retur + (int)$jumlah_retur;

        if ($total_all_return > (int)$purchase['jumlah']) {
            $error_messages[] = 'Total retur (' . $total_all_return . ' pcs) melebihi jumlah pembelian asli (' . $purchase['jumlah'] . ' pcs). Retur yang sudah ada: ' . $total_existing_retur . ' pcs';
            continue;
        }

        // Harga satuan retur pembelian harus mengacu pada data pembelian asli.
        if ((float)($purchase['biaya'] ?? 0) > 0) {
            $harga_satuan = (float)$purchase['biaya'];
        } else {
            $harga_satuan = ((float)($purchase['jumlah'] ?? 0) > 0)
                ? ((float)($purchase['total_biaya'] ?? 0) / (float)$purchase['jumlah'])
                : (float)($purchase['total_biaya'] ?? 0);
        }

        // Calculate total return
        $total_retur = $jumlah_retur * $harga_satuan;
        $nama_produk_esc = $conn->real_escape_string($purchase['nama_produk'] ?? 'Produk');
        $alasan_retur_esc = $conn->real_escape_string($alasan_retur);
        $keterangan_esc = $conn->real_escape_string($keterangan);
        $satuan_digunakan_esc = $conn->real_escape_string($purchase['satuan_digunakan'] ?? '');

        // Generate nomor retur - format: RTB + YYYYMMDD + 4 digit sequential
        $today = date('Ymd');
        $count_today = $conn->query("SELECT COUNT(*) as cnt FROM retur_pembelian WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND DATE(tanggal_retur) = CURDATE()")->fetch_assoc()['cnt'] ?? 0;
        $nomor_retur = 'RTB' . $today . str_pad($count_today + 1, 4, '0', STR_PAD_LEFT);
        
        // Insert new return
        $sql = "INSERT INTO retur_pembelian 
                (tenant_id, store_id, nomor_retur, nomor_pembelian, tanggal_retur, pembelian_id, produk_id, nama_produk, jumlah_retur, satuan_digunakan, 
                 harga_satuan, total_retur, alasan_retur, keterangan, status, diinput_oleh) 
                VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)";

        $insert_stmt = $conn->prepare($sql);
        if (!$insert_stmt) {
            $error_messages[] = 'Gagal menyiapkan simpan retur: ' . $conn->error;
            continue;
        }

        $produk_id = (int)$purchase['produk_id'];
        $diinput_oleh = $user_id ? (int)$user_id : null;
        $insert_stmt->bind_param(
            'iissiisiddssi',
            $tenantId,
            $storeId,
            $nomor_retur,
            $purchase['nomor_pembelian'],
            $pembelian_id,
            $produk_id,
            $nama_produk_esc,
            $jumlah_retur,
            $satuan_digunakan_esc,
            $harga_satuan,
            $total_retur,
            $alasan_retur_esc,
            $keterangan_esc,
            $diinput_oleh
        );

        if ($insert_stmt->execute()) {
            $retur_id = $conn->insert_id;

            // Update stok produk - RETUR PEMBELIAN: stok BERKURANG (barang keluar kembali ke supplier)
            $update_stok_sql = "UPDATE produk SET stok = stok - ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
            $stok_stmt = $conn->prepare($update_stok_sql);
            if ($stok_stmt) {
                $stok_stmt->bind_param('iiii', $jumlah_retur, $produk_id, $tenantId, $storeId);
                $stok_stmt->execute();
                $stok_stmt->close();
            }

            // Log mutasi stok
            $res_stk = $conn->query("SELECT stok, COALESCE(satuan_default, 'pcs') as satuan FROM produk WHERE id = " . intval($produk_id) . " AND tenant_id = {$tenantId} AND store_id = {$storeId}");
            $cur_stk = $res_stk ? $res_stk->fetch_assoc() : null;
            $saldo_retur = $cur_stk ? (float)$cur_stk['stok'] : 0;
            $satuan_retur = $cur_stk['satuan'] ?? 'pcs';
            logStockMutation($conn, $produk_id, 'retur_pembelian', $nomor_retur, 0, (float)$jumlah_retur, $saldo_retur, $satuan_retur, "Retur pembelian: " . ($purchase['nomor_pembelian'] ?? ''), $user_id, $_SESSION['username'] ?? 'Petugas');
            
            // Log activity
            if ($user_id) {
                $desc = "Tambah retur pembelian - $nomor_retur untuk nomor $purchase[nomor_pembelian] (Rp " . number_format($total_retur, 0, ',', '.') . ") | Stok -$jumlah_retur";
                logActivity($conn, $user_id, $desc, "retur_pembelian", $retur_id);
            }
            $success_count++;
        } else {
            $error_messages[] = 'Gagal menyimpan retur: ' . $insert_stmt->error;
        }
        $insert_stmt->close();
    }
    
    // Return result
    if ($success_count > 0) {
        http_response_code(201);
        echo json_encode([
            'success' => true, 
            'message' => 'Retur berhasil ditambahkan (' . $success_count . ' item)' . (!empty($error_messages) ? '. Peringatan: ' . implode(', ', $error_messages) : ''),
            'count' => $success_count
        ]);
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Gagal memproses retur: ' . implode(', ', $error_messages)
        ]);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}
?>
