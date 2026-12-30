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
require_once dirname(__DIR__, 2) . '/helpers/creator_identity_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/license_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/csrf_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/transfer_helper.php';

// Check menu access untuk pengiriman_antar_toko
enforceMenuAccess($conn, 'pengiriman_antar_toko');
enforceWritableLicense($conn, true);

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
    return getAuthenticatedCreatorUserId($conn);
}

// Enforce menu access - izinkan user jika memiliki akses ke menu 'pengiriman_antar_toko'
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
enforceMenuAccess($conn, 'pengiriman_antar_toko');

$action = $_GET['action'] ?? $_POST['action'] ?? null;

function delivery_has_price_shipping_columns($conn) {
    static $checked = null;
    if ($checked !== null) return $checked;
    try {
        $r1 = $conn->query("SHOW COLUMNS FROM pengiriman_antar_toko LIKE 'metode_harga'");
        $r2 = $conn->query("SHOW COLUMNS FROM pengiriman_antar_toko LIKE 'ongkos_kirim'");
        $checked = ($r1 && $r1->num_rows > 0 && $r2 && $r2->num_rows > 0);
        return $checked;
    } catch (Throwable $e) {
        $checked = false;
        return false;
    }
}

try {
    $has_price_shipping_cols = delivery_has_price_shipping_columns($conn);
    $supports_extended_detail = pengiriman_detail_supports_extended_columns($conn);
    $user_id = get_current_user_id($conn);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== 'cancel') {
        $isAjaxReq = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        verifyCsrfOrDie($isAjaxReq);
    }

    if ($action === 'delete') {
        // Hapus pengiriman (batalkan pengiriman yang belum diterima)
        $pengiriman_id = intval($_GET['id'] ?? 0);
        
        $tenantId = requireValidTenantContext(false);
        $storeId = getCurrentStoreId();

        // Cek status pengiriman dan get data for logging
        $check_query = "SELECT nomor_pengiriman, toko_asal, toko_tujuan, status FROM pengiriman_antar_toko WHERE id = ? AND tenant_id = ? AND (store_id = ? OR source_store_id = ?)";
        $stmt = prepare_or_throw($conn, $check_query, 'Cek status pengiriman');
        $stmt->bind_param("iiii", $pengiriman_id, $tenantId, $storeId, $storeId);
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
        
        // Hapus detail pengiriman (scoped to tenant & store)
        $delete_detail = "DELETE FROM pengiriman_antar_toko_detail WHERE pengiriman_id = ? AND tenant_id = ? AND store_id = ?";
        $stmt = prepare_or_throw($conn, $delete_detail, 'Hapus detail pengiriman');
        $stmt->bind_param("iii", $pengiriman_id, $tenantId, $storeId);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus detail pengiriman: " . $stmt->error);
        }
        
        // Hapus pengiriman (scoped to tenant & active source store)
        $delete_pengiriman = "DELETE FROM pengiriman_antar_toko WHERE id = ? AND tenant_id = ? AND (store_id = ? OR source_store_id = ?)";
        $stmt = prepare_or_throw($conn, $delete_pengiriman, 'Hapus data pengiriman');
        $stmt->bind_param("iiii", $pengiriman_id, $tenantId, $storeId, $storeId);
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
            $tenantId = requireValidTenantContext(true);
            $storeId = getCurrentStoreId();
            $chk = $conn->prepare("SELECT * FROM pengiriman_antar_toko WHERE id = ? AND tenant_id = ? AND (store_id = ? OR source_store_id = ?) FOR UPDATE");
            $chk->bind_param('iiii', $pengiriman_id, $tenantId, $storeId, $storeId);
            $chk->execute();
            $deliv = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$deliv) throw new Exception('Pengiriman tidak ditemukan.');
            if ($deliv['status'] === 'Dibatalkan') throw new Exception('Pengiriman #' . $deliv['nomor_pengiriman'] . ' sudah dibatalkan sebelumnya.');
            if (in_array((string)$deliv['status'], ['Diterima', 'Diterima Sebagian'], true)) {
                throw new Exception('Pengiriman #' . $deliv['nomor_pengiriman'] . ' sudah diterima oleh toko tujuan dan tidak dapat dibatalkan. Gunakan mekanisme retur/penyesuaian stok untuk koreksi.');
            }

            $dStmt = $conn->prepare("SELECT * FROM pengiriman_antar_toko_detail WHERE pengiriman_id = ? AND tenant_id = ?");
            $dStmt->bind_param('ii', $pengiriman_id, $tenantId);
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
                    if ($pid > 0 && $qtyKonv > 0) {
                        $lockProd = prepare_or_throw($conn, "SELECT stok, COALESCE(satuan_default,'pcs') AS sat FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE", 'Lock produk batal pengiriman');
                        $lockProd->bind_param('iii', $pid, $tenantId, $storeId);
                        $lockProd->execute();
                        $sRes = $lockProd->get_result()->fetch_assoc();
                        $lockProd->close();

                        $upS = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                        $upS->bind_param('diii', $qtyKonv, $pid, $tenantId, $storeId);
                        $upS->execute();
                        $upS->close();
                        $newStok = isset($sRes['stok']) ? ((float)$sRes['stok'] + $qtyKonv) : $qtyKonv;
                        logStockMutation($conn, $pid, 'penyesuaian_stok', $deliv['nomor_pengiriman'], $qtyKonv, 0, $newStok, (string)($dr['satuan'] ?? ($sRes['sat'] ?? 'pcs')), "Batal Pengiriman #{$deliv['nomor_pengiriman']}: {$reason}", $auth['user_id'], $auth['display_name']);
                        $restored++;
                    }
                }
            }

            $up = $conn->prepare("UPDATE pengiriman_antar_toko SET status = 'Dibatalkan', cancelled_at = NOW(), cancelled_by = ?, cancelled_by_name = ?, cancel_reason = ?, diupdate_pada = NOW() WHERE id = ? AND tenant_id = ? AND (store_id = ? OR source_store_id = ?)");
            $up->bind_param('issiiii', $auth['user_id'], $auth['display_name'], $reason, $pengiriman_id, $tenantId, $storeId, $storeId);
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
    } elseif ($action === 'confirm_send') {
        header('Content-Type: application/json; charset=utf-8');
        $raw = json_decode(file_get_contents('php://input'), true);
        if (!is_array($raw)) $raw = $_POST;
        $pengiriman_id = intval($raw['id'] ?? ($_GET['id'] ?? 0));
        if ($pengiriman_id <= 0) {
            http_response_code(400);
            exit(json_encode(['success' => false, 'message' => 'ID pengiriman tidak valid.']));
        }
        $conn->begin_transaction();
        try {
            $tenantId = (int)requireValidTenantContext(true);
            $storeId = (int)getCurrentStoreId();
            $chk = prepare_or_throw($conn, "SELECT * FROM pengiriman_antar_toko WHERE id = ? AND tenant_id = ? AND (store_id = ? OR source_store_id = ?) FOR UPDATE", 'Lock pengiriman');
            $chk->bind_param('iiii', $pengiriman_id, $tenantId, $storeId, $storeId);
            $chk->execute();
            $deliv = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$deliv) throw new Exception('Pengiriman tidak ditemukan pada toko aktif.');
            if ($deliv['status'] !== 'Draft') throw new Exception('Hanya pengiriman berstatus Draft yang dapat dikonfirmasi kirim (status saat ini: ' . $deliv['status'] . ').');

            $dStmt = prepare_or_throw($conn, "SELECT * FROM pengiriman_antar_toko_detail WHERE pengiriman_id = ? AND tenant_id = ? ORDER BY id ASC", 'Ambil detail draft');
            $dStmt->bind_param('ii', $pengiriman_id, $tenantId);
            $dStmt->execute();
            $dRows = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $dStmt->close();
            if (empty($dRows)) throw new Exception('Pengiriman tidak memiliki item barang.');

            $needed = [];
            foreach ($dRows as $dr) {
                $pid = (int)$dr['produk_id'];
                $qKonv = (float)($dr['jumlah_konversi'] ?? 0);
                if ($qKonv <= 0) {
                    $qKonv = (float)($dr['jumlah'] ?? 0) * max(0.001, (float)($dr['konversi_satuan'] ?? 1));
                }
                $needed[$pid] = ($needed[$pid] ?? 0.0) + $qKonv;
            }
            ksort($needed);

            $locked = [];
            foreach ($needed as $pid => $needQty) {
                $pLk = prepare_or_throw($conn, "SELECT id, nama, stok, COALESCE(satuan_default,'pcs') AS sat FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE", 'Lock produk konfirmasi');
                $pLk->bind_param('iii', $pid, $tenantId, $storeId);
                $pLk->execute();
                $pRow = $pLk->get_result()->fetch_assoc();
                $pLk->close();
                if (!$pRow) throw new Exception("Produk ID {$pid} tidak ditemukan di toko pengirim.");
                if ((float)$pRow['stok'] + 0.0001 < $needQty) {
                    throw new Exception("Stok \"{$pRow['nama']}\" tidak mencukupi (tersedia: {$pRow['stok']}, dibutuhkan: {$needQty}).");
                }
                $locked[$pid] = $pRow;
            }

            $hasLogTbl = table_exists($conn, 'log_pengurangan_stok');
            $actorName = resolveCreatorDisplayName($_SESSION['username'] ?? '');
            foreach ($dRows as $dr) {
                $pid = (int)$dr['produk_id'];
                $qKonv = (float)($dr['jumlah_konversi'] ?? 0);
                if ($qKonv <= 0) {
                    $qKonv = (float)($dr['jumlah'] ?? 0) * max(0.001, (float)($dr['konversi_satuan'] ?? 1));
                }
                $upS = prepare_or_throw($conn, "UPDATE produk SET stok = stok - ? WHERE id = ? AND tenant_id = ? AND store_id = ?", 'Kurangi stok pengirim');
                $upS->bind_param('diii', $qKonv, $pid, $tenantId, $storeId);
                $upS->execute();
                $upS->close();
                $locked[$pid]['stok'] = (float)$locked[$pid]['stok'] - $qKonv;
                $mutOk = logStockMutation($conn, $pid, 'penyesuaian_stok', $deliv['nomor_pengiriman'], 0, $qKonv, (float)$locked[$pid]['stok'], (string)($dr['satuan'] ?? 'pcs'), "Pengiriman antar toko #{$deliv['nomor_pengiriman']} ({$deliv['toko_asal']} -> {$deliv['toko_tujuan']})", $user_id, $actorName);
                if (!$mutOk) throw new Exception('Gagal mencatat mutasi stok pengiriman.');
                if ($hasLogTbl) {
                    $ketLog = "Pengiriman #{$deliv['nomor_pengiriman']} ke {$deliv['toko_tujuan']}";
                    $insL = prepare_or_throw($conn, "INSERT INTO log_pengurangan_stok (tenant_id, store_id, produk_id, jumlah_dikurangi, alasan, referensi_id, referensi_tipe, keterangan) VALUES (?, ?, ?, ?, 'Pengiriman_Antar_Toko', ?, 'pengiriman_antar_toko', ?)", 'Log pengurangan');
                    $insL->bind_param('iiidis', $tenantId, $storeId, $pid, $qKonv, $pengiriman_id, $ketLog);
                    $insL->execute();
                    $insL->close();
                }
            }

            $hasConfCols = transfer_has_column($conn, 'pengiriman_antar_toko', 'confirmed_at');
            if ($hasConfCols) {
                $upH = prepare_or_throw($conn, "UPDATE pengiriman_antar_toko SET status = 'Dikirim', confirmed_by = ?, confirmed_by_name = ?, confirmed_at = NOW(), diupdate_pada = NOW() WHERE id = ? AND tenant_id = ? AND status = 'Draft'", 'Update status dikirim');
                $upH->bind_param('isii', $user_id, $actorName, $pengiriman_id, $tenantId);
            } else {
                $upH = prepare_or_throw($conn, "UPDATE pengiriman_antar_toko SET status = 'Dikirim', diupdate_pada = NOW() WHERE id = ? AND tenant_id = ? AND status = 'Draft'", 'Update status dikirim');
                $upH->bind_param('ii', $pengiriman_id, $tenantId);
            }
            $upH->execute();
            if ($upH->affected_rows === 0) throw new Exception('Gagal memperbarui status pengiriman (kemungkinan sudah diproses).');
            $upH->close();

            logActivity($conn, $user_id, "Konfirmasi kirim pengiriman #{$deliv['nomor_pengiriman']} ({$deliv['toko_asal']} -> {$deliv['toko_tujuan']})", 'pengiriman_antar_toko', $pengiriman_id);
            $conn->commit();
            exit(json_encode(['success' => true, 'message' => "Pengiriman #{$deliv['nomor_pengiriman']} berhasil dikonfirmasi & stok pengirim telah dikurangi."]));
        } catch (Throwable $e) {
            if ($conn->in_transaction) $conn->rollback();
            http_response_code(400);
            exit(json_encode(['success' => false, 'message' => $e->getMessage()]));
        }
    } elseif ($action === 'get_receive_detail') {
        header('Content-Type: application/json; charset=utf-8');
        $pengiriman_id = intval($_POST['id'] ?? $_GET['id'] ?? 0);
        if ($pengiriman_id <= 0) {
            http_response_code(400);
            exit(json_encode(['success' => false, 'message' => 'ID pengiriman tidak valid.']));
        }
        $tenantId = (int)requireValidTenantContext(true);
        $storeId = (int)getCurrentStoreId();
        $hStmt = prepare_or_throw($conn, "SELECT id, nomor_pengiriman, toko_asal, toko_tujuan, tanggal_pengiriman, status, keterangan, source_store_id, target_store_id FROM pengiriman_antar_toko WHERE id = ? AND tenant_id = ? AND target_store_id = ? LIMIT 1", 'Ambil pengiriman masuk');
        $hStmt->bind_param('iii', $pengiriman_id, $tenantId, $storeId);
        $hStmt->execute();
        $header = $hStmt->get_result()->fetch_assoc();
        $hStmt->close();
        if (!$header) {
            http_response_code(404);
            exit(json_encode(['success' => false, 'message' => 'Data pengiriman masuk tidak ditemukan untuk toko aktif ini.']));
        }
        $kodeExpr = transfer_has_column($conn, 'pengiriman_antar_toko_detail', 'kode_produk_snapshot')
            ? "COALESCE(NULLIF(pd.kode_produk_snapshot, ''), p.kode, p.kode_bar, '')"
            : "COALESCE(p.kode, p.kode_bar, '')";
        $dStmt = prepare_or_throw($conn, "SELECT pd.id, pd.produk_id, {$kodeExpr} AS kode_produk, COALESCE(pd.nama_produk, p.nama, '-') AS nama_produk, pd.jumlah, pd.satuan, COALESCE(pd.konversi_satuan, 1) AS konversi_satuan, COALESCE(pd.jumlah_konversi, pd.jumlah) AS jumlah_konversi, pd.harga_per_unit, pd.subtotal FROM pengiriman_antar_toko_detail pd LEFT JOIN produk p ON pd.produk_id = p.id WHERE pd.pengiriman_id = ? ORDER BY pd.id ASC", 'Ambil detail terima');
        $dStmt->bind_param('i', $pengiriman_id);
        $dStmt->execute();
        $items = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $dStmt->close();
        exit(json_encode(['success' => true, 'pengiriman' => $header, 'items' => $items]));
    } elseif ($action === 'receive') {
        header('Content-Type: application/json; charset=utf-8');
        $raw = json_decode(file_get_contents('php://input'), true);
        if (!is_array($raw)) $raw = $_POST;
        $pengiriman_id = intval($raw['id'] ?? 0);
        $receiveNotes = trim((string)($raw['receive_notes'] ?? ''));
        $receivedItems = [];
        if (is_array($raw['items'] ?? null)) {
            $receivedItems = $raw['items'];
        } elseif (!empty($raw['received_items_json'])) {
            $decodedItems = json_decode((string)$raw['received_items_json'], true);
            if (is_array($decodedItems)) {
                $receivedItems = $decodedItems;
            }
        }
        if ($pengiriman_id <= 0 || empty($receivedItems)) {
            http_response_code(400);
            exit(json_encode(['success' => false, 'message' => 'Data penerimaan barang tidak lengkap.']));
        }

        $conn->begin_transaction();
        try {
            $tenantId = (int)requireValidTenantContext(true);
            $storeId = (int)getCurrentStoreId();

            $chk = prepare_or_throw($conn, "SELECT * FROM pengiriman_antar_toko WHERE id = ? AND tenant_id = ? AND target_store_id = ? FOR UPDATE", 'Lock pengiriman masuk');
            $chk->bind_param('iii', $pengiriman_id, $tenantId, $storeId);
            $chk->execute();
            $deliv = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$deliv) throw new Exception('Pengiriman tidak ditemukan atau toko Anda bukan toko tujuan pengiriman ini.');
            if ($deliv['status'] !== 'Dikirim') {
                throw new Exception('Pengiriman #' . $deliv['nomor_pengiriman'] . ' tidak dapat diterima (status saat ini: ' . $deliv['status'] . ').');
            }

            $srcStoreId = (int)($deliv['source_store_id'] ?: $deliv['store_id']);
            $dStmt = prepare_or_throw($conn, "SELECT * FROM pengiriman_antar_toko_detail WHERE pengiriman_id = ? AND tenant_id = ? ORDER BY id ASC FOR UPDATE", 'Lock detail penerimaan');
            $dStmt->bind_param('ii', $pengiriman_id, $tenantId);
            $dStmt->execute();
            $dRows = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $dStmt->close();
            if (empty($dRows)) throw new Exception('Detail item pengiriman kosong.');

            $qtyByDetailId = [];
            foreach ($receivedItems as $ri) {
                $did = intval($ri['detail_id'] ?? 0);
                $rQty = isset($ri['jumlah_diterima']) && is_numeric($ri['jumlah_diterima']) ? round((float)$ri['jumlah_diterima'], 3) : -1;
                if ($did > 0) $qtyByDetailId[$did] = $rQty;
            }

            $hasRecvDetCols = transfer_has_column($conn, 'pengiriman_antar_toko_detail', 'jumlah_diterima')
                && transfer_has_column($conn, 'pengiriman_antar_toko_detail', 'target_produk_id');
            $actorName = resolveCreatorDisplayName($_SESSION['username'] ?? '');
            $hasPartial = false;
            $createdProductsCount = 0;

            foreach ($dRows as $dr) {
                $did = (int)$dr['id'];
                $sentQty = round((float)$dr['jumlah'], 3);
                $konv = (float)($dr['konversi_satuan'] ?? 1);
                if ($konv <= 0) $konv = 1.0;

                if (!array_key_exists($did, $qtyByDetailId)) {
                    throw new Exception("Jumlah diterima untuk item \"{$dr['nama_produk']}\" wajib diisi.");
                }
                $recvQty = $qtyByDetailId[$did];
                if ($recvQty < 0 || $recvQty > $sentQty + 0.0001) {
                    throw new Exception("Jumlah diterima untuk \"{$dr['nama_produk']}\" harus antara 0 dan {$sentQty}.");
                }
                $selisihQty = round($sentQty - $recvQty, 3);
                if ($selisihQty > 0.0005) {
                    $hasPartial = true;
                }
                $recvKonv = round($recvQty * $konv, 3);

                $targetPid = null;
                if ($recvKonv > 0) {
                    $resolved = transfer_resolve_or_create_target_product($conn, $tenantId, $srcStoreId, $storeId, $dr);
                    $targetPid = (int)$resolved['produk_id'];
                    if (!empty($resolved['created'])) $createdProductsCount++;

                    $pLk = prepare_or_throw($conn, "SELECT stok FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE", 'Lock produk penerima');
                    $pLk->bind_param('iii', $targetPid, $tenantId, $storeId);
                    $pLk->execute();
                    $pCur = $pLk->get_result()->fetch_assoc();
                    $pLk->close();
                    if (!$pCur) throw new Exception("Gagal mengunci produk penerima ID #{$targetPid}.");

                    $newStok = round((float)$pCur['stok'] + $recvKonv, 3);
                    $upP = prepare_or_throw($conn, "UPDATE produk SET stok = ? WHERE id = ? AND tenant_id = ? AND store_id = ?", 'Tambah stok penerima');
                    $upP->bind_param('diii', $newStok, $targetPid, $tenantId, $storeId);
                    $upP->execute();
                    $upP->close();

                    $mutNote = "Penerimaan Transfer #{$deliv['nomor_pengiriman']} dari {$deliv['toko_asal']}" . ($selisihQty > 0.0005 ? " (Selisih: {$selisihQty} {$dr['satuan']})" : "");
                    $mutOk = logStockMutation($conn, $targetPid, 'penyesuaian_stok', $deliv['nomor_pengiriman'], $recvKonv, 0, $newStok, (string)($dr['satuan'] ?? 'pcs'), $mutNote, $user_id, $actorName);
                    if (!$mutOk) throw new Exception("Gagal mencatat mutasi stok penerimaan untuk {$dr['nama_produk']}.");
                }

                if ($hasRecvDetCols) {
                    $upD = prepare_or_throw($conn, "UPDATE pengiriman_antar_toko_detail SET target_produk_id = ?, jumlah_diterima = ?, jumlah_diterima_konversi = ?, selisih_qty = ? WHERE id = ? AND pengiriman_id = ?", 'Update detail penerimaan');
                    $upD->bind_param('idddii', $targetPid, $recvQty, $recvKonv, $selisihQty, $did, $pengiriman_id);
                    $upD->execute();
                    $upD->close();
                }
            }

            $finalStatus = $hasPartial ? 'Diterima Sebagian' : 'Diterima';
            $hasRecvHdrCols = transfer_has_column($conn, 'pengiriman_antar_toko', 'received_at');
            if ($hasRecvHdrCols) {
                $upH = prepare_or_throw($conn, "UPDATE pengiriman_antar_toko SET status = ?, received_by = ?, received_by_name = ?, received_at = NOW(), receive_notes = ?, diupdate_pada = NOW() WHERE id = ? AND tenant_id = ? AND target_store_id = ? AND status = 'Dikirim'", 'Update status penerimaan');
                $upH->bind_param('sissiii', $finalStatus, $user_id, $actorName, $receiveNotes, $pengiriman_id, $tenantId, $storeId);
            } else {
                $upH = prepare_or_throw($conn, "UPDATE pengiriman_antar_toko SET status = ?, diupdate_pada = NOW() WHERE id = ? AND tenant_id = ? AND target_store_id = ? AND status = 'Dikirim'", 'Update status penerimaan');
                $upH->bind_param('siii', $finalStatus, $pengiriman_id, $tenantId, $storeId);
            }
            $upH->execute();
            if ($upH->affected_rows === 0) throw new Exception('Pengiriman sudah diproses oleh request lain.');
            $upH->close();

            $extraMsg = $createdProductsCount > 0 ? " ({$createdProductsCount} produk baru otomatis dibuat di toko Anda)" : "";
            logActivity($conn, $user_id, "TERIMA PENGIRIMAN #{$deliv['nomor_pengiriman']} ({$finalStatus}) dari {$deliv['toko_asal']}{$extraMsg}", 'pengiriman_antar_toko', $pengiriman_id);
            $conn->commit();
            exit(json_encode([
                'success' => true,
                'status' => $finalStatus,
                'created_products' => $createdProductsCount,
                'message' => "Pengiriman #{$deliv['nomor_pengiriman']} berhasil dikonfirmasi ({$finalStatus}).{$extraMsg}"
            ]));
        } catch (Throwable $e) {
            if ($conn->in_transaction) $conn->rollback();
            http_response_code(400);
            exit(json_encode(['success' => false, 'message' => $e->getMessage()]));
        }
    }
    else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Buat pengiriman baru (Draft atau langsung Dikirim)
        $tenantIdPre = (int)requireValidTenantContext(false);
        $storeIdPre = (int)getCurrentStoreId();
        $targetStoreId = intval($_POST['target_store_id'] ?? 0);
        $saveMode = strtolower(trim((string)($_POST['save_mode'] ?? 'send')));
        if (!in_array($saveMode, ['draft', 'send'], true)) {
            $saveMode = 'send';
        }
        $tanggal_pengiriman = $_POST['tanggal_pengiriman'] ?? date('Y-m-d');
        $keterangan = $_POST['keterangan'] ?? '';
        $items_raw = $_POST['items_json'] ?? '[]';
        $user_id = get_current_user_id($conn);

        if ($targetStoreId <= 0) {
            throw new Exception("Toko tujuan wajib dipilih.");
        }
        if ($targetStoreId === $storeIdPre) {
            throw new Exception("Toko tujuan tidak boleh sama dengan toko asal.");
        }

        // Validasi toko asal & toko tujuan langsung dari tabel stores milik tenant aktif
        $tenantStores = function_exists('getTenantStores') ? getTenantStores($conn, $tenantIdPre) : [];
        $sourceStoreRow = null;
        $targetStoreRow = null;
        foreach ($tenantStores as $ts) {
            if ((int)($ts['is_active'] ?? 1) !== 1 || (int)($ts['is_archived'] ?? 0) === 1) {
                continue;
            }
            if ((int)$ts['id'] === $storeIdPre) {
                $sourceStoreRow = $ts;
            } elseif ((int)$ts['id'] === $targetStoreId) {
                $targetStoreRow = $ts;
            }
        }
        if (!$sourceStoreRow) {
            throw new Exception("Toko pengirim tidak valid atau nonaktif.");
        }
        if (!$targetStoreRow) {
            throw new Exception("Toko tujuan tidak ditemukan, nonaktif, diarsipkan, atau bukan milik tenant Anda.");
        }
        $toko_asal = trim((string)$sourceStoreRow['store_name']);
        $toko_tujuan = trim((string)$targetStoreRow['store_name']);
        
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

        $metode_harga = trim((string)($_POST['metode_harga'] ?? 'harga_modal'));
        if (!in_array($metode_harga, ['harga_modal', 'harga_jual'], true)) {
            throw new Exception("Metode harga tidak valid. Pilih Harga Modal atau Harga Jual.");
        }

        $ongkos_kirim_raw = $_POST['ongkos_kirim'] ?? '0';
        if ($ongkos_kirim_raw === '' || $ongkos_kirim_raw === null) {
            $ongkos_kirim_raw = '0';
        }
        if (!is_numeric($ongkos_kirim_raw)) {
            throw new Exception("Ongkos kirim harus berupa angka yang valid.");
        }
        $ongkos_kirim = round((float)$ongkos_kirim_raw, 2);
        if ($ongkos_kirim < 0) {
            throw new Exception("Ongkos kirim tidak boleh bernilai negatif.");
        }

        $duplicateFingerprint = hash('sha256', json_encode([
            'module' => 'pengiriman_create',
            'user_id' => $user_id,
            'toko_asal' => trim((string)$toko_asal),
            'toko_tujuan' => trim((string)$toko_tujuan),
            'tanggal_pengiriman' => $tanggal_pengiriman,
            'metode_harga' => $metode_harga,
            'ongkos_kirim' => $ongkos_kirim,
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
        
        // Hitung total kebutuhan stok per produk_id dan total jumlah
        $neededByProduct = [];
        $total_jumlah = 0.0;
        foreach ($items as $item) {
            $produk_id = intval($item['produk_id'] ?? 0);
            $jumlah = floatval($item['jumlah'] ?? 0);
            $konversi_satuan = floatval($item['konversi_satuan'] ?? 1);
            if ($konversi_satuan <= 0) {
                $konversi_satuan = 1;
            }
            $jumlah_konversi = floatval($item['jumlah_konversi'] ?? ($jumlah * $konversi_satuan));
            if ($produk_id <= 0 || $jumlah <= 0 || $jumlah_konversi <= 0) {
                throw new Exception("Data produk atau jumlah pengiriman tidak valid.");
            }
            $neededByProduct[$produk_id] = ($neededByProduct[$produk_id] ?? 0.0) + $jumlah_konversi;
            $total_jumlah += $jumlah_konversi;
        }
        ksort($neededByProduct);

        $conn->begin_transaction();

            $tenantId = requireValidTenantContext(true);
            $storeId = getCurrentStoreId();

        // Validasi stok secara atomik dengan row locking (FOR UPDATE)
        $lockedProducts = [];
        foreach ($neededByProduct as $pid => $totalNeed) {
            $stok_stmt = prepare_or_throw($conn, "SELECT id, nama, kode, kode_bar, stok, harga_beli, harga_jual, COALESCE(satuan_default, 'pcs') AS satuan_default FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE", 'Lock stok produk');
            $stok_stmt->bind_param("iii", $pid, $tenantId, $storeId);
            $stok_stmt->execute();
            $produk_row = $stok_stmt->get_result()->fetch_assoc();
            $stok_stmt->close();
            if (!$produk_row) {
                throw new Exception("Produk dengan ID {$pid} tidak ditemukan.");
            }
            if ($saveMode === 'send' && (float)$produk_row['stok'] + 0.0001 < $totalNeed) {
                throw new Exception("Stok produk \"{$produk_row['nama']}\" tidak cukup untuk pengiriman (tersedia: {$produk_row['stok']}, dibutuhkan: {$totalNeed}).");
            }
            $lockedProducts[$pid] = $produk_row;
        }

        // Generate nomor pengiriman secara atomik di dalam transaksi
        $tanggal_format = date('Ymd', strtotime($tanggal_pengiriman));
        $pgr_prefix = 'PGR' . $tanggal_format;
        $like_pgr = $pgr_prefix . '%';
        $max_stmt = prepare_or_throw($conn, "SELECT MAX(nomor_pengiriman) AS max_no FROM pengiriman_antar_toko WHERE tenant_id = ? AND nomor_pengiriman LIKE ? FOR UPDATE", 'Hitung nomor pengiriman');
        $max_stmt->bind_param("is", $tenantId, $like_pgr);
        $max_stmt->execute();
        $max_row = $max_stmt->get_result()->fetch_assoc();
        $max_stmt->close();
        $next_seq = 1;
        if (!empty($max_row['max_no']) && preg_match('/(\d{4})$/', (string)$max_row['max_no'], $m)) {
            $next_seq = ((int)$m[1]) + 1;
        }
        $nomor_pengiriman = $pgr_prefix . str_pad($next_seq, 4, '0', STR_PAD_LEFT);
        $initialStatus = ($saveMode === 'draft') ? 'Draft' : 'Dikirim';
        $actorName = resolveCreatorDisplayName($_SESSION['username'] ?? '');
        $hasConfColsCreate = transfer_has_column($conn, 'pengiriman_antar_toko', 'confirmed_at');

        // Insert pengiriman dengan source_store_id & target_store_id
        if ($has_price_shipping_cols) {
            if ($hasConfColsCreate && $initialStatus === 'Dikirim') {
                $insert_pengiriman = "INSERT INTO pengiriman_antar_toko 
                                     (tenant_id, store_id, source_store_id, target_store_id, nomor_pengiriman, toko_asal, toko_tujuan, tanggal_pengiriman, total_jumlah, metode_harga, ongkos_kirim, keterangan, dibuat_oleh, confirmed_by, confirmed_by_name, confirmed_at, status) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'Dikirim')";
                $stmt = prepare_or_throw($conn, $insert_pengiriman, 'Simpan header pengiriman');
                $stmt->bind_param("iiiissssdsdsiiss", $tenantId, $storeId, $storeId, $targetStoreId, $nomor_pengiriman, $toko_asal, $toko_tujuan, $tanggal_pengiriman, $total_jumlah, $metode_harga, $ongkos_kirim, $keterangan, $user_id, $user_id, $actorName);
            } else {
                $insert_pengiriman = "INSERT INTO pengiriman_antar_toko 
                                     (tenant_id, store_id, source_store_id, target_store_id, nomor_pengiriman, toko_asal, toko_tujuan, tanggal_pengiriman, total_jumlah, metode_harga, ongkos_kirim, keterangan, dibuat_oleh, status) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = prepare_or_throw($conn, $insert_pengiriman, 'Simpan header pengiriman');
                $stmt->bind_param("iiiissssdsdsis", $tenantId, $storeId, $storeId, $targetStoreId, $nomor_pengiriman, $toko_asal, $toko_tujuan, $tanggal_pengiriman, $total_jumlah, $metode_harga, $ongkos_kirim, $keterangan, $user_id, $initialStatus);
            }
        } else {
            $insert_pengiriman = "INSERT INTO pengiriman_antar_toko 
                                 (tenant_id, store_id, source_store_id, target_store_id, nomor_pengiriman, toko_asal, toko_tujuan, tanggal_pengiriman, total_jumlah, keterangan, dibuat_oleh, status) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = prepare_or_throw($conn, $insert_pengiriman, 'Simpan header pengiriman');
            $stmt->bind_param("iiiissssdsis", $tenantId, $storeId, $storeId, $targetStoreId, $nomor_pengiriman, $toko_asal, $toko_tujuan, $tanggal_pengiriman, $total_jumlah, $keterangan, $user_id, $initialStatus);
        }
        if (!$stmt->execute()) {
            throw new Exception("Error menyimpan pengiriman: " . $stmt->error);
        }
        
        $pengiriman_id = $conn->insert_id;
        
        // Insert pengiriman detail dan kurangi stok
        if ($supports_extended_detail) {
            $insert_detail = "INSERT INTO pengiriman_antar_toko_detail
                     (tenant_id, store_id, pengiriman_id, produk_id, nama_produk, jumlah, jumlah_konversi, satuan, satuan_id, konversi_satuan, harga_per_unit, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        } else {
            $insert_detail = "INSERT INTO pengiriman_antar_toko_detail
                     (tenant_id, store_id, pengiriman_id, produk_id, nama_produk, jumlah, satuan, harga_per_unit, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        }
        
        $update_stok = "UPDATE produk SET stok = stok - ? WHERE id = ? AND tenant_id = " . (int)$tenantId . " AND store_id = " . (int)$storeId;
        
        $has_stock_log_table = table_exists($conn, 'log_pengurangan_stok');
        $insert_log = "INSERT INTO log_pengurangan_stok 
                  (tenant_id, store_id, produk_id, jumlah_dikurangi, alasan, referensi_id, referensi_tipe, keterangan) 
                  VALUES (?, ?, ?, ?, 'Pengiriman_Antar_Toko', ?, 'pengiriman_antar_toko', ?)";
        
        foreach ($items as $item) {
            $produk_id = intval($item['produk_id']);
            
            // Get product name for snapshot
            $prod_query = $conn->prepare("SELECT nama FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            $prod_query->bind_param("iii", $produk_id, $tenantId, $storeId);
            $prod_query->execute();
            $prod_result = $prod_query->get_result();
            $prod_data = $prod_result->fetch_assoc();
            $prod_query->close();
            if (!$prod_data) {
                throw new Exception("Produk ID {$produk_id} tidak ditemukan pada toko aktif.");
            }
            $nama_produk = $prod_data['nama'];
            
            $jumlah = floatval($item['jumlah']);
            $satuan = $item['satuan'] ?? 'unit';
            $satuan_id = isset($item['satuan_id']) && $item['satuan_id'] !== '' ? intval($item['satuan_id']) : null;
            $produk_satuan_id = isset($item['produk_satuan_id']) && $item['produk_satuan_id'] !== '' ? intval($item['produk_satuan_id']) : 0;
            $konversi_satuan = floatval($item['konversi_satuan'] ?? 1);
            if ($konversi_satuan <= 0) {
                $konversi_satuan = 1;
            }
            $jumlah_konversi = floatval($item['jumlah_konversi'] ?? ($jumlah * $konversi_satuan));

            // Hitung harga otoritatif server berdasarkan metode_harga dan satuan
            $baseBuy = (float)($lockedProducts[$produk_id]['harga_beli'] ?? 0);
            $baseSell = (float)($lockedProducts[$produk_id]['harga_jual'] ?? 0);
            $unitSellOverride = 0.0;
            if ($produk_satuan_id > 0) {
                $psStmt = $conn->prepare("SELECT ps.harga_jual, COALESCE(ps.konversi_override, s.konversi) AS konv FROM produk_satuan ps JOIN satuan s ON ps.satuan_id = s.id WHERE ps.id = ? AND ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ? LIMIT 1");
                if ($psStmt) {
                    $psStmt->bind_param("iiii", $produk_satuan_id, $produk_id, $tenantId, $storeId);
                    $psStmt->execute();
                    $psRow = $psStmt->get_result()->fetch_assoc();
                    $psStmt->close();
                    if ($psRow) {
                        $unitSellOverride = (float)($psRow['harga_jual'] ?? 0);
                        if ((float)($psRow['konv'] ?? 0) > 0) {
                            $konversi_satuan = (float)$psRow['konv'];
                            $jumlah_konversi = $jumlah * $konversi_satuan;
                        }
                    }
                }
            }
            $serverDefaultPrice = ($metode_harga === 'harga_jual')
                ? ($unitSellOverride > 0 ? round($unitSellOverride) : round($baseSell * $konversi_satuan))
                : round($baseBuy * $konversi_satuan);

            $rawClientPrice = $item['harga_per_unit'] ?? null;
            if ($rawClientPrice !== null && $rawClientPrice !== '' && is_numeric($rawClientPrice)) {
                $harga_per_unit = (float)$rawClientPrice;
                if ($harga_per_unit < 0) {
                    throw new Exception("Harga satuan untuk {$nama_produk} tidak boleh negatif.");
                }
            } else {
                $harga_per_unit = $serverDefaultPrice;
            }
            $subtotal = round($jumlah * $harga_per_unit, 2);
            
            // Insert detail pengiriman (+ snapshot kode/barcode)
            $hasSnapCols = transfer_has_column($conn, 'pengiriman_antar_toko_detail', 'kode_produk_snapshot');
            $snapKode = (string)($lockedProducts[$produk_id]['kode'] ?? '');
            $snapBar = (string)($lockedProducts[$produk_id]['kode_bar'] ?? '');
            if ($supports_extended_detail && $hasSnapCols) {
                $insert_detail_snap = "INSERT INTO pengiriman_antar_toko_detail
                         (tenant_id, store_id, pengiriman_id, produk_id, nama_produk, kode_produk_snapshot, barcode_snapshot, jumlah, jumlah_konversi, satuan, satuan_id, konversi_satuan, harga_per_unit, subtotal)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = prepare_or_throw($conn, $insert_detail_snap, 'Simpan detail pengiriman');
                $stmt->bind_param("iiiisssddsiddd", $tenantId, $storeId, $pengiriman_id, $produk_id, $nama_produk, $snapKode, $snapBar, $jumlah, $jumlah_konversi, $satuan, $satuan_id, $konversi_satuan, $harga_per_unit, $subtotal);
            } else {
                $stmt = prepare_or_throw($conn, $insert_detail, 'Simpan detail pengiriman');
                if ($supports_extended_detail) {
                    $stmt->bind_param("iiiisddsiddd", $tenantId, $storeId, $pengiriman_id, $produk_id, $nama_produk, $jumlah, $jumlah_konversi, $satuan, $satuan_id, $konversi_satuan, $harga_per_unit, $subtotal);
                } else {
                    $stmt->bind_param("iiiisdsdd", $tenantId, $storeId, $pengiriman_id, $produk_id, $nama_produk, $jumlah, $satuan, $harga_per_unit, $subtotal);
                }
            }
            if (!$stmt->execute()) {
                throw new Exception("Error menyimpan detail pengiriman: " . $stmt->error);
            }

            if ($initialStatus === 'Dikirim') {
                // Kurangi stok
                $stmt = prepare_or_throw($conn, $update_stok, 'Update stok produk');
                $stmt->bind_param("di", $jumlah_konversi, $produk_id);
                if (!$stmt->execute()) {
                    throw new Exception("Error mengupdate stok: " . $stmt->error);
                }
                $lockedProducts[$produk_id]['stok'] = (float)$lockedProducts[$produk_id]['stok'] - $jumlah_konversi;
                $stok_sesudah = (float)$lockedProducts[$produk_id]['stok'];

                // Log mutasi stok resmi
                $mutOk = logStockMutation(
                    $conn,
                    $produk_id,
                    'penyesuaian_stok',
                    $nomor_pengiriman,
                    0,
                    $jumlah_konversi,
                    $stok_sesudah,
                    $satuan,
                    "Pengiriman antar toko #{$nomor_pengiriman} ({$toko_asal} -> {$toko_tujuan})",
                    $user_id,
                    resolveCreatorDisplayName($_SESSION['username'] ?? '')
                );
                if (!$mutOk) {
                    throw new Exception("Gagal mencatat riwayat mutasi stok pengiriman.");
                }
                
                // Log pengurangan stok
                if ($has_stock_log_table) {
                    $keterangan_log = "Pengiriman #" . $nomor_pengiriman . " ke " . $toko_tujuan;
                    $stmt = prepare_or_throw($conn, $insert_log, 'Log pengurangan stok');
                    $stmt->bind_param("iiidis", $tenantId, $storeId, $produk_id, $jumlah_konversi, $pengiriman_id, $keterangan_log);
                    $stmt->execute();
                }
            }
        }
        
        // Log aktivitas
        $log_desc = "Tambah pengiriman antar toko - " . $nomor_pengiriman . " dari " . $toko_asal . " ke " . $toko_tujuan;
        logActivity($conn, $user_id, $log_desc, "pengiriman_antar_toko", $pengiriman_id);
        
        $conn->commit();
        
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => $initialStatus === 'Draft'
                ? 'Draft pengiriman berhasil disimpan dengan nomor: ' . $nomor_pengiriman . ' (stok belum dikurangi)'
                : 'Pengiriman berhasil dibuat dengan nomor: ' . $nomor_pengiriman . ' dan stok telah dikurangi'
        ];
        
        // If AJAX request, return JSON with pengiriman data
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            // Get the created pengiriman data for print
            $mhSel = $has_price_shipping_cols ? "COALESCE(NULLIF(pg.metode_harga, ''), 'harga_modal') AS metode_harga, COALESCE(pg.ongkos_kirim, 0) AS ongkos_kirim," : "'harga_modal' AS metode_harga, 0 AS ongkos_kirim,";
            $get_pengiriman = "SELECT pg.id, pg.nomor_pengiriman, pg.toko_asal, pg.toko_tujuan, pg.tanggal_pengiriman, pg.total_jumlah, {$mhSel} pg.keterangan, pg.status,
                                      COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama
                               FROM pengiriman_antar_toko pg
                               LEFT JOIN pengguna u ON pg.dibuat_oleh = u.id
                               WHERE pg.id = ?";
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
