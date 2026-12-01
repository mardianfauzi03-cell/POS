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

// Check menu access untuk retur penjualan
try {
    enforceMenuAccess($conn, 'retur_penjualan');
} catch (Exception $e) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

function ensure_retur_penjualan_columns($conn) {
    $table_check = $conn->query("SHOW TABLES LIKE 'retur_penjualan'");
    if (!$table_check || $table_check->num_rows === 0) {
        return;
    }

    $column_defs = [
        'nama_produk' => "ALTER TABLE retur_penjualan ADD COLUMN nama_produk VARCHAR(255) NULL AFTER produk_id"
    ];

    foreach ($column_defs as $column => $alter_sql) {
        $col_check = $conn->query("SHOW COLUMNS FROM retur_penjualan LIKE '{$column}'");
        if ($col_check && $col_check->num_rows === 0) {
            $conn->query($alter_sql);
        }
    }
}

ensure_retur_penjualan_columns($conn);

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
        $penjualan_id = $item['id'] ?? null;
        $jumlah_retur = $item['jumlah_retur'] ?? 0;
        $harga_satuan = 0;
        
        if (empty($penjualan_id) || empty($jumlah_retur)) {
            $error_messages[] = 'Item tidak lengkap';
            continue;
        }

        // Get sale details
        $stmt = $conn->prepare("SELECT p.nomor_struk, p.produk_id, p.jumlah, p.total, p.nama_pelanggan, pd.nama as nama_produk, p.satuan_digunakan 
                               FROM penjualan p 
                               LEFT JOIN produk pd ON p.produk_id = pd.id 
                               WHERE p.id = ? LIMIT 1");
        $stmt->bind_param('i', $penjualan_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $error_messages[] = 'Transaksi tidak ditemukan untuk ID ' . $penjualan_id;
            continue;
        }

        $sale = $result->fetch_assoc();
        $stmt->close();
        
        // CRITICAL VALIDATION: Check total retur against original sale
        // Get all existing retur for this sales item (both pending and approved)
        $stmt = $conn->prepare("SELECT SUM(jumlah_retur) as total_existing FROM retur_penjualan 
                               WHERE penjualan_id = ? AND status IN ('pending', 'approved')");
        $stmt->bind_param('i', $penjualan_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $existing = $result->fetch_assoc();
        $stmt->close();
        
        $total_existing_retur = (int)($existing['total_existing'] ?? 0);
        $total_all_return = $total_existing_retur + (int)$jumlah_retur;
        
        // Validate total return does not exceed sale quantity
        if ((int)$jumlah_retur > (int)$sale['jumlah']) {
            $error_messages[] = 'Jumlah retur (' . $jumlah_retur . ') melebihi jumlah penjualan (' . $sale['jumlah'] . ')';
            continue;
        }
        
        if ($total_all_return > (int)$sale['jumlah']) {
            $error_messages[] = 'Total retur (' . $total_all_return . ' pcs) melebihi jumlah penjualan asli (' . $sale['jumlah'] . ' pcs). Retur yang sudah ada: ' . $total_existing_retur . ' pcs';
            continue;
        }

        // Harga satuan retur penjualan harus berasal dari data transaksi asli.
        $harga_satuan = ((float)($sale['jumlah'] ?? 0) > 0)
            ? ((float)$sale['total'] / (float)$sale['jumlah'])
            : (float)($sale['total'] ?? 0);

        // Calculate total return
        $total_retur = $jumlah_retur * $harga_satuan;
        $nama_produk_esc = $conn->real_escape_string($sale['nama_produk'] ?? 'Produk');
        $alasan_retur_esc = $conn->real_escape_string($alasan_retur);
        $keterangan_esc = $conn->real_escape_string($keterangan);
        $satuan_digunakan_esc = $conn->real_escape_string($sale['satuan_digunakan'] ?? '');

        // Generate nomor retur - format: RTP + YYYYMMDD + 4 digit sequential
        $today = date('Ymd');
        $count_today = $conn->query("SELECT COUNT(*) as cnt FROM retur_penjualan WHERE DATE(tanggal_retur) = CURDATE()")->fetch_assoc()['cnt'] ?? 0;
        $nomor_retur = 'RTP' . $today . str_pad($count_today + 1, 4, '0', STR_PAD_LEFT);
        
        // Insert new return
        $sql = "INSERT INTO retur_penjualan 
                (nomor_retur, nomor_struk, tanggal_retur, penjualan_id, produk_id, nama_produk, jumlah_retur, satuan_digunakan, 
                 harga_satuan, total_retur, alasan_retur, keterangan, status, diinput_oleh) 
                VALUES 
                ('$nomor_retur', '$sale[nomor_struk]', NOW(), $penjualan_id, '$sale[produk_id]', '$nama_produk_esc', $jumlah_retur, 
                 '$satuan_digunakan_esc', $harga_satuan, $total_retur, '$alasan_retur_esc', '$keterangan_esc', 'pending', " . ($user_id ? $user_id : 'NULL') . ")";
        
        if ($conn->query($sql) === TRUE) {
            $retur_id = $conn->insert_id;
            
            // Update stok produk - RETUR PENJUALAN: stok BERTAMBAH (barang masuk dari customer)
            $update_stok_sql = "UPDATE produk SET stok = stok + $jumlah_retur WHERE id = '$sale[produk_id]'";
            $conn->query($update_stok_sql);

            // Log mutasi stok
            $res_stk = $conn->query("SELECT stok, COALESCE(satuan_default, 'pcs') as satuan FROM produk WHERE id = '$sale[produk_id]'");
            $cur_stk = $res_stk ? $res_stk->fetch_assoc() : null;
            $saldo_retur = $cur_stk ? (float)$cur_stk['stok'] : 0;
            $satuan_retur = $cur_stk['satuan'] ?? ($sale['satuan_digunakan'] ?: 'pcs');
            logStockMutation($conn, $sale['produk_id'], 'retur_penjualan', $nomor_retur, (float)$jumlah_retur, 0, $saldo_retur, $satuan_retur, "Retur penjualan struk: " . $sale['nomor_struk'], $user_id, $_SESSION['username'] ?? 'Kasir');
            
            // Log activity
            if ($user_id) {
                $desc = "Tambah retur penjualan - $nomor_retur untuk struk $sale[nomor_struk] (Rp " . number_format($total_retur, 0, ',', '.') . ") | Stok +$jumlah_retur";
                logActivity($conn, $user_id, $desc, "retur_penjualan", $retur_id);
            }
            $success_count++;
        } else {
            $error_messages[] = 'Gagal menyimpan retur: ' . $conn->error;
        }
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
