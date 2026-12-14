<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/stock_mutation_helper.php';

// Check menu access untuk pengiriman_antar_toko
enforceMenuAccess($conn, 'pengiriman_antar_toko');

function ensure_pengiriman_detail_columns($conn) {
    $table_check = $conn->query("SHOW TABLES LIKE 'pengiriman_antar_toko_detail'");
    if (!$table_check || $table_check->num_rows === 0) {
        return;
    }

    $column_defs = [
        'satuan_id' => "ALTER TABLE pengiriman_antar_toko_detail ADD COLUMN satuan_id INT NULL AFTER satuan",
        'konversi_satuan' => "ALTER TABLE pengiriman_antar_toko_detail ADD COLUMN konversi_satuan DECIMAL(10,3) NOT NULL DEFAULT 1.000 AFTER satuan_id",
        'jumlah_konversi' => "ALTER TABLE pengiriman_antar_toko_detail ADD COLUMN jumlah_konversi DECIMAL(15,3) NOT NULL DEFAULT 0.000 AFTER jumlah",
        'nama_produk' => "ALTER TABLE pengiriman_antar_toko_detail ADD COLUMN nama_produk VARCHAR(255) NULL AFTER produk_id"
    ];

    foreach ($column_defs as $column => $alter_sql) {
        $col_check = $conn->query("SHOW COLUMNS FROM pengiriman_antar_toko_detail LIKE '{$column}'");
        if ($col_check && $col_check->num_rows === 0) {
            $conn->query($alter_sql);
        }
    }
}

function pengiriman_detail_supports_extended_columns($conn) {
    $required = ['satuan_id', 'konversi_satuan', 'jumlah_konversi'];
    foreach ($required as $column) {
        $check = $conn->query("SHOW COLUMNS FROM pengiriman_antar_toko_detail LIKE '{$column}'");
        if (!$check || $check->num_rows === 0) {
            return false;
        }
    }
    return true;
}

function table_exists($conn, $tableName) {
    $safeTable = $conn->real_escape_string($tableName);
    $check = $conn->query("SHOW TABLES LIKE '{$safeTable}'");
    return $check && $check->num_rows > 0;
}

function prepare_or_throw($conn, $sql, $context = 'Query') {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception($context . ' gagal diproses: ' . $conn->error);
    }
    return $stmt;
}

function is_duplicate_submission($moduleKey, $fingerprint, $windowSeconds = 8) {
    if (!isset($_SESSION['_submission_guard']) || !is_array($_SESSION['_submission_guard'])) {
        $_SESSION['_submission_guard'] = [];
    }

    $now = time();
    $last = $_SESSION['_submission_guard'][$moduleKey] ?? null;
    $_SESSION['_submission_guard'][$moduleKey] = ['fingerprint' => $fingerprint, 'time' => $now];

    if (!$last || !isset($last['fingerprint'], $last['time'])) {
        return false;
    }

    return $last['fingerprint'] === $fingerprint && ($now - (int)$last['time']) <= $windowSeconds;
}

function get_current_user_id($conn) {
    $user_id = intval($_SESSION['user_id'] ?? $_SESSION['id'] ?? $_SESSION['pengguna_id'] ?? 0);
    if ($user_id <= 0 && !empty($_SESSION['username'])) {
        $u_stmt = $conn->prepare("SELECT id FROM pengguna WHERE nama_pengguna = ? LIMIT 1");
        if ($u_stmt) {
            $u_stmt->bind_param("s", $_SESSION['username']);
            $u_stmt->execute();
            $u_res = $u_stmt->get_result();
            if ($u_row = $u_res->fetch_assoc()) {
                $user_id = intval($u_row['id']);
                $_SESSION['user_id'] = $user_id;
            }
            $u_stmt->close();
        }
    }
    if ($user_id <= 0) {
        $first_user = $conn->query("SELECT id FROM pengguna ORDER BY id ASC LIMIT 1");
        if ($first_user && ($fu = $first_user->fetch_assoc())) {
            $user_id = intval($fu['id']);
            $_SESSION['user_id'] = $user_id;
        }
    }
    return $user_id > 0 ? $user_id : 1;
}

// Enforce menu access - izinkan user jika memiliki akses ke menu 'pengiriman_antar_toko'
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
enforceMenuAccess($conn, 'pengiriman_antar_toko');

$action = $_GET['action'] ?? $_POST['action'] ?? null;

try {
    ensure_pengiriman_detail_columns($conn);
    $supports_extended_detail = pengiriman_detail_supports_extended_columns($conn);
    $user_id = get_current_user_id($conn);

    if ($action === 'delete') {
        // Hapus pengiriman (batalkan pengiriman yang belum diterima)
        $pengiriman_id = intval($_GET['id'] ?? 0);
        
        // Cek status pengiriman dan get data for logging
        $check_query = "SELECT nomor_pengiriman, toko_asal, toko_tujuan, status FROM pengiriman_antar_toko WHERE id = ?";
        $stmt = prepare_or_throw($conn, $check_query, 'Cek status pengiriman');
        $stmt->bind_param("i", $pengiriman_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $pengiriman = $result->fetch_assoc();
        
        if (!$pengiriman) {
            throw new Exception("Pengiriman tidak ditemukan");
        }
        
        if ($pengiriman['status'] !== 'Draft') {
            throw new Exception("Hanya pengiriman dengan status Draft yang dapat dihapus");
        }
        
        $nomor_pengiriman = $pengiriman['nomor_pengiriman'];
        
        $conn->begin_transaction();
        
        // Hapus detail pengiriman
        $delete_detail = "DELETE FROM pengiriman_antar_toko_detail WHERE pengiriman_id = ?";
        $stmt = prepare_or_throw($conn, $delete_detail, 'Hapus detail pengiriman');
        $stmt->bind_param("i", $pengiriman_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus detail pengiriman: " . $stmt->error);
        }
        
        // Hapus pengiriman
        $delete_pengiriman = "DELETE FROM pengiriman_antar_toko WHERE id = ?";
        $stmt = prepare_or_throw($conn, $delete_pengiriman, 'Hapus data pengiriman');
        $stmt->bind_param("i", $pengiriman_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus pengiriman: " . $stmt->error);
        }
        
        // Log aktivitas
        $log_desc = "Hapus pengiriman antar toko - $nomor_pengiriman";
        logActivity($conn, $user_id, $log_desc, "pengiriman_antar_toko", $pengiriman_id);
        
        $conn->commit();
        
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Pengiriman berhasil dihapus'];
        header("Location: pengiriman_antar_toko.php");
        exit;
    } elseif ($action === 'cancel') {
        header('Content-Type: application/json; charset=utf-8');
        ensureCancelTransactionSchema($conn);
        $auth = verifyAdminForCancellation($conn);
        if (!$auth['ok']) {
            http_response_code($auth['code']);
            echo json_encode(['success' => false, 'message' => $auth['message']]);
            exit;
        }
        $raw = json_decode(file_get_contents('php://input'), true);
        if (!is_array($raw)) $raw = $_POST;
        $pengiriman_id = intval($raw['id'] ?? ($_GET['id'] ?? 0));
        $reason = trim((string)($raw['cancel_reason'] ?? ''));
        if ($pengiriman_id <= 0 || mb_strlen($reason, 'UTF-8') < 3) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'ID pengiriman dan alasan pembatalan (min. 3 karakter) wajib diisi.']);
            exit;
        }
        $conn->begin_transaction();
        try {
            $chk = $conn->prepare("SELECT * FROM pengiriman_antar_toko WHERE id = ? FOR UPDATE");
            $chk->bind_param('i', $pengiriman_id);
            $chk->execute();
            $deliv = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$deliv) throw new Exception('Pengiriman tidak ditemukan.');
            if ($deliv['status'] === 'Dibatalkan') throw new Exception('Pengiriman #' . $deliv['nomor_pengiriman'] . ' sudah dibatalkan sebelumnya.');
            if ($deliv['status'] === 'Diterima') throw new Exception('Pengiriman #' . $deliv['nomor_pengiriman'] . ' sudah diterima oleh toko tujuan.');

            $dStmt = $conn->prepare("SELECT * FROM pengiriman_antar_toko_detail WHERE pengiriman_id = ?");
            $dStmt->bind_param('i', $pengiriman_id);
            $dStmt->execute();
            $dRows = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $dStmt->close();

            $totalNominal = 0.0;
            $restored = 0;
            foreach ($dRows as $dr) {
                $totalNominal += (float)($dr['subtotal'] ?? 0);
                if ($deliv['status'] === 'Dikirim') {
                    $pid = (int)($dr['produk_id'] ?? 0);
                    $qtyKonv = (float)($dr['jumlah_konversi'] ?? 0);
                    if ($qtyKonv <= 0) {
                        $qtyKonv = (float)($dr['jumlah'] ?? 0) * max(0.001, (float)($dr['konversi_satuan'] ?? 1));
                    }
                    $qtyInt = (int)round($qtyKonv);
                    if ($pid > 0 && $qtyInt > 0) {
                        $upS = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ?");
                        $upS->bind_param('ii', $qtyInt, $pid);
                        $upS->execute();
                        $upS->close();
                        $sRes = $conn->query("SELECT stok, COALESCE(satuan_default,'pcs') AS sat FROM produk WHERE id = " . $pid)->fetch_assoc();
                        logStockMutation($conn, $pid, 'penyesuaian_stok', $deliv['nomor_pengiriman'], (float)$qtyInt, 0, (float)($sRes['stok'] ?? 0), (string)($dr['satuan'] ?? ($sRes['sat'] ?? 'pcs')), "Batal Pengiriman #{$deliv['nomor_pengiriman']}: {$reason}", $auth['user_id'], $auth['display_name']);
                        $restored++;
                    }
                }
            }

            $up = $conn->prepare("UPDATE pengiriman_antar_toko SET status = 'Dibatalkan', cancelled_at = NOW(), cancelled_by = ?, cancelled_by_name = ?, cancel_reason = ?, diupdate_pada = NOW() WHERE id = ?");
            $up->bind_param('issi', $auth['user_id'], $auth['display_name'], $reason, $pengiriman_id);
            $up->execute();
            $up->close();

            $revNote = $deliv['status'] === 'Dikirim' ? "Stok dipulihkan ({$restored} item pengiriman)" : "Pengiriman Draft dibatalkan";
            recordTransactionCancellation($conn, 'delivery', $deliv['nomor_pengiriman'], $totalNominal, $reason, $auth['user_id'], $auth['display_name'], $revNote);
            $conn->commit();
            logActivity($conn, $auth['user_id'], "BATAL PENGIRIMAN #{$deliv['nomor_pengiriman']} — Alasan: {$reason} | {$revNote}", 'pengiriman_antar_toko', $pengiriman_id);
            echo json_encode(['success' => true, 'message' => "Pengiriman #{$deliv['nomor_pengiriman']} berhasil dibatalkan. {$revNote}"]);
        } catch (Throwable $ce) {
            $conn->rollback();
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $ce->getMessage()]);
        }
        exit;
    } 
    else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Buat pengiriman baru
        $toko_asal = $_POST['toko_asal'] ?? '';
        $toko_tujuan = $_POST['toko_tujuan'] ?? '';
        $tanggal_pengiriman = $_POST['tanggal_pengiriman'] ?? date('Y-m-d');
        $keterangan = $_POST['keterangan'] ?? '';
        $items_raw = $_POST['items_json'] ?? '[]';
        $user_id = get_current_user_id($conn);
        
        if (!$toko_asal || !$toko_tujuan) {
            throw new Exception("Toko asal dan toko tujuan wajib diisi");
        }
        
        if ($toko_asal === $toko_tujuan) {
            throw new Exception("Toko asal dan toko tujuan harus berbeda");
        }
        
        if (is_array($items_raw)) {
            $items = $items_raw;
            $items_json = json_encode($items);
        } else {
            $items_json = (string)$items_raw;
            $items = json_decode($items_json, true) ?? [];
        }

        if (empty($items)) {
            throw new Exception("Tidak ada produk dalam pengiriman. Silakan tambahkan barang ke daftar pengiriman terlebih dahulu.");
        }

        $duplicateFingerprint = hash('sha256', json_encode([
            'module' => 'pengiriman_create',
            'user_id' => $user_id,
            'toko_asal' => trim((string)$toko_asal),
            'toko_tujuan' => trim((string)$toko_tujuan),
            'tanggal_pengiriman' => $tanggal_pengiriman,
            'keterangan' => trim((string)$keterangan),
            'items_json' => $items_json
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

        if (is_duplicate_submission('pengiriman_create', $duplicateFingerprint)) {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                exit(json_encode([
                    'success' => true,
                    'duplicate_ignored' => true,
                    'message' => 'Permintaan duplikat terdeteksi dan diabaikan.'
                ]));
            }

            $_SESSION['alert'] = [
                'type' => 'warning',
                'message' => 'Permintaan duplikat terdeteksi dan diabaikan.'
            ];
            header("Location: pengiriman_antar_toko.php?tab=list");
            exit;
        }
        
        // Validasi stok sebelum proses
        foreach ($items as $item) {
            $produk_id = intval($item['produk_id']);
            $jumlah = floatval($item['jumlah']);
            $konversi_satuan = floatval($item['konversi_satuan'] ?? 1);
            if ($konversi_satuan <= 0) {
                $konversi_satuan = 1;
            }
            $jumlah_konversi = floatval($item['jumlah_konversi'] ?? ($jumlah * $konversi_satuan));
            
            $stok_query = "SELECT stok FROM produk WHERE id = ?";
            $stmt = prepare_or_throw($conn, $stok_query, 'Cek stok produk');
            $stmt->bind_param("i", $produk_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $produk = $result->fetch_assoc();
            
            if (!$produk || $produk['stok'] < $jumlah_konversi) {
                throw new Exception("Stok produk tidak cukup untuk pengiriman");
            }
        }
        
        // Generate nomor pengiriman
        $tanggal_format = date('Ymd', strtotime($tanggal_pengiriman));
        $nomor_pengiriman = 'PGR' . $tanggal_format;
        
        // Hitung counter untuk hari ini
        $counter_query = "SELECT COUNT(*) as count FROM pengiriman_antar_toko WHERE DATE(tanggal_pengiriman) = ?";
        $stmt = prepare_or_throw($conn, $counter_query, 'Hitung nomor pengiriman');
        $stmt->bind_param("s", $tanggal_pengiriman);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $counter = $row['count'] + 1;
        $nomor_pengiriman .= str_pad($counter, 4, '0', STR_PAD_LEFT);
        
        // Hitung total jumlah
        $total_jumlah = array_reduce($items, function($sum, $item) {
            $jumlah = floatval($item['jumlah'] ?? 0);
            $konversi = floatval($item['konversi_satuan'] ?? 1);
            if ($konversi <= 0) {
                $konversi = 1;
            }
            $jumlah_konversi = floatval($item['jumlah_konversi'] ?? ($jumlah * $konversi));
            return $sum + $jumlah_konversi;
        }, 0);
        
        $conn->begin_transaction();
        
        // Insert pengiriman
        $insert_pengiriman = "INSERT INTO pengiriman_antar_toko 
                             (nomor_pengiriman, toko_asal, toko_tujuan, tanggal_pengiriman, total_jumlah, keterangan, dibuat_oleh, status) 
                             VALUES (?, ?, ?, ?, ?, ?, ?, 'Dikirim')";
        $stmt = prepare_or_throw($conn, $insert_pengiriman, 'Simpan header pengiriman');
        $stmt->bind_param("ssssdsi", $nomor_pengiriman, $toko_asal, $toko_tujuan, $tanggal_pengiriman, $total_jumlah, $keterangan, $user_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menyimpan pengiriman: " . $stmt->error);
        }
        
        $pengiriman_id = $conn->insert_id;
        
        // Insert pengiriman detail dan kurangi stok
        if ($supports_extended_detail) {
            $insert_detail = "INSERT INTO pengiriman_antar_toko_detail
                     (pengiriman_id, produk_id, nama_produk, jumlah, jumlah_konversi, satuan, satuan_id, konversi_satuan, harga_per_unit, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        } else {
            $insert_detail = "INSERT INTO pengiriman_antar_toko_detail
                     (pengiriman_id, produk_id, nama_produk, jumlah, satuan, harga_per_unit, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?)";
        }
        
        $update_stok = "UPDATE produk SET stok = stok - ? WHERE id = ?";
        
        $has_stock_log_table = table_exists($conn, 'log_pengurangan_stok');
        $insert_log = "INSERT INTO log_pengurangan_stok 
                  (produk_id, jumlah_dikurangi, alasan, referensi_id, referensi_tipe, keterangan) 
                  VALUES (?, ?, 'Pengiriman_Antar_Toko', ?, 'pengiriman_antar_toko', ?)";
        
        foreach ($items as $item) {
            $produk_id = intval($item['produk_id']);
            
            // Get product name for snapshot
            $prod_query = $conn->prepare("SELECT nama FROM produk WHERE id = ?");
            $prod_query->bind_param("i", $produk_id);
            $prod_query->execute();
            $prod_result = $prod_query->get_result();
            $prod_data = $prod_result->fetch_assoc();
            $nama_produk = $prod_data['nama'] ?? 'Produk Unknown';
            $prod_query->close();
            
            $jumlah = floatval($item['jumlah']);
            $satuan = $item['satuan'] ?? 'unit';
            $satuan_id = isset($item['satuan_id']) && $item['satuan_id'] !== '' ? intval($item['satuan_id']) : null;
            $konversi_satuan = floatval($item['konversi_satuan'] ?? 1);
            if ($konversi_satuan <= 0) {
                $konversi_satuan = 1;
            }
            $jumlah_konversi = floatval($item['jumlah_konversi'] ?? ($jumlah * $konversi_satuan));
            $harga_per_unit = floatval($item['harga_per_unit']);
            $subtotal = floatval($item['subtotal']);
            
            // Insert detail pengiriman
            $stmt = prepare_or_throw($conn, $insert_detail, 'Simpan detail pengiriman');
            if ($supports_extended_detail) {
                $stmt->bind_param("iisddsiddd", $pengiriman_id, $produk_id, $nama_produk, $jumlah, $jumlah_konversi, $satuan, $satuan_id, $konversi_satuan, $harga_per_unit, $subtotal);
            } else {
                $stmt->bind_param("iisdsdd", $pengiriman_id, $produk_id, $nama_produk, $jumlah, $satuan, $harga_per_unit, $subtotal);
            }
            if (!$stmt->execute()) {
                throw new Exception("Error menyimpan detail pengiriman: " . $stmt->error);
            }
            
            // Kurangi stok
            $stmt = prepare_or_throw($conn, $update_stok, 'Update stok produk');
            $stmt->bind_param("di", $jumlah_konversi, $produk_id);
            if (!$stmt->execute()) {
                throw new Exception("Error mengupdate stok: " . $stmt->error);
            }
            
            // Log pengurangan stok
            if ($has_stock_log_table) {
                $keterangan_log = "Pengiriman #" . $nomor_pengiriman . " ke " . $toko_tujuan;
                $stmt = prepare_or_throw($conn, $insert_log, 'Log pengurangan stok');
                $stmt->bind_param("idis", $produk_id, $jumlah_konversi, $pengiriman_id, $keterangan_log);
                $stmt->execute();
            }
        }
        
        // Log aktivitas
        $log_desc = "Tambah pengiriman antar toko - " . $nomor_pengiriman . " dari " . $toko_asal . " ke " . $toko_tujuan;
        logActivity($conn, $user_id, $log_desc, "pengiriman_antar_toko", $pengiriman_id);
        
        $conn->commit();
        
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => 'Pengiriman berhasil dibuat dengan nomor: ' . $nomor_pengiriman . ' dan stok telah dikurangi'
        ];
        
        // If AJAX request, return JSON with pengiriman data
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            // Get the created pengiriman data for print
            $get_pengiriman = "SELECT id, nomor_pengiriman, toko_asal, toko_tujuan, tanggal_pengiriman, total_jumlah, keterangan 
                              FROM pengiriman_antar_toko WHERE id = ?";
            $stmt = prepare_or_throw($conn, $get_pengiriman, 'Ambil data pengiriman');
            $stmt->bind_param("i", $pengiriman_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $pengiriman_data = $result->fetch_assoc();
            
            // Get detail items
            $detail_items = [];
                $get_detail = "SELECT pd.produk_id, 
                          COALESCE(pd.nama_produk, pr.nama) as nama_produk,
                          pr.kode, pr.harga_beli,
                          pd.jumlah, pd.satuan as satuan_display,
                          pd.harga_per_unit, pd.subtotal 
                      FROM pengiriman_antar_toko_detail pd
                      LEFT JOIN produk pr ON pd.produk_id = pr.id
                      WHERE pd.pengiriman_id = ?";
            $stmt = prepare_or_throw($conn, $get_detail, 'Ambil detail pengiriman');
            $stmt->bind_param("i", $pengiriman_id);
            $stmt->execute();
            $detail_result = $stmt->get_result();
            while ($row = $detail_result->fetch_assoc()) {
                $detail_items[] = $row;
            }
            
            exit(json_encode([
                'success' => true,
                'message' => $_SESSION['alert']['message'],
                'pengiriman' => $pengiriman_data,
                'items' => $detail_items
            ]));
        }
        
        header("Location: pengiriman_antar_toko.php?tab=list");
        exit;
    }

} catch (Exception $e) {
    if ($conn->in_transaction) {
        $conn->rollback();
    }
    
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Error: ' . $e->getMessage()
    ];
    
    // If AJAX request, return JSON
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        http_response_code(500);
        exit(json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]));
    }
    
    header("Location: pengiriman_antar_toko.php");
    exit;
}
?>
