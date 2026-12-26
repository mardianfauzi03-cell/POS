<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/creator_identity_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/license_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/csrf_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'po_barang'
enforceMenuAccess($conn, 'po_barang');
enforceWritableLicense($conn, true);
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';
$reqAction = $_POST['action'] ?? ($_GET['action'] ?? '');
$tenantId = requireValidTenantContext($reqAction === 'cancel');
$storeId = getCurrentStoreId();

function po_resolve_validated_unit(mysqli $conn, int $tenantId, int $storeId, int $productId, int $psId, int $satuanId, string $fallbackSatuan, float $fallbackKonv): array {
    if ($psId > 0) {
        $st = $conn->prepare("SELECT ps.satuan_id, s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) AS konv FROM produk_satuan ps JOIN satuan s ON s.id = ps.satuan_id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id WHERE ps.id = ? AND ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("iiii", $psId, $productId, $tenantId, $storeId);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$r) {
                throw new Exception("Satuan produk tidak valid untuk produk ID {$productId}.");
            }
            $k = (float)($r['konv'] ?? 1);
            return ['satuan_id' => (int)$r['satuan_id'], 'satuan' => (string)$r['nama_satuan'], 'konversi' => ($k > 0 ? $k : 1.0)];
        }
    }
    if ($satuanId > 0) {
        $st = $conn->prepare("SELECT s.id, s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) AS konv FROM satuan s LEFT JOIN produk_satuan ps ON ps.satuan_id = s.id AND ps.produk_id = ? AND ps.tenant_id = s.tenant_id AND ps.store_id = s.store_id WHERE s.id = ? AND s.tenant_id = ? AND s.store_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("iiii", $productId, $satuanId, $tenantId, $storeId);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if ($r) {
                $k = (float)($r['konv'] ?? 1);
                return ['satuan_id' => (int)$r['id'], 'satuan' => (string)$r['nama_satuan'], 'konversi' => ($k > 0 ? $k : 1.0)];
            }
            $satuanId = 0;
        }
    }
    $k = $fallbackKonv > 0 ? $fallbackKonv : 1.0;
    return ['satuan_id' => null, 'satuan' => ($fallbackSatuan !== '' ? $fallbackSatuan : 'unit'), 'konversi' => $k];
}

function po_detail_supports_extended_columns($conn) {
    $required = ['satuan_id', 'konversi_satuan', 'jumlah_konversi'];
    foreach ($required as $column) {
        $check = $conn->query("SHOW COLUMNS FROM po_barang_detail LIKE '{$column}'");
        if (!$check || $check->num_rows === 0) {
            return false;
        }
    }
    return true;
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

// User sudah divalidasi di awal file dengan enforceMenuAccess

$action = $_GET['action'] ?? $_POST['action'] ?? null;

try {
    $supports_extended_detail = po_detail_supports_extended_columns($conn);
    $user_id = get_current_user_id($conn);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== 'cancel') {
        $isAjaxReq = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        verifyCsrfOrDie($isAjaxReq);
    }

    if ($action === 'delete') {
        // Hapus PO (hanya boleh jika masih Draft)
        $po_id = intval($_GET['id'] ?? 0);
        
        // Get PO data for logging
        $get_po_query = "SELECT nomor_po, status FROM po_barang WHERE id = ? AND tenant_id = ? AND store_id = ?";
        $stmt = $conn->prepare($get_po_query);
        $stmt->bind_param("iii", $po_id, $tenantId, $storeId);
        $stmt->execute();
        $result = $stmt->get_result();
        $po_data = $result->fetch_assoc();
        $stmt->close();
        
        if (!$po_data) {
            throw new Exception("PO tidak ditemukan");
        }
        if (($po_data['status'] ?? 'Draft') !== 'Draft') {
            throw new Exception("Hanya PO berstatus Draft yang boleh dihapus. Gunakan Batalkan PO untuk PO aktif.");
        }
        
        $nomor_po = $po_data['nomor_po'];
        
        $conn->begin_transaction();
        
        // Hapus detail PO terlebih dahulu (scoped tenant & store)
        $delete_detail = "DELETE FROM po_barang_detail WHERE po_id = ? AND tenant_id = ? AND store_id = ?";
        $stmt = $conn->prepare($delete_detail);
        $stmt->bind_param("iii", $po_id, $tenantId, $storeId);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus detail PO: " . $stmt->error);
        }
        
        // Hapus PO (scoped tenant & store)
        $delete_po = "DELETE FROM po_barang WHERE id = ? AND tenant_id = ? AND store_id = ?";
        $stmt = $conn->prepare($delete_po);
        $stmt->bind_param("iii", $po_id, $tenantId, $storeId);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus PO: " . $stmt->error);
        }
        
        // Log aktivitas
        $log_desc = "Hapus PO Barang - " . $nomor_po;
        logActivity($conn, $user_id, $log_desc, "po_barang", $po_id);
        
        $conn->commit();
        
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'PO berhasil dihapus'];
        header("Location: po_barang.php");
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
        $po_id = intval($raw['id'] ?? ($_GET['id'] ?? 0));
        $reason = trim((string)($raw['cancel_reason'] ?? ''));
        if ($po_id <= 0 || mb_strlen($reason, 'UTF-8') < 3) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'ID PO dan alasan pembatalan (min. 3 karakter) wajib diisi.']);
            exit;
        }
        $conn->begin_transaction();
        try {
            $chk = $conn->prepare("SELECT id, nomor_po, status, total_harga FROM po_barang WHERE id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
            $chk->bind_param('iii', $po_id, $tenantId, $storeId);
            $chk->execute();
            $po = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$po) throw new Exception('PO tidak ditemukan.');
            if ($po['status'] === 'Cancelled') throw new Exception('PO #' . $po['nomor_po'] . ' sudah dibatalkan sebelumnya.');
            if ($po['status'] === 'Received') throw new Exception('PO #' . $po['nomor_po'] . ' sudah berstatus Received dan tidak dapat dibatalkan dari menu PO.');

            $up = $conn->prepare("UPDATE po_barang SET status = 'Cancelled', cancelled_at = NOW(), cancelled_by = ?, cancelled_by_name = ?, cancel_reason = ?, diupdate_pada = NOW() WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $up->bind_param('issiii', $auth['user_id'], $auth['display_name'], $reason, $po_id, $tenantId, $storeId);
            $up->execute();
            $up->close();

            recordTransactionCancellation($conn, 'po', $po['nomor_po'], (float)($po['total_harga'] ?? 0), $reason, $auth['user_id'], $auth['display_name'], 'Status PO diubah menjadi Cancelled');
            $conn->commit();
            logActivity($conn, $auth['user_id'], "BATAL PO #{$po['nomor_po']} — Alasan: {$reason}", 'po_barang', $po_id);
            echo json_encode(['success' => true, 'message' => "PO #{$po['nomor_po']} berhasil dibatalkan."]);
        } catch (Throwable $ce) {
            $conn->rollback();
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $ce->getMessage()]);
        }
        exit;
    }
    else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $post_action = $_POST['action'] ?? 'create';
        
        if ($post_action === 'update') {
            // Update PO yang sudah ada
            $po_id = intval($_POST['po_id'] ?? 0);
            $supplier_id = intval($_POST['supplier_id'] ?? 0);
            $tanggal_po = $_POST['tanggal_po'] ?? date('Y-m-d');
            $keterangan = $_POST['keterangan'] ?? '';
            $user_id = get_current_user_id($conn);
            
            // Ambil biaya tambahan
            $biaya_sopir = isset($_POST['biaya_sopir']) ? (float)$_POST['biaya_sopir'] : 0;
            $biaya_kuli = isset($_POST['biaya_kuli']) ? (float)$_POST['biaya_kuli'] : 0;
            $dp = isset($_POST['dp']) ? (float)$_POST['dp'] : 0;
            
            $supChk = $conn->prepare("SELECT id FROM pemasok WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            $supChk->bind_param("iii", $supplier_id, $tenantId, $storeId);
            $supChk->execute();
            if (!$supChk->get_result()->fetch_assoc()) {
                $supChk->close();
                throw new Exception("Supplier tidak valid atau bukan milik toko aktif.");
            }
            $supChk->close();

            // Get existing PO first for logging
            $check_query = "SELECT nomor_po FROM po_barang WHERE id = ? AND tenant_id = ? AND store_id = ? AND status = 'Draft'";
            $stmt = $conn->prepare($check_query);
            $stmt->bind_param("iii", $po_id, $tenantId, $storeId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 0) {
                throw new Exception("PO tidak ditemukan atau bukan Draft");
            }
            $po_data = $result->fetch_assoc();
            $nomor_po = $po_data['nomor_po'];
            
            $conn->begin_transaction();
            
            // Collect items from POST
            $produk_ids = $_POST['produk_id'] ?? [];
            $jumlah_arr = $_POST['jumlah'] ?? [];
            $satuan_arr = $_POST['satuan'] ?? [];
            $satuan_id_arr = $_POST['satuan_id'] ?? [];
            $konversi_arr = $_POST['konversi_satuan'] ?? [];
            $jumlah_konversi_arr = $_POST['jumlah_konversi'] ?? [];
            $harga_satuan_arr = $_POST['harga_satuan'] ?? [];
            
            if (empty($produk_ids)) {
                throw new Exception("Minimal harus ada 1 barang dalam PO");
            }
            
            // Calculate total
            $total_harga = 0;
            foreach ($produk_ids as $idx => $pid) {
                $jumlah = floatval($jumlah_arr[$idx] ?? 0);
                $harga = floatval($harga_satuan_arr[$idx] ?? 0);
                $total_harga += ($jumlah * $harga);
            }
            
            // Update PO header
            $update_po = "UPDATE po_barang SET supplier_id = ?, tanggal_po = ?, total_harga = ?, keterangan = ?, biaya_sopir = ?, biaya_kuli = ?, dp = ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
            $stmt = $conn->prepare($update_po);
            $stmt->bind_param("isdsdddiii", $supplier_id, $tanggal_po, $total_harga, $keterangan, $biaya_sopir, $biaya_kuli, $dp, $po_id, $tenantId, $storeId);
            if (!$stmt->execute()) {
                throw new Exception("Error mengupdate PO: " . $stmt->error);
            }
            
            // Delete existing detail (scoped to tenant & store)
            $delete_detail = "DELETE FROM po_barang_detail WHERE po_id = ? AND tenant_id = ? AND store_id = ?";
            $stmt = $conn->prepare($delete_detail);
            $stmt->bind_param("iii", $po_id, $tenantId, $storeId);
            if (!$stmt->execute()) {
                throw new Exception("Error menghapus detail lama: " . $stmt->error);
            }
            
            // Insert new details
            if ($supports_extended_detail) {
                $insert_detail = "INSERT INTO po_barang_detail (tenant_id, store_id, po_id, produk_id, nama_produk, jumlah, jumlah_konversi, satuan, satuan_id, konversi_satuan, harga_satuan, subtotal)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            } else {
                $insert_detail = "INSERT INTO po_barang_detail (tenant_id, store_id, po_id, produk_id, nama_produk, jumlah, satuan, harga_satuan, subtotal)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            }
            
            foreach ($produk_ids as $idx => $produk_id) {
                $produk_id = intval($produk_id);
                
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
                
                $jumlah = floatval($jumlah_arr[$idx] ?? 0);
                if ($jumlah <= 0) {
                    throw new Exception("Jumlah PO untuk {$nama_produk} harus lebih dari 0.");
                }
                $uResolved = po_resolve_validated_unit(
                    $conn,
                    $tenantId,
                    $storeId,
                    $produk_id,
                    intval($_POST['produk_satuan_id'][$idx] ?? 0),
                    intval($satuan_id_arr[$idx] ?? 0),
                    trim((string)($satuan_arr[$idx] ?? 'unit')),
                    floatval($konversi_arr[$idx] ?? 1)
                );
                $satuan = $uResolved['satuan'];
                $satuan_id = $uResolved['satuan_id'];
                $konversi_satuan = $uResolved['konversi'];
                $jumlah_konversi = round($jumlah * $konversi_satuan, 3);
                $harga_satuan = floatval($harga_satuan_arr[$idx] ?? 0);
                if ($harga_satuan < 0) {
                    throw new Exception("Harga satuan PO untuk {$nama_produk} tidak boleh negatif.");
                }
                $subtotal = round($jumlah * $harga_satuan, 2);
                
                $stmt = $conn->prepare($insert_detail);
                if ($supports_extended_detail) {
                    $stmt->bind_param("iiiisddsiddd", $tenantId, $storeId, $po_id, $produk_id, $nama_produk, $jumlah, $jumlah_konversi, $satuan, $satuan_id, $konversi_satuan, $harga_satuan, $subtotal);
                } else {
                    $stmt->bind_param("iiiisdsdd", $tenantId, $storeId, $po_id, $produk_id, $nama_produk, $jumlah, $satuan, $harga_satuan, $subtotal);
                }
                if (!$stmt->execute()) {
                    throw new Exception("Error menyimpan detail PO: " . $stmt->error);
                }
            }
            
            // Log aktivitas update PO
            $log_desc = "Edit PO Barang - " . $nomor_po;
            logActivity($conn, $user_id, $log_desc, "po_barang", $po_id);
            
            $conn->commit();
            
            $_SESSION['alert'] = [
                'type' => 'success',
                'message' => 'PO berhasil diupdate'
            ];
            
            header("Location: po_barang.php?tab=list");
            exit;
        }
        
        // Buat PO baru
        $supplier_id = intval($_POST['supplier_id'] ?? 0);
        $tanggal_po = $_POST['tanggal_po'] ?? date('Y-m-d');
        $keterangan = $_POST['keterangan'] ?? '';
        $items_raw = $_POST['items_json'] ?? '[]';
        $user_id = get_current_user_id($conn);
        
        // Ambil biaya tambahan
        $biaya_sopir = isset($_POST['biaya_sopir']) ? (float)$_POST['biaya_sopir'] : 0;
        $biaya_kuli = isset($_POST['biaya_kuli']) ? (float)$_POST['biaya_kuli'] : 0;
        $dp = isset($_POST['dp']) ? (float)$_POST['dp'] : 0;
        
        if ($supplier_id <= 0) {
            throw new Exception("Supplier tidak valid");
        }
        $supChk = $conn->prepare("SELECT id FROM pemasok WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        $supChk->bind_param("iii", $supplier_id, $tenantId, $storeId);
        $supChk->execute();
        if (!$supChk->get_result()->fetch_assoc()) {
            $supChk->close();
            throw new Exception("Supplier tidak valid atau bukan milik toko aktif.");
        }
        $supChk->close();
        
        if (is_array($items_raw)) {
            $items = $items_raw;
            $items_json = json_encode($items);
        } else {
            $items_json = (string)$items_raw;
            $items = json_decode($items_json, true) ?? [];
        }

        if (empty($items)) {
            throw new Exception("Tidak ada produk dalam PO. Silakan tambahkan barang ke daftar PO terlebih dahulu.");
        }

        $duplicateFingerprint = hash('sha256', json_encode([
            'module' => 'po_create',
            'user_id' => $user_id,
            'supplier_id' => $supplier_id,
            'tanggal_po' => $tanggal_po,
            'keterangan' => trim((string)$keterangan),
            'biaya_sopir' => (float)$biaya_sopir,
            'biaya_kuli' => (float)$biaya_kuli,
            'dp' => (float)$dp,
            'items_json' => $items_json
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

        if (is_duplicate_submission('po_create', $duplicateFingerprint)) {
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
            header("Location: po_barang.php?tab=list");
            exit;
        }
        
        // Hitung total harga
        $total_harga = array_reduce($items, function($sum, $item) {
            return $sum + ($item['jumlah'] * $item['harga_satuan']);
        }, 0);
        
        $conn->begin_transaction();

        // Generate nomor PO secara atomik di dalam transaksi
        $tanggal_format = date('Ymd', strtotime($tanggal_po));
        $po_prefix = 'PO' . $tanggal_format;
        $like_po = $po_prefix . '%';
        $max_stmt = $conn->prepare("SELECT MAX(nomor_po) AS max_no FROM po_barang WHERE tenant_id = ? AND store_id = ? AND nomor_po LIKE ? FOR UPDATE");
        $max_stmt->bind_param("iis", $tenantId, $storeId, $like_po);
        $max_stmt->execute();
        $max_row = $max_stmt->get_result()->fetch_assoc();
        $max_stmt->close();
        $next_seq = 1;
        if (!empty($max_row['max_no']) && preg_match('/(\d{4})$/', (string)$max_row['max_no'], $m)) {
            $next_seq = ((int)$m[1]) + 1;
        }
        $nomor_po = $po_prefix . str_pad($next_seq, 4, '0', STR_PAD_LEFT);
        
        // Insert PO
        $insert_po = "INSERT INTO po_barang (tenant_id, store_id, nomor_po, supplier_id, tanggal_po, total_harga, keterangan, dibuat_oleh, status, biaya_sopir, biaya_kuli, dp) 
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Draft', ?, ?, ?)";
        $stmt = $conn->prepare($insert_po);
        $stmt->bind_param("iisisdsiddd", $tenantId, $storeId, $nomor_po, $supplier_id, $tanggal_po, $total_harga, $keterangan, $user_id, $biaya_sopir, $biaya_kuli, $dp);
        if (!$stmt->execute()) {
            throw new Exception("Error menyimpan PO: " . $stmt->error);
        }
        
        $po_id = $conn->insert_id;
        
        // Insert PO detail
        if ($supports_extended_detail) {
            $insert_detail = "INSERT INTO po_barang_detail (tenant_id, store_id, po_id, produk_id, nama_produk, jumlah, jumlah_konversi, satuan, satuan_id, konversi_satuan, harga_satuan, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        } else {
            $insert_detail = "INSERT INTO po_barang_detail (tenant_id, store_id, po_id, produk_id, nama_produk, jumlah, satuan, harga_satuan, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        }
        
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
            
            $jumlah = floatval($item['jumlah'] ?? 0);
            if ($jumlah <= 0) {
                throw new Exception("Jumlah PO untuk {$nama_produk} harus lebih dari 0.");
            }
            $uResolved = po_resolve_validated_unit(
                $conn,
                $tenantId,
                $storeId,
                $produk_id,
                intval($item['produk_satuan_id'] ?? ($item['ps_id'] ?? 0)),
                intval($item['satuan_id'] ?? 0),
                trim((string)($item['satuan'] ?? 'unit')),
                floatval($item['konversi_satuan'] ?? 1)
            );
            $satuan = $uResolved['satuan'];
            $satuan_id = $uResolved['satuan_id'];
            $konversi_satuan = $uResolved['konversi'];
            $jumlah_konversi = round($jumlah * $konversi_satuan, 3);
            $harga_satuan = floatval($item['harga_satuan'] ?? 0);
            if ($harga_satuan < 0) {
                throw new Exception("Harga satuan PO untuk {$nama_produk} tidak boleh negatif.");
            }
            $subtotal = round($jumlah * $harga_satuan, 2);
            
            $stmt = $conn->prepare($insert_detail);
            if ($supports_extended_detail) {
                $stmt->bind_param("iiiisddsiddd", $tenantId, $storeId, $po_id, $produk_id, $nama_produk, $jumlah, $jumlah_konversi, $satuan, $satuan_id, $konversi_satuan, $harga_satuan, $subtotal);
            } else {
                $stmt->bind_param("iiiisdsdd", $tenantId, $storeId, $po_id, $produk_id, $nama_produk, $jumlah, $satuan, $harga_satuan, $subtotal);
            }
            if (!$stmt->execute()) {
                throw new Exception("Error menyimpan detail PO: " . $stmt->error);
            }
        }
        
        // Log aktivitas
        $log_desc = "Tambah PO Barang - " . $nomor_po;
        logActivity($conn, $user_id, $log_desc, "po_barang", $po_id);
        
        $conn->commit();
        
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => 'PO berhasil dibuat dengan nomor: ' . $nomor_po
        ];
        
        // If AJAX request, return JSON with PO data
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            // Get the created PO data for print
            $get_po = "SELECT pb.id, pb.nomor_po, pb.supplier_id, pb.tanggal_po, pb.total_harga, pb.keterangan, 
                              pb.biaya_sopir, pb.biaya_kuli, pb.dp, pm.nama as nama_supplier,
                              COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama
                       FROM po_barang pb
                       LEFT JOIN pemasok pm ON pb.supplier_id = pm.id AND pm.tenant_id = pb.tenant_id AND pm.store_id = pb.store_id
                       LEFT JOIN pengguna u ON pb.dibuat_oleh = u.id
                       WHERE pb.id = ? AND pb.tenant_id = ? AND pb.store_id = ?";
            $stmt = $conn->prepare($get_po);
            $stmt->bind_param("iii", $po_id, $tenantId, $storeId);
            $stmt->execute();
            $result = $stmt->get_result();
            $po_data = $result->fetch_assoc();
            
            // Get detail items
            $detail_items = [];
                $get_detail = "SELECT pbd.produk_id, COALESCE(pbd.nama_produk, pr.nama) as nama_produk, pr.kode, pr.harga_beli,
                          pbd.jumlah, pbd.satuan as satuan_display,
                          pbd.harga_satuan, pbd.subtotal
                      FROM po_barang_detail pbd
                      LEFT JOIN produk pr ON pbd.produk_id = pr.id
                      WHERE pbd.po_id = ?";
            $stmt = $conn->prepare($get_detail);
            $stmt->bind_param("i", $po_id);
            $stmt->execute();
            $detail_result = $stmt->get_result();
            while ($row = $detail_result->fetch_assoc()) {
                $detail_items[] = $row;
            }
            
            exit(json_encode([
                'success' => true,
                'message' => $_SESSION['alert']['message'],
                'po' => $po_data,
                'items' => $detail_items
            ]));
        }
        
        header("Location: po_barang.php?tab=list");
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
    
    header("Location: po_barang.php");
    exit;
}
?>
