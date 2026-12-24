<?php
/**
 * Process Smart Pricing
 * Backend handler untuk manajemen aturan harga bertingkat
 */

session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/pricing_engine.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/app/root-php/migrate_smart_pricing.php';

// Enforce auth & access
if (!isset($_SESSION['loggedin']) || !$_SESSION['loggedin']) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Sesi berakhir, silakan login kembali.']);
    exit;
}
enforceMenuAccess($conn, 'smart_pricing');
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

header('Content-Type: application/json; charset=utf-8');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

$ensureStoreOwnership = function($table, $id) use ($conn, $tenantId, $storeId) {
    $id = (int)$id;
    if ($id <= 0) return false;
    $allowed = ['produk', 'level_pelanggan', 'satuan'];
    if (!in_array($table, $allowed, true)) return false;
    $st = $conn->prepare("SELECT id FROM `$table` WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    if (!$st) return false;
    $st->bind_param("iii", $id, $tenantId, $storeId);
    $st->execute();
    $res = $st->get_result();
    $ok = ($res && $res->num_rows > 0);
    $st->close();
    return $ok;
};

try {
    switch ($action) {
        case 'get_tiers':
            $productId = intval($_GET['product_id'] ?? 0);
            $levelId = isset($_GET['level_id']) && (int)$_GET['level_id'] > 0 ? intval($_GET['level_id']) : null;
            $satuanId = isset($_GET['satuan_id']) && (int)$_GET['satuan_id'] > 0 ? intval($_GET['satuan_id']) : null;

            if ($productId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Produk tidak valid']);
                exit;
            }
            if (!$ensureStoreOwnership('produk', $productId)) {
                echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan pada toko aktif']);
                exit;
            }

            // Ambil info produk
            $product = getProductBasePrice($conn, $productId, $satuanId);
            if (!$product) {
                echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan']);
                exit;
            }

            // Ambil semua level pelanggan aktif di toko aktif
            $levelsRes = $conn->query("SELECT id, kode, nama FROM level_pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND is_active = 1 ORDER BY urutan ASC, nama ASC");
            $levels = [];
            while ($lvl = $levelsRes->fetch_assoc()) {
                $levels[] = $lvl;
            }

            // Ambil semua tier untuk produk ini
            $sql = "
                SELECT hb.*, lp.nama as nama_level, lp.kode as kode_level, s.nama_satuan
                FROM harga_bertingkat hb
                JOIN level_pelanggan lp ON hb.level_id = lp.id AND lp.tenant_id = hb.tenant_id AND lp.store_id = hb.store_id
                LEFT JOIN satuan s ON hb.satuan_id = s.id AND s.tenant_id = hb.tenant_id AND s.store_id = hb.store_id
                WHERE hb.produk_id = $productId AND hb.tenant_id = {$tenantId} AND hb.store_id = {$storeId}
            ";
            if ($levelId) {
                $sql .= " AND hb.level_id = $levelId";
            }
            if ($satuanId !== null) {
                $sql .= " AND hb.satuan_id = $satuanId";
            }
            $sql .= " ORDER BY lp.urutan ASC, hb.min_qty ASC";

            $res = $conn->query($sql);
            $tiers = [];
            while ($row = $res->fetch_assoc()) {
                $tiers[] = $row;
            }

            // Validasi celah & overlap per level
            $validationPerLevel = [];
            foreach ($levels as $lvl) {
                $lvlId = (int)$lvl['id'];
                $lvlTiers = array_values(array_filter($tiers, function($t) use ($lvlId) {
                    return (int)$t['level_id'] === $lvlId;
                }));
                $val = validatePriceTiers($product['modal_per_satuan'], $lvlTiers);
                $validationPerLevel[$lvlId] = $val;
            }

            echo json_encode([
                'success' => true,
                'product' => $product,
                'levels' => $levels,
                'tiers' => $tiers,
                'validations' => $validationPerLevel
            ]);
            break;

        case 'save_level_tiers':
            // Simpan seluruh rentang tier untuk 1 produk + 1 level sekaligus (Matrix/List Save)
            $productId = intval($_POST['product_id'] ?? 0);
            $levelId = intval($_POST['level_id'] ?? 0);
            $satuanId = isset($_POST['satuan_id']) && (int)$_POST['satuan_id'] > 0 ? intval($_POST['satuan_id']) : null;
            $rawTiers = $_POST['tiers'] ?? '[]';
            $tiers = is_array($rawTiers) ? $rawTiers : json_decode($rawTiers, true);
            if (!is_array($tiers)) {
                $tiers = [];
            }

            if ($productId <= 0 || $levelId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Produk dan Level harus ditentukan']);
                exit;
            }

            if (!$ensureStoreOwnership('produk', $productId)) {
                echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan pada toko aktif']);
                exit;
            }
            if (!$ensureStoreOwnership('level_pelanggan', $levelId)) {
                echo json_encode(['success' => false, 'message' => 'Level pelanggan tidak ditemukan pada toko aktif']);
                exit;
            }
            if ($satuanId !== null && !$ensureStoreOwnership('satuan', $satuanId)) {
                echo json_encode(['success' => false, 'message' => 'Satuan tidak ditemukan pada toko aktif']);
                exit;
            }

            $product = getProductBasePrice($conn, $productId, $satuanId);
            if (!$product) {
                echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan']);
                exit;
            }

            // Validasi tiers
            $valResult = validatePriceTiers($product['modal_per_satuan'], $tiers);
            if (!$valResult['valid']) {
                echo json_encode([
                    'success' => false,
                    'message' => implode(' ', $valResult['errors']),
                    'errors' => $valResult['errors']
                ]);
                exit;
            }

            $conn->begin_transaction();
            try {
                // Ambil data lama untuk audit
                $oldRes = $conn->query("SELECT * FROM harga_bertingkat WHERE produk_id = $productId AND level_id = $levelId AND tenant_id = {$tenantId} AND store_id = {$storeId} AND " . ($satuanId ? "satuan_id = $satuanId" : "satuan_id IS NULL"));
                $oldTiers = [];
                while ($oldRow = $oldRes->fetch_assoc()) {
                    $oldTiers[] = $oldRow;
                }

                // Hapus tier lama untuk kombinasi ini
                $delSql = "DELETE FROM harga_bertingkat WHERE produk_id = $productId AND level_id = $levelId AND tenant_id = {$tenantId} AND store_id = {$storeId} AND " . ($satuanId ? "satuan_id = $satuanId" : "satuan_id IS NULL");
                $conn->query($delSql);

                // Insert tier baru
                $userId = $_SESSION['user_id'] ?? null;
                $username = $_SESSION['username'] ?? null;
                $insertStmt = $conn->prepare("
                    INSERT INTO harga_bertingkat (tenant_id, store_id, produk_id, satuan_id, level_id, min_qty, max_qty, harga_satuan, is_active, catatan, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
                ");

                foreach ($tiers as $t) {
                    $minQty = (int)$t['min_qty'];
                    $maxQty = isset($t['max_qty']) && $t['max_qty'] !== '' && $t['max_qty'] !== null ? (int)$t['max_qty'] : null;
                    $hargaSatuan = (float)$t['harga_satuan'];
                    $catatan = trim($t['catatan'] ?? '');

                    $insertStmt->bind_param("iiiiiiidsi", $tenantId, $storeId, $productId, $satuanId, $levelId, $minQty, $maxQty, $hargaSatuan, $catatan, $userId);
                    $insertStmt->execute();
                    $newTierId = $conn->insert_id;

                    // Log audit
                    logPriceTierChange($conn, [
                        'harga_bertingkat_id' => $newTierId,
                        'produk_id' => $productId,
                        'level_id' => $levelId,
                        'satuan_id' => $satuanId,
                        'aksi' => 'update',
                        'harga_baru' => $hargaSatuan,
                        'min_qty_baru' => $minQty,
                        'max_qty_baru' => $maxQty,
                        'alasan' => 'Pembaruan rentang harga bertingkat',
                        'user_id' => $userId,
                        'username' => $username
                    ]);
                }
                $insertStmt->close();

                $conn->commit();
                echo json_encode([
                    'success' => true,
                    'message' => 'Aturan harga bertingkat berhasil disimpan.',
                    'warnings' => $valResult['warnings']
                ]);
            } catch (Exception $e) {
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => 'Gagal menyimpan harga: ' . $e->getMessage()]);
            }
            break;

        case 'add_tier':
            $productId = intval($_POST['produk_id'] ?? 0);
            $levelId = intval($_POST['level_id'] ?? 0);
            $satuanId = isset($_POST['satuan_id']) && (int)$_POST['satuan_id'] > 0 ? intval($_POST['satuan_id']) : null;
            $minQty = intval($_POST['min_qty'] ?? 1);
            $maxQty = isset($_POST['max_qty']) && $_POST['max_qty'] !== '' ? intval($_POST['max_qty']) : null;
            $hargaSatuan = floatval($_POST['harga_satuan'] ?? 0);
            $catatan = trim($_POST['catatan'] ?? '');

            if ($productId <= 0 || $levelId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Produk dan level pelanggan wajib dipilih.']);
                exit;
            }

            if (!$ensureStoreOwnership('produk', $productId)) {
                echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan pada toko aktif.']);
                exit;
            }
            if (!$ensureStoreOwnership('level_pelanggan', $levelId)) {
                echo json_encode(['success' => false, 'message' => 'Level pelanggan tidak ditemukan pada toko aktif.']);
                exit;
            }
            if ($satuanId !== null && !$ensureStoreOwnership('satuan', $satuanId)) {
                echo json_encode(['success' => false, 'message' => 'Satuan tidak ditemukan pada toko aktif.']);
                exit;
            }

            if ($minQty <= 0) {
                echo json_encode(['success' => false, 'message' => 'Batas kuantitas minimum harus bilangan bulat positif (>= 1).']);
                exit;
            }

            if ($maxQty !== null && $maxQty < $minQty) {
                echo json_encode(['success' => false, 'message' => 'Batas maksimum tidak boleh lebih kecil dari batas minimum.']);
                exit;
            }

            if ($hargaSatuan < 0) {
                echo json_encode(['success' => false, 'message' => 'Harga satuan tidak boleh negatif.']);
                exit;
            }

            // Ambil data harga modal
            $product = getProductBasePrice($conn, $productId, $satuanId);
            if (!$product) {
                echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan']);
                exit;
            }

            // Ambil semua tier yang ada untuk cek overlap
            $satFilter = $satuanId ? "satuan_id = $satuanId" : "satuan_id IS NULL";
            $existRes = $conn->query("SELECT * FROM harga_bertingkat WHERE produk_id = $productId AND level_id = $levelId AND tenant_id = {$tenantId} AND store_id = {$storeId} AND $satFilter");
            $currTiers = [];
            while ($r = $existRes->fetch_assoc()) {
                $currTiers[] = $r;
            }

            // Tambahkan kandidat baru dan validasi
            $candidateTiers = $currTiers;
            $candidateTiers[] = [
                'min_qty' => $minQty,
                'max_qty' => $maxQty,
                'harga_satuan' => $hargaSatuan
            ];

            $valResult = validatePriceTiers($product['modal_per_satuan'], $candidateTiers);
            if (!$valResult['valid']) {
                echo json_encode([
                    'success' => false,
                    'message' => implode(' ', $valResult['errors']),
                    'errors' => $valResult['errors']
                ]);
                exit;
            }

            $userId = $_SESSION['user_id'] ?? null;
            $username = $_SESSION['username'] ?? null;

            $stmt = $conn->prepare("
                INSERT INTO harga_bertingkat (tenant_id, store_id, produk_id, satuan_id, level_id, min_qty, max_qty, harga_satuan, is_active, catatan, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
            ");
            $stmt->bind_param("iiiiiiidsi", $tenantId, $storeId, $productId, $satuanId, $levelId, $minQty, $maxQty, $hargaSatuan, $catatan, $userId);

            if ($stmt->execute()) {
                $newId = $conn->insert_id;
                logPriceTierChange($conn, [
                    'harga_bertingkat_id' => $newId,
                    'produk_id' => $productId,
                    'level_id' => $levelId,
                    'satuan_id' => $satuanId,
                    'aksi' => 'create',
                    'harga_baru' => $hargaSatuan,
                    'min_qty_baru' => $minQty,
                    'max_qty_baru' => $maxQty,
                    'alasan' => 'Tambah aturan harga bertingkat baru',
                    'user_id' => $userId,
                    'username' => $username
                ]);
                $stmt->close();
                echo json_encode([
                    'success' => true,
                    'message' => 'Aturan harga bertingkat berhasil ditambahkan.',
                    'warnings' => $valResult['warnings']
                ]);
            } else {
                $stmt->close();
                echo json_encode(['success' => false, 'message' => 'Gagal menyimpan aturan: ' . $conn->error]);
            }
            break;

        case 'delete_tier':
            $id = intval($_POST['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'ID aturan tidak valid']);
                exit;
            }

            $curStmt = $conn->prepare("SELECT * FROM harga_bertingkat WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $curStmt->bind_param("iii", $id, $tenantId, $storeId);
            $curStmt->execute();
            $curRes = $curStmt->get_result();
            if (!$curRes || $curRes->num_rows === 0) {
                $curStmt->close();
                echo json_encode(['success' => false, 'message' => 'Aturan tidak ditemukan']);
                exit;
            }
            $cur = $curRes->fetch_assoc();
            $curStmt->close();

            $userId = $_SESSION['user_id'] ?? null;
            $username = $_SESSION['username'] ?? null;

            logPriceTierChange($conn, [
                'harga_bertingkat_id' => $id,
                'produk_id' => $cur['produk_id'],
                'level_id' => $cur['level_id'],
                'satuan_id' => $cur['satuan_id'],
                'aksi' => 'delete',
                'harga_lama' => $cur['harga_satuan'],
                'min_qty_lama' => $cur['min_qty'],
                'max_qty_lama' => $cur['max_qty'],
                'alasan' => 'Hapus aturan harga bertingkat',
                'user_id' => $userId,
                'username' => $username
            ]);

            $delStmt = $conn->prepare("DELETE FROM harga_bertingkat WHERE id = ? AND tenant_id = ? AND store_id = ?");
            if ($delStmt) {
                $delStmt->bind_param("iii", $id, $tenantId, $storeId);
                $delStmt->execute();
                $delStmt->close();
            }
            echo json_encode(['success' => true, 'message' => 'Aturan harga berhasil dihapus.']);
            break;

        case 'bulk_pricing':
            // Pengaturan harga massal (Bulk Pricing)
            // Mendukung: Terapkan template diskon bertingkat (misal potongan persen bertingkat dari harga jual standar)
            // ke beberapa produk atau seluruh kategori
            $targetType = $_POST['target_type'] ?? 'products'; // 'products' or 'category'
            $productIds = $_POST['product_ids'] ?? [];
            if (!is_array($productIds)) {
                $productIds = explode(',', (string)$productIds);
            }
            $categoryId = intval($_POST['category_id'] ?? 0);
            $levelId = intval($_POST['level_id'] ?? 0);
            $tierTemplate = $_POST['template'] ?? []; // Array of ['min_qty' => 1, 'max_qty' => 5, 'discount_type' => 'percent|nominal', 'discount_value' => 5]

            if ($levelId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Level pelanggan harus dipilih']);
                exit;
            }

            if (!$ensureStoreOwnership('level_pelanggan', $levelId)) {
                echo json_encode(['success' => false, 'message' => 'Level pelanggan tidak ditemukan pada toko aktif']);
                exit;
            }

            if (!is_array($tierTemplate) || empty($tierTemplate)) {
                echo json_encode(['success' => false, 'message' => 'Template rentang harga harus diisi']);
                exit;
            }

            // Ambil daftar produk yang akan diproses
            $targetProducts = [];
            if ($targetType === 'category' && $categoryId > 0) {
                $pRes = $conn->query("SELECT id, harga_jual, harga_beli FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND kategori_id = $categoryId AND is_active = 1");
                while ($r = $pRes->fetch_assoc()) {
                    $targetProducts[] = $r;
                }
            } else {
                $cleanIds = array_filter(array_map('intval', $productIds));
                if (!empty($cleanIds)) {
                    $inClause = implode(',', $cleanIds);
                    $pRes = $conn->query("SELECT id, harga_jual, harga_beli FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND id IN ($inClause) AND is_active = 1");
                    while ($r = $pRes->fetch_assoc()) {
                        $targetProducts[] = $r;
                    }
                }
            }

            if (empty($targetProducts)) {
                echo json_encode(['success' => false, 'message' => 'Tidak ada produk yang dipilih untuk harga massal.']);
                exit;
            }

            $userId = $_SESSION['user_id'] ?? null;
            $username = $_SESSION['username'] ?? null;
            $appliedCount = 0;

            $conn->begin_transaction();
            try {
                foreach ($targetProducts as $prod) {
                    $pid = (int)$prod['id'];
                    $baseJual = (float)$prod['harga_jual'];
                    $baseBeli = (float)$prod['harga_beli'];

                    // Buat tiers untuk produk ini
                    $prodTiers = [];
                    foreach ($tierTemplate as $tmpl) {
                        $minQ = intval($tmpl['min_qty'] ?? 1);
                        $maxQ = isset($tmpl['max_qty']) && $tmpl['max_qty'] !== '' && $tmpl['max_qty'] !== null ? intval($tmpl['max_qty']) : null;
                        $discType = $tmpl['discount_type'] ?? 'percent';
                        $discVal = floatval($tmpl['discount_value'] ?? 0);

                        $tierPrice = $baseJual;
                        if ($discType === 'percent') {
                            $tierPrice = round($baseJual * (1 - ($discVal / 100)), 2);
                        } else {
                            $tierPrice = max(0, $baseJual - $discVal);
                        }

                        // Jaga agar minimal modal
                        if ($tierPrice < $baseBeli) {
                            $tierPrice = $baseBeli;
                        }

                        $prodTiers[] = [
                            'min_qty' => $minQ,
                            'max_qty' => $maxQ,
                            'harga_satuan' => $tierPrice
                        ];
                    }

                    // Validasi tiers
                    $val = validatePriceTiers($baseBeli, $prodTiers);
                    if (!$val['valid']) {
                        continue;
                    }

                    // Hapus tier lama level ini
                    $conn->query("DELETE FROM harga_bertingkat WHERE produk_id = $pid AND level_id = $levelId AND tenant_id = {$tenantId} AND store_id = {$storeId} AND satuan_id IS NULL");

                    // Insert tier baru
                    $stmt = $conn->prepare("INSERT INTO harga_bertingkat (tenant_id, store_id, produk_id, satuan_id, level_id, min_qty, max_qty, harga_satuan, is_active, catatan, created_by) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, 1, 'Pengaturan harga massal', ?)");
                    foreach ($prodTiers as $pt) {
                        $stmt->bind_param("iiiiiidi", $tenantId, $storeId, $pid, $levelId, $pt['min_qty'], $pt['max_qty'], $pt['harga_satuan'], $userId);
                        $stmt->execute();
                    }
                    $stmt->close();

                    logPriceTierChange($conn, [
                        'produk_id' => $pid,
                        'level_id' => $levelId,
                        'aksi' => 'bulk_update',
                        'alasan' => 'Bulk pricing template applied',
                        'user_id' => $userId,
                        'username' => $username
                    ]);

                    $appliedCount++;
                }

                $conn->commit();
                echo json_encode([
                    'success' => true,
                    'message' => "Harga bertingkat massal berhasil diterapkan ke $appliedCount produk."
                ]);
            } catch (Exception $e) {
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => 'Gagal menerapkan harga massal: ' . $e->getMessage()]);
            }
            break;

        case 'copy_tiers':
            // Salin seluruh tier dari 1 produk sumber ke produk tujuan
            $sourceProductId = intval($_POST['source_product_id'] ?? 0);
            $targetProductId = intval($_POST['target_product_id'] ?? 0);

            if ($sourceProductId <= 0 || $targetProductId <= 0 || $sourceProductId === $targetProductId) {
                echo json_encode(['success' => false, 'message' => 'Produk sumber dan produk tujuan tidak valid']);
                exit;
            }

            if (!$ensureStoreOwnership('produk', $sourceProductId) || !$ensureStoreOwnership('produk', $targetProductId)) {
                echo json_encode(['success' => false, 'message' => 'Produk sumber atau tujuan tidak ditemukan pada toko aktif']);
                exit;
            }

            $sourceTiersRes = $conn->query("SELECT hb.* FROM harga_bertingkat hb JOIN level_pelanggan lp ON lp.id = hb.level_id AND lp.tenant_id = hb.tenant_id AND lp.store_id = hb.store_id WHERE hb.produk_id = $sourceProductId AND hb.tenant_id = {$tenantId} AND hb.store_id = {$storeId} AND hb.is_active = 1 AND lp.is_active = 1");
            $sourceTiers = [];
            while ($row = $sourceTiersRes->fetch_assoc()) {
                $sourceTiers[] = $row;
            }

            if (empty($sourceTiers)) {
                echo json_encode(['success' => false, 'message' => 'Produk sumber tidak memiliki aturan harga bertingkat']);
                exit;
            }

            $userId = $_SESSION['user_id'] ?? null;
            $username = $_SESSION['username'] ?? null;

            $conn->begin_transaction();
            try {
                // Hapus tier lama pada produk tujuan
                $conn->query("DELETE FROM harga_bertingkat WHERE produk_id = $targetProductId AND tenant_id = {$tenantId} AND store_id = {$storeId}");

                $stmt = $conn->prepare("INSERT INTO harga_bertingkat (tenant_id, store_id, produk_id, satuan_id, level_id, min_qty, max_qty, harga_satuan, is_active, catatan, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)");
                foreach ($sourceTiers as $st) {
                    $stmt->bind_param("iiiiiiidsi", $tenantId, $storeId, $targetProductId, $st['satuan_id'], $st['level_id'], $st['min_qty'], $st['max_qty'], $st['harga_satuan'], $st['catatan'], $userId);
                    $stmt->execute();
                }
                $stmt->close();

                logPriceTierChange($conn, [
                    'produk_id' => $targetProductId,
                    'level_id' => 0,
                    'aksi' => 'bulk_update',
                    'alasan' => "Salin aturan harga dari produk #$sourceProductId",
                    'user_id' => $userId,
                    'username' => $username
                ]);

                $conn->commit();
                echo json_encode(['success' => true, 'message' => 'Berhasil menyalin seluruh aturan harga bertingkat.']);
            } catch (Exception $e) {
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => 'Gagal menyalin harga: ' . $e->getMessage()]);
            }
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Aksi tidak valid']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error: ' . $e->getMessage()]);
}
