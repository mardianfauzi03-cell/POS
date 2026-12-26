<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/stock_mutation_helper.php';
require_once __DIR__ . '/../../helpers/license_helper.php';

ini_set('display_errors', 0);
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
ob_start();

// Authenticate
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

enforceMenuAccess($conn, 'stock_adjustment');
enforceWritableLicense($conn, true);

function ensure_stok_opname_tables($conn) {
    // 1. Ensure columns on stok_opname_detail
    $table_check = $conn->query("SHOW TABLES LIKE 'stok_opname_detail'");
    if ($table_check && $table_check->num_rows > 0) {
        $column_defs = [
            'nama_produk' => "ALTER TABLE stok_opname_detail ADD COLUMN nama_produk VARCHAR(255) NULL AFTER produk_id"
        ];

        foreach ($column_defs as $column => $alter_sql) {
            $col_check = $conn->query("SHOW COLUMNS FROM stok_opname_detail LIKE '{$column}'");
            if ($col_check && $col_check->num_rows === 0) {
                $conn->query($alter_sql);
            }
        }
    }

    // 2. Ensure table stok_opname_scan_log exists for collaborative multi-user scanning & accumulation
    $log_check = $conn->query("SHOW TABLES LIKE 'stok_opname_scan_log'");
    if (!$log_check || $log_check->num_rows === 0) {
        $create_sql = "CREATE TABLE IF NOT EXISTS stok_opname_scan_log (
            id INT PRIMARY KEY AUTO_INCREMENT,
            opname_id INT NOT NULL,
            opname_detail_id INT NOT NULL,
            produk_id INT NOT NULL,
            jumlah INT NOT NULL,
            mode ENUM('tambah', 'set') DEFAULT 'tambah',
            lokasi VARCHAR(100) NULL,
            keterangan VARCHAR(255) NULL,
            user_id INT NULL,
            user_name VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_opname_detail (opname_detail_id),
            INDEX idx_opname (opname_id),
            INDEX idx_produk (produk_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        $conn->query($create_sql);
    }
}

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$pengguna_id = $_SESSION['user_id'] ?? ($_SESSION['id'] ?? null);
$user_name = $_SESSION['username'] ?? 'Petugas';
$action = $_POST['action'] ?? ($_GET['action'] ?? 'save');

// Enforce store ownership on any incoming opname_id / id
$incomingOpnameId = intval($_POST['opname_id'] ?? ($_GET['opname_id'] ?? ($_POST['id'] ?? ($_GET['id'] ?? 0))));
if ($incomingOpnameId > 0 && in_array($action, ['list_details', 'approve', 'delete', 'remove_product', 'scan', 'add_product', 'get_scan_logs', 'update_detail', 'update', 'save_detail', 'accumulate_stok', 'quick_add_product'], true)) {
    if (!verifyRecordOwnership($conn, 'stok_opname', $incomingOpnameId, true)) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Akses ditolak: Data opname bukan milik toko aktif.']);
        exit;
    }
}

ensure_stok_opname_tables($conn);


// Create opname
if ($action === 'create') {
    $tanggal_opname = $_POST['tanggal_opname'] ?? date('Y-m-d');
    $keterangan = $_POST['keterangan'] ?? '';
    $produk_ids = [];
    if (!empty($_POST['produk_ids_json'])) {
        $decodedIds = json_decode((string)$_POST['produk_ids_json'], true);
        if (is_array($decodedIds)) {
            $produk_ids = $decodedIds;
        }
    } elseif (!empty($_POST['produk_ids']) && is_array($_POST['produk_ids'])) {
        $produk_ids = $_POST['produk_ids'];
    }
    $produk_ids = array_values(array_unique(array_filter(array_map('intval', $produk_ids), fn($id) => $id > 0)));

    if (empty($produk_ids)) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Pilih minimal 1 produk']);
        exit;
    }

    // Generate nomor opname
    $nomor = 'OPN' . date('YmdHis');

    $conn->begin_transaction();
    try {
        // Insert main record
        $sql = "INSERT INTO stok_opname (tenant_id, store_id, nomor_opname, tanggal_opname, status, keterangan, dibuat_oleh)
                VALUES (?, ?, ?, ?, 'draft', ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception($conn->error);
        }
        $stmt->bind_param("iisssi", $tenantId, $storeId, $nomor, $tanggal_opname, $keterangan, $pengguna_id);
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $opname_id = $conn->insert_id;
        $stmt->close();

        // Insert detail records in one transaction for fast bulk creation
        $sql_detail = "INSERT INTO stok_opname_detail (tenant_id, store_id, opname_id, produk_id, nama_produk, stok_sistem)
                       SELECT ?, ?, ?, id, nama, stok FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?";
        $stmt_detail = $conn->prepare($sql_detail);
        if (!$stmt_detail) {
            throw new Exception($conn->error);
        }

        foreach ($produk_ids as $produk_id) {
            $stmt_detail->bind_param("iiiiii", $tenantId, $storeId, $opname_id, $produk_id, $tenantId, $storeId);
            $stmt_detail->execute();
        }
        $stmt_detail->close();

        $conn->commit();

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Opname berhasil dibuat',
            'opname_id' => $opname_id,
            'nomor_opname' => $nomor
        ]);
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        exit;
    }
}

// Update opname (edit tanggal dan keterangan untuk draft status only)
if ($action === 'update') {
    // Parse JSON body for update action
    $input = json_decode(file_get_contents('php://input'), true);
    
    $opname_id = intval($input['opname_id'] ?? 0);
    $tanggal_opname = $input['tanggal_opname'] ?? '';
    $keterangan = $input['keterangan'] ?? '';
    
    if ($opname_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'ID opname tidak valid']);
        exit;
    }

    // Check status (only draft allowed)
    $sql_check = "SELECT status FROM stok_opname WHERE id = ?";
    $stmt_check = $conn->prepare($sql_check);
    $stmt_check->bind_param("i", $opname_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    if ($result_check->num_rows === 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Opname tidak ditemukan']);
        exit;
    }

    $opname_data = $result_check->fetch_assoc();
    if ($opname_data['status'] !== 'draft') {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Hanya opname draft yang dapat diedit']);
        exit;
    }

    // Update opname
    $sql_update = "UPDATE stok_opname 
                   SET tanggal_opname = ?, keterangan = ?
                   WHERE id = ?";
    $stmt_update = $conn->prepare($sql_update);
    $stmt_update->bind_param("ssi", $tanggal_opname, $keterangan, $opname_id);
    
    if ($stmt_update->execute()) {
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Opname berhasil diperbarui'
        ]);
        exit;
    } else {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
        exit;
    }
}

// Save detail/stok fisik
if ($action === 'save_detail') {
    $opname_id = intval($_POST['opname_id'] ?? 0);
    $opname_detail_id = intval($_POST['opname_detail_id'] ?? 0);
    $rawStokFisik = isset($_POST['stok_fisik']) ? trim((string)$_POST['stok_fisik']) : '';
    $keterangan = $_POST['keterangan'] ?? '';

    if ($opname_id <= 0 || $opname_detail_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Parameter tidak valid']);
        exit;
    }

    // Get current detail
    $sql = "SELECT * FROM stok_opname_detail WHERE id = ? AND opname_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $opname_detail_id, $opname_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Data detail tidak ditemukan']);
        exit;
    }

    if ($rawStokFisik === '') {
        // Hanya perbarui keterangan tanpa menimpa stok_fisik yang belum diisi
        $sql_update = "UPDATE stok_opname_detail 
                       SET keterangan = ?
                       WHERE id = ? AND opname_id = ?";
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("sii", $keterangan, $opname_detail_id, $opname_id);
    } else {
        $stok_fisik = intval($rawStokFisik);
        // Update stok fisik
        $sql_update = "UPDATE stok_opname_detail 
                       SET stok_fisik = ?, keterangan = ?
                       WHERE id = ? AND opname_id = ?";
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("isii", $stok_fisik, $keterangan, $opname_detail_id, $opname_id);
    }
    
    if ($stmt_update->execute()) {
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Stok fisik berhasil disimpan'
        ]);
        exit;
    } else {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
        exit;
    }
}

// Approve/konfirmasi opname
if ($action === 'approve') {
    $opname_id = intval($_POST['opname_id'] ?? 0);
    
    if ($opname_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'ID opname tidak valid']);
        exit;
    }

    // Check if all details filled
    $sql = "SELECT COUNT(*) as total, SUM(CASE WHEN stok_fisik IS NULL THEN 1 ELSE 0 END) as belum_input
            FROM stok_opname_detail WHERE opname_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $opname_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $check = $result->fetch_assoc();
    
    if ($check['belum_input'] > 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Semua produk harus diisi terlebih dahulu']);
        exit;
    }

    // Update status dan terima persetujuan
    require_once __DIR__ . '/../../helpers/tenant_helper.php';
    $tenantId = (int)getCurrentTenantId();
    $storeId = (int)getCurrentStoreId();
    $sql_update = "UPDATE stok_opname 
                   SET status = 'selesai', tanggal_disetujui = NOW(), disetujui_oleh = ?
                   WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $stmt_update = $conn->prepare($sql_update);
    $stmt_update->bind_param("iiii", $pengguna_id, $opname_id, $tenantId, $storeId);
    
    if ($stmt_update->execute()) {
        // Apply penyesuaian ke stok produk
        $sql_detail = "SELECT sod.id, sod.produk_id, sod.stok_sistem, sod.stok_fisik, sod.selisih
                       FROM stok_opname_detail sod
                       WHERE sod.opname_id = ? AND sod.selisih != 0";
        $stmt_detail = $conn->prepare($sql_detail);
        $stmt_detail->bind_param("i", $opname_id);
        $stmt_detail->execute();
        $result_detail = $stmt_detail->get_result();
        
        while ($detail = $result_detail->fetch_assoc()) {
            $produk_id = $detail['produk_id'];
            $selisih = $detail['selisih'];
            $tipe = $selisih > 0 ? 'tambah' : 'kurang';
            $abs_selisih = abs($selisih);
            
            // Update produk stok (wajib ter-scope tenant_id & store_id agar tidak menyentuh toko lain)
            if ($selisih > 0) {
                $sql_stok = "UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
            } else {
                $sql_stok = "UPDATE produk SET stok = stok - ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
            }
            $stmt_stok = $conn->prepare($sql_stok);
            $stmt_stok->bind_param("iiii", $abs_selisih, $produk_id, $tenantId, $storeId);
            $stmt_stok->execute();
            $stmt_stok->close();
            
            // Record penyesuaian history
            $sql_hist = "INSERT INTO stok_opname_penyesuaian 
                         (tenant_id, store_id, opname_id, opname_detail_id, produk_id, jumlah_awal, jumlah_akhir, selisih, tipe)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_hist = $conn->prepare($sql_hist);
            $jumlah_awal = $detail['stok_sistem'];
            $jumlah_akhir = $detail['stok_fisik'];
            $stmt_hist->bind_param("iiiiiiiis", $tenantId, $storeId, $opname_id, $detail['id'], $produk_id, 
                                   $jumlah_awal, $jumlah_akhir, $selisih, $tipe);
            $stmt_hist->execute();
            $stmt_hist->close();
            
            // Log mutasi stok opname
            $q_in_op = ($selisih > 0) ? (float)$abs_selisih : 0;
            $q_out_op = ($selisih < 0) ? (float)$abs_selisih : 0;
            $satStmt = $conn->prepare("SELECT COALESCE(satuan_default, 'pcs') as satuan FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            $satuan_op = 'pcs';
            if ($satStmt) {
                $pidInt = (int)$produk_id;
                $satStmt->bind_param("iii", $pidInt, $tenantId, $storeId);
                $satStmt->execute();
                $satuan_op_row = $satStmt->get_result()->fetch_assoc();
                if ($satuan_op_row && !empty($satuan_op_row['satuan'])) {
                    $satuan_op = $satuan_op_row['satuan'];
                }
                $satStmt->close();
            }
            logStockMutation($conn, $produk_id, 'stok_opname', 'OPN-' . $opname_id, $q_in_op, $q_out_op, (float)$jumlah_akhir, $satuan_op, "Hasil stok opname selisih: " . $selisih, $pengguna_id, $user_name);
        }
        
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Opname berhasil disetujui dan stok telah diperbarui'
        ]);
        exit;
    } else {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
        exit;
    }
}

// Delete opname
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    
    if ($id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
        exit;
    }

    // Check status
    $sql = "SELECT status FROM stok_opname WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
        exit;
    }

    $data = $result->fetch_assoc();
    if ($data['status'] === 'selesai') {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Tidak dapat menghapus opname yang sudah selesai']);
        exit;
    }

    // Delete (cascade akan menghapus detail juga)
    $sql_delete = "DELETE FROM stok_opname WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $stmt_delete = $conn->prepare($sql_delete);
    $stmt_delete->bind_param("iii", $id, $tenantId, $storeId);
    
    if ($stmt_delete->execute()) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => true, 'message' => 'Opname berhasil dihapus']);
        exit;
    } else {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
        exit;
    }
}

// Remove product from opname
if ($action === 'remove_product') {
    // Parse JSON body
    $input = json_decode(file_get_contents('php://input'), true);
    
    $opname_id = intval($input['opname_id'] ?? 0);
    $produk_id = intval($input['produk_id'] ?? 0);
    
    if ($opname_id <= 0 || $produk_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Parameter tidak valid']);
        exit;
    }

    // Check opname status
    $sql_check = "SELECT status FROM stok_opname WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $stmt_check = $conn->prepare($sql_check);
    $stmt_check->bind_param("iii", $opname_id, $tenantId, $storeId);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    if ($result_check->num_rows === 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Opname tidak ditemukan']);
        exit;
    }

    $opname_data = $result_check->fetch_assoc();
    if ($opname_data['status'] !== 'draft') {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Hanya opname draft yang dapat diedit']);
        exit;
    }

    // Delete product detail
    $sql_delete = "DELETE FROM stok_opname_detail WHERE opname_id = ? AND produk_id = ? AND tenant_id = ? AND store_id = ?";
    $stmt_delete = $conn->prepare($sql_delete);
    $stmt_delete->bind_param("iiii", $opname_id, $produk_id, $tenantId, $storeId);
    
    if ($stmt_delete->execute()) {
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Produk berhasil dihapus dari opname'
        ]);
        exit;
    } else {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
        exit;
    }
}

// ==========================================
// ACTION: get_scan_detail
// Mendapatkan detail produk untuk pemindaian barcode / input fisik
// Mengembalikan data terkini stok_fisik dan log input sebelumnya
// ==========================================
if ($action === 'get_scan_detail') {
    $opname_id = intval($_POST['opname_id'] ?? ($_GET['opname_id'] ?? 0));
    $barcode = trim($_POST['barcode'] ?? ($_GET['barcode'] ?? ''));
    $opname_detail_id = intval($_POST['opname_detail_id'] ?? ($_GET['opname_detail_id'] ?? 0));

    if ($opname_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'ID opname tidak valid']);
        exit;
    }

    $detail = null;

    if ($opname_detail_id > 0) {
        $sql = "SELECT sod.*, p.nama, p.kode, p.kode_bar, p.satuan_default, p.harga_beli
                FROM stok_opname_detail sod
                LEFT JOIN produk p ON sod.produk_id = p.id
                WHERE sod.id = ? AND sod.opname_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $opname_detail_id, $opname_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $detail = $res->fetch_assoc();
        }
    } else if (!empty($barcode)) {
        // Fast path: cari berdasarkan kode_bar / kode terlebih dahulu (memanfaatkan index)
        $sqlFast = "SELECT sod.*, p.nama, p.kode, p.kode_bar, p.satuan_default, p.harga_beli
                    FROM stok_opname_detail sod
                    INNER JOIN produk p ON sod.produk_id = p.id
                    WHERE sod.opname_id = ? AND (p.kode_bar = ? OR p.kode = ?)
                    LIMIT 1";
        $stmt = $conn->prepare($sqlFast);
        $stmt->bind_param("iss", $opname_id, $barcode, $barcode);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $detail = $res->fetch_assoc();
        }
        $stmt->close();

        // Fallback nama / ID (hanya jika ID valid 32-bit int)
        if (!$detail) {
            $isSmallInt = ctype_digit($barcode) && strlen($barcode) <= 10 && (int)$barcode > 0 && (int)$barcode <= 2147483647;
            if ($isSmallInt) {
                $p_id = (int)$barcode;
                $sqlFb = "SELECT sod.*, p.nama, p.kode, p.kode_bar, p.satuan_default, p.harga_beli
                          FROM stok_opname_detail sod
                          INNER JOIN produk p ON sod.produk_id = p.id
                          WHERE sod.opname_id = ? AND (p.id = ? OR p.nama = ?)
                          LIMIT 1";
                $stmtFb = $conn->prepare($sqlFb);
                $stmtFb->bind_param("iis", $opname_id, $p_id, $barcode);
            } else {
                $sqlFb = "SELECT sod.*, p.nama, p.kode, p.kode_bar, p.satuan_default, p.harga_beli
                          FROM stok_opname_detail sod
                          INNER JOIN produk p ON sod.produk_id = p.id
                          WHERE sod.opname_id = ? AND p.nama = ?
                          LIMIT 1";
                $stmtFb = $conn->prepare($sqlFb);
                $stmtFb->bind_param("is", $opname_id, $barcode);
            }
            $stmtFb->execute();
            $resFb = $stmtFb->get_result();
            if ($resFb->num_rows > 0) {
                $detail = $resFb->fetch_assoc();
            }
            $stmtFb->close();
        }
    }

    if ($detail) {
        // Ambil riwayat log scan untuk item ini
        $log_sql = "SELECT id, jumlah, mode, lokasi, keterangan, user_name, DATE_FORMAT(created_at, '%d/%m/%Y %H:%i') as waktu_format, created_at
                    FROM stok_opname_scan_log
                    WHERE opname_detail_id = ?
                    ORDER BY id DESC LIMIT 15";
        $log_stmt = $conn->prepare($log_sql);
        $log_stmt->bind_param("i", $detail['id']);
        $log_stmt->execute();
        $log_res = $log_stmt->get_result();
        $logs = [];
        while ($l = $log_res->fetch_assoc()) {
            $logs[] = $l;
        }

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'found' => true,
            'in_opname' => true,
            'detail' => [
                'id' => intval($detail['id']),
                'opname_id' => intval($detail['opname_id']),
                'produk_id' => intval($detail['produk_id']),
                'nama' => $detail['nama'] ?? '-',
                'kode' => $detail['kode'] ?? '-',
                'kode_bar' => $detail['kode_bar'] ?? '',
                'satuan_default' => $detail['satuan_default'] ?? 'pcs',
                'harga_beli' => floatval($detail['harga_beli'] ?? 0),
                'stok_sistem' => intval($detail['stok_sistem']),
                'stok_fisik' => $detail['stok_fisik'] !== null ? intval($detail['stok_fisik']) : null,
                'selisih' => intval($detail['selisih'] ?? 0),
                'keterangan' => $detail['keterangan'] ?? '',
                'recent_logs' => $logs
            ]
        ]);
        exit;
    }

    // Jika tidak ada di opname saat ini, cek apakah ada di master produk toko aktif
    if (!empty($barcode)) {
        $p_sql = "SELECT id, nama, kode, kode_bar, stok, satuan_default, harga_beli 
                  FROM produk 
                  WHERE tenant_id = ? AND store_id = ? AND (kode_bar = ? OR kode = ?)
                  LIMIT 1";
        $p_stmt = $conn->prepare($p_sql);
        $p_stmt->bind_param("iiss", $tenantId, $storeId, $barcode, $barcode);
        $p_stmt->execute();
        $p_res = $p_stmt->get_result();
        $prod = $p_res->num_rows > 0 ? $p_res->fetch_assoc() : null;
        $p_stmt->close();

        if (!$prod) {
            $p_sql2 = "SELECT id, nama, kode, kode_bar, stok, satuan_default, harga_beli 
                       FROM produk 
                       WHERE tenant_id = ? AND store_id = ? AND nama = ?
                       LIMIT 1";
            $p_stmt2 = $conn->prepare($p_sql2);
            $p_stmt2->bind_param("iis", $tenantId, $storeId, $barcode);
            $p_stmt2->execute();
            $p_res2 = $p_stmt2->get_result();
            if ($p_res2->num_rows > 0) {
                $prod = $p_res2->fetch_assoc();
            }
            $p_stmt2->close();
        }

        if ($prod) {
            if (ob_get_length()) ob_clean();
            echo json_encode([
                'success' => true,
                'found' => true,
                'in_opname' => false,
                'message' => 'Produk terdaftar di master barang tetapi belum dimasukkan ke sesi opname ini.',
                'product' => [
                    'id' => intval($prod['id']),
                    'nama' => $prod['nama'],
                    'kode' => $prod['kode'],
                    'kode_bar' => $prod['kode_bar'],
                    'stok' => intval($prod['stok']),
                    'satuan_default' => $prod['satuan_default'] ?? 'pcs',
                    'harga_beli' => floatval($prod['harga_beli'] ?? 0)
                ]
            ]);
            exit;
        }
    }

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => false,
        'found' => false,
        'message' => 'Produk dengan kode atau barcode tersebut tidak ditemukan'
    ]);
    exit;
}

// ==========================================
// ACTION: accumulate_stok
// Menambahkan / mengakumulasi input fisik dari user / lokasi tertentu
// ==========================================
if ($action === 'accumulate_stok') {
    $opname_id = intval($_POST['opname_id'] ?? 0);
    $opname_detail_id = intval($_POST['opname_detail_id'] ?? 0);
    $produk_id = intval($_POST['produk_id'] ?? 0);
    $jumlah = intval($_POST['jumlah'] ?? 0);
    $mode = ($_POST['mode'] ?? 'tambah') === 'set' ? 'set' : 'tambah';
    $lokasi = trim($_POST['lokasi'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($opname_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'ID opname tidak valid']);
        exit;
    }

    // Cek status opname (hanya draft atau proses yang dapat diisi)
    $sql_status = "SELECT status FROM stok_opname WHERE id = ?";
    $stmt_status = $conn->prepare($sql_status);
    $stmt_status->bind_param("i", $opname_id);
    $stmt_status->execute();
    $res_status = $stmt_status->get_result();
    if ($res_status->num_rows === 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Opname tidak ditemukan']);
        exit;
    }
    $op_status = $res_status->fetch_assoc()['status'];
    if ($op_status === 'selesai' || $op_status === 'dibatalkan') {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Stok opname sudah berstatus ' . $op_status . ', tidak dapat diubah lagi']);
        exit;
    }

    // Jika opname_detail_id belum ada tapi produk_id ada, auto-tambahkan ke opname
    if ($opname_detail_id <= 0 && $produk_id > 0) {
        $insert_new = "INSERT INTO stok_opname_detail (tenant_id, store_id, opname_id, produk_id, nama_produk, stok_sistem)
                       SELECT ?, ?, ?, id, nama, stok FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?";
        $stmt_new = $conn->prepare($insert_new);
        $stmt_new->bind_param("iiiiii", $tenantId, $storeId, $opname_id, $produk_id, $tenantId, $storeId);
        if ($stmt_new->execute()) {
            $opname_detail_id = $conn->insert_id;
        } else {
            // Bisa jadi sudah ada karena concurrent insert
            $find_ex = "SELECT id FROM stok_opname_detail WHERE opname_id = ? AND produk_id = ?";
            $s_ex = $conn->prepare($find_ex);
            $s_ex->bind_param("ii", $opname_id, $produk_id);
            $s_ex->execute();
            $r_ex = $s_ex->get_result();
            if ($r_ex->num_rows > 0) {
                $opname_detail_id = $r_ex->fetch_assoc()['id'];
            } else {
                if (ob_get_length()) ob_clean();
                echo json_encode(['success' => false, 'message' => 'Gagal menambahkan produk ke sesi opname']);
                exit;
            }
        }
    }

    if ($opname_detail_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Item detail opname tidak valid']);
        exit;
    }

    // Mulai transaksi atomik untuk mencegah race condition multi-user
    $conn->begin_transaction();

    try {
        // Kunci baris dengan FOR UPDATE
        $lock_sql = "SELECT sod.*, p.nama, p.kode, p.kode_bar, p.satuan_default, p.harga_beli 
                     FROM stok_opname_detail sod 
                     LEFT JOIN produk p ON sod.produk_id = p.id
                     WHERE sod.id = ? AND sod.opname_id = ? FOR UPDATE";
        $lock_stmt = $conn->prepare($lock_sql);
        $lock_stmt->bind_param("ii", $opname_detail_id, $opname_id);
        $lock_stmt->execute();
        $lock_res = $lock_stmt->get_result();

        if ($lock_res->num_rows === 0) {
            $conn->rollback();
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Data detail tidak ditemukan']);
            exit;
        }

        $cur_detail = $lock_res->fetch_assoc();
        $target_produk_id = intval($cur_detail['produk_id']);
        $prev_stok_fisik = $cur_detail['stok_fisik'];

        if ($mode === 'tambah') {
            $new_stok_fisik = ($prev_stok_fisik === null ? 0 : intval($prev_stok_fisik)) + $jumlah;
            if ($new_stok_fisik < 0) $new_stok_fisik = 0;
        } else {
            $new_stok_fisik = max(0, $jumlah);
        }

        // Catat ke stok_opname_scan_log
        require_once __DIR__ . '/../../helpers/tenant_helper.php';
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        $log_ins = "INSERT INTO stok_opname_scan_log (tenant_id, store_id, opname_id, opname_detail_id, produk_id, jumlah, mode, lokasi, keterangan, user_id, user_name)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $log_ins_stmt = $conn->prepare($log_ins);
        $log_ins_stmt->bind_param("iiiiiisssis", 
            $tenantId,
            $storeId,
            $opname_id, 
            $opname_detail_id, 
            $target_produk_id, 
            $jumlah, 
            $mode, 
            $lokasi, 
            $keterangan, 
            $pengguna_id, 
            $user_name
        );
        $log_ins_stmt->execute();

        // Update stok fisik di stok_opname_detail
        // HANYA perbarui keterangan jika user sengaja menginput catatan (bukan teks otomatis 'Input langsung tabel')
        if ($keterangan !== '' && $keterangan !== 'Input langsung tabel') {
            $upd_sql = "UPDATE stok_opname_detail 
                        SET stok_fisik = ?, 
                            keterangan = ?
                        WHERE id = ? AND opname_id = ?";
            $upd_stmt = $conn->prepare($upd_sql);
            $upd_stmt->bind_param("isii", $new_stok_fisik, $keterangan, $opname_detail_id, $opname_id);
            $upd_stmt->execute();
        } else {
            $upd_sql = "UPDATE stok_opname_detail 
                        SET stok_fisik = ?
                        WHERE id = ? AND opname_id = ?";
            $upd_stmt = $conn->prepare($upd_sql);
            $upd_stmt->bind_param("iii", $new_stok_fisik, $opname_detail_id, $opname_id);
            $upd_stmt->execute();
        }

        $conn->commit();

        // Ambil data setelah terupdate (termasuk selisih auto-generated)
        $fresh_sql = "SELECT sod.*, p.nama, p.kode, p.kode_bar, p.satuan_default, p.harga_beli 
                      FROM stok_opname_detail sod 
                      LEFT JOIN produk p ON sod.produk_id = p.id
                      WHERE sod.id = ?";
        $fresh_stmt = $conn->prepare($fresh_sql);
        $fresh_stmt->bind_param("i", $opname_detail_id);
        $fresh_stmt->execute();
        $fresh_detail = $fresh_stmt->get_result()->fetch_assoc();

        // Ambil riwayat log terbaru
        $log_sql = "SELECT id, jumlah, mode, lokasi, keterangan, user_name, DATE_FORMAT(created_at, '%d/%m/%Y %H:%i') as waktu_format
                    FROM stok_opname_scan_log
                    WHERE opname_detail_id = ?
                    ORDER BY id DESC LIMIT 10";
        $log_stmt = $conn->prepare($log_sql);
        $log_stmt->bind_param("i", $opname_detail_id);
        $log_stmt->execute();
        $recent_logs = [];
        $l_res = $log_stmt->get_result();
        while ($l = $l_res->fetch_assoc()) {
            $recent_logs[] = $l;
        }

        $selisih_qty = intval($fresh_detail['selisih'] ?? 0);
        $harga_modal = floatval($fresh_detail['harga_beli'] ?? 0);
        $nominal_selisih = $selisih_qty * $harga_modal;

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Stok fisik berhasil diakumulasikan',
            'data' => [
                'id' => intval($fresh_detail['id']),
                'produk_id' => intval($fresh_detail['produk_id']),
                'nama' => $fresh_detail['nama'] ?? '-',
                'kode' => $fresh_detail['kode'] ?? '-',
                'kode_bar' => $fresh_detail['kode_bar'] ?? '',
                'satuan_default' => $fresh_detail['satuan_default'] ?? 'pcs',
                'stok_sistem' => intval($fresh_detail['stok_sistem']),
                'stok_fisik' => intval($fresh_detail['stok_fisik']),
                'selisih' => $selisih_qty,
                'nominal_selisih' => $nominal_selisih,
                'keterangan' => ($fresh_detail['keterangan'] === 'Input langsung tabel' ? '' : ($fresh_detail['keterangan'] ?? '')),
                'recent_logs' => $recent_logs
            ]
        ]);
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan: ' . $e->getMessage()]);
        exit;
    }
}

// ==========================================
// ACTION: quick_add_product
// Menambahkan produk baru ke sesi opname
// ==========================================
if ($action === 'quick_add_product') {
    $opname_id = intval($_POST['opname_id'] ?? 0);
    $produk_id = intval($_POST['produk_id'] ?? 0);

    if ($opname_id <= 0 || $produk_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Parameter tidak valid']);
        exit;
    }

    // Cek apakah sudah ada di detail
    $check_sql = "SELECT id FROM stok_opname_detail WHERE opname_id = ? AND produk_id = ?";
    $stmt_check = $conn->prepare($check_sql);
    $stmt_check->bind_param("ii", $opname_id, $produk_id);
    $stmt_check->execute();
    $res_check = $stmt_check->get_result();

    if ($res_check->num_rows > 0) {
        $existing_id = $res_check->fetch_assoc()['id'];
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Produk sudah ada dalam daftar opname ini',
            'opname_detail_id' => intval($existing_id)
        ]);
        exit;
    }

    $insert_sql = "INSERT INTO stok_opname_detail (tenant_id, store_id, opname_id, produk_id, nama_produk, stok_sistem)
                   SELECT ?, ?, ?, id, nama, stok FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $stmt_ins = $conn->prepare($insert_sql);
    $stmt_ins->bind_param("iiiiii", $tenantId, $storeId, $opname_id, $produk_id, $tenantId, $storeId);

    if ($stmt_ins->execute()) {
        $new_detail_id = $conn->insert_id;
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Produk berhasil ditambahkan ke sesi opname',
            'opname_detail_id' => intval($new_detail_id)
        ]);
        exit;
    } else {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
        exit;
    }
}

// ==========================================
// ACTION: get_scan_history
// Mengambil log riwayat scan lengkap untuk 1 item detail opname
// ==========================================
if ($action === 'get_scan_history') {
    $opname_detail_id = intval($_POST['opname_detail_id'] ?? ($_GET['opname_detail_id'] ?? 0));

    if ($opname_detail_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Parameter tidak valid']);
        exit;
    }

    $sql = "SELECT sl.*, DATE_FORMAT(sl.created_at, '%d/%m/%Y %H:%i:%s') as waktu_format, p.nama as nama_produk, p.kode as kode_produk
            FROM stok_opname_scan_log sl
            LEFT JOIN produk p ON sl.produk_id = p.id
            WHERE sl.opname_detail_id = ?
            ORDER BY sl.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $opname_detail_id);
    $stmt->execute();
    $res = $stmt->get_result();

    $logs = [];
    while ($row = $res->fetch_assoc()) {
        $logs[] = [
            'id' => intval($row['id']),
            'jumlah' => intval($row['jumlah']),
            'mode' => $row['mode'],
            'lokasi' => $row['lokasi'] ?? '-',
            'keterangan' => $row['keterangan'] ?? '',
            'user_name' => $row['user_name'] ?? 'User',
            'waktu' => $row['waktu_format']
        ];
    }

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => true,
        'logs' => $logs
    ]);
    exit;
}

// ==========================================
// ACTION: list_details (Server-Side Pagination & Search agar tetap cepat untuk ribuan produk)
// ==========================================
if ($action === 'list_details') {
    $opname_id = intval($_GET['opname_id'] ?? ($_POST['opname_id'] ?? 0));
    $page = max(1, intval($_GET['page'] ?? 1));
    $per_page = max(10, min(100, intval($_GET['per_page'] ?? 25)));
    $q = trim((string)($_GET['q'] ?? ''));
    $status_filter = trim((string)($_GET['status'] ?? 'all'));

    if ($opname_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'ID opname tidak valid']);
        exit;
    }

    // 1. Summary aggregate query (cepat, 1 query)
    $sumStmt = $conn->prepare("SELECT
            COUNT(*) AS total_all,
            SUM(CASE WHEN sod.stok_fisik IS NULL THEN 1 ELSE 0 END) AS belum_input,
            SUM(CASE WHEN sod.stok_fisik IS NOT NULL AND sod.selisih != 0 THEN 1 ELSE 0 END) AS ada_selisih,
            COALESCE(SUM(CASE WHEN sod.stok_fisik IS NOT NULL THEN sod.selisih * COALESCE(p.harga_beli, 0) ELSE 0 END), 0) AS total_selisih_rp
        FROM stok_opname_detail sod
        LEFT JOIN produk p ON sod.produk_id = p.id
        WHERE sod.opname_id = ? AND sod.tenant_id = ? AND sod.store_id = ?");
    $summary = ['total_all' => 0, 'belum_input' => 0, 'ada_selisih' => 0, 'total_selisih_rp' => 0.0];
    if ($sumStmt) {
        $sumStmt->bind_param("iii", $opname_id, $tenantId, $storeId);
        $sumStmt->execute();
        $sr = $sumStmt->get_result()->fetch_assoc();
        if ($sr) {
            $summary = [
                'total_all' => (int)($sr['total_all'] ?? 0),
                'belum_input' => (int)($sr['belum_input'] ?? 0),
                'ada_selisih' => (int)($sr['ada_selisih'] ?? 0),
                'total_selisih_rp' => (float)($sr['total_selisih_rp'] ?? 0),
            ];
        }
        $sumStmt->close();
    }

    // 2. Build filtered WHERE
    $where = ["sod.opname_id = ?", "sod.tenant_id = ?", "sod.store_id = ?"];
    $types = "iii";
    $params = [$opname_id, $tenantId, $storeId];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = "(p.nama LIKE ? OR p.kode LIKE ? OR p.kode_bar LIKE ?)";
        $types .= "sss";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if ($status_filter === 'unfilled') {
        $where[] = "sod.stok_fisik IS NULL";
    } elseif ($status_filter === 'diff') {
        $where[] = "sod.stok_fisik IS NOT NULL AND sod.selisih != 0";
    } elseif ($status_filter === 'filled') {
        $where[] = "sod.stok_fisik IS NOT NULL";
    }

    $whereSql = implode(' AND ', $where);

    // 3. Count matching rows
    $cntSql = "SELECT COUNT(*) AS total FROM stok_opname_detail sod LEFT JOIN produk p ON sod.produk_id = p.id WHERE {$whereSql}";
    $cntStmt = $conn->prepare($cntSql);
    $cntStmt->bind_param($types, ...$params);
    $cntStmt->execute();
    $total = (int)($cntStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $cntStmt->close();

    $totalPages = max(1, (int)ceil($total / $per_page));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $per_page;

    // 4. Fetch ONLY current page rows (25 rows)
    $listSql = "SELECT sod.id, sod.opname_id, sod.produk_id, sod.stok_sistem, sod.stok_fisik, sod.selisih, sod.keterangan,
                       COALESCE(NULLIF(p.nama, ''), sod.nama_produk, '-') AS nama,
                       COALESCE(p.kode, '-') AS kode,
                       COALESCE(p.kode_bar, '') AS kode_bar,
                       COALESCE(p.satuan_default, 'pcs') AS satuan_default,
                       COALESCE(p.harga_beli, 0) AS harga_beli,
                       COALESCE(sl.log_count, 0) AS log_count
                FROM stok_opname_detail sod
                LEFT JOIN produk p ON sod.produk_id = p.id
                LEFT JOIN (
                    SELECT opname_detail_id, COUNT(*) AS log_count
                    FROM stok_opname_scan_log
                    WHERE opname_id = ?
                    GROUP BY opname_detail_id
                ) sl ON sl.opname_detail_id = sod.id
                WHERE {$whereSql}
                ORDER BY nama ASC
                LIMIT ? OFFSET ?";
    $listTypes = "i" . $types . "ii";
    $listParams = array_merge([$opname_id], $params, [$per_page, $offset]);
    $listStmt = $conn->prepare($listSql);
    $listStmt->bind_param($listTypes, ...$listParams);
    $listStmt->execute();
    $res = $listStmt->get_result();

    $items = [];
    while ($r = $res->fetch_assoc()) {
        $items[] = [
            'id' => (int)$r['id'],
            'opname_id' => (int)$r['opname_id'],
            'produk_id' => (int)$r['produk_id'],
            'nama' => (string)$r['nama'],
            'kode' => (string)$r['kode'],
            'kode_bar' => (string)$r['kode_bar'],
            'satuan_default' => (string)$r['satuan_default'],
            'harga_beli' => (float)$r['harga_beli'],
            'stok_sistem' => (int)$r['stok_sistem'],
            'stok_fisik' => $r['stok_fisik'] !== null ? (int)$r['stok_fisik'] : null,
            'selisih' => (int)($r['selisih'] ?? 0),
            'keterangan' => ($r['keterangan'] === 'Input langsung tabel' ? '' : (string)($r['keterangan'] ?? '')),
            'log_count' => (int)$r['log_count'],
        ];
    }
    $listStmt->close();

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => true,
        'items' => $items,
        'pagination' => [
            'page' => $page,
            'per_page' => $per_page,
            'total' => $total,
            'total_pages' => $totalPages,
            'from' => $total > 0 ? ($offset + 1) : 0,
            'to' => min($offset + $per_page, $total),
        ],
        'summary' => $summary,
    ]);
    exit;
}

if (ob_get_length()) ob_clean();
echo json_encode(['success' => false, 'message' => 'Action tidak valid']);
exit;
?>

