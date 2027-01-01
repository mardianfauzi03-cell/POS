<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';
require_once __DIR__ . '/../../helpers/price_sync_helper.php';

if (!isAdminPusat($conn)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak: Hanya Admin Pusat yang dapat mengelola Sinkronisasi Harga Antar Toko.']);
    exit;
}

$tenantId = (int)requireValidTenantContext(true);
$activeStoreId = (int)getCurrentStoreId();
$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
$userName = (string)($_SESSION['username'] ?? 'admin');

$action = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'CSRF token tidak valid. Silakan muat ulang halaman.']);
        exit;
    }
}

try {
    $stores = price_sync_get_active_stores($conn, $tenantId);
    $storeIdSet = [];
    foreach ($stores as $st) {
        $storeIdSet[(int)$st['id']] = $st;
    }

    if ($action === 'init_data') {
        $ready = price_sync_tables_ready($conn);
        $hasGrosir = price_sync_has_column($conn, 'produk', 'harga_grosir');
        echo json_encode([
            'success' => true,
            'csrf_token' => getCsrfToken(),
            'tables_ready' => $ready,
            'has_grosir_col' => $hasGrosir,
            'active_store_id' => $activeStoreId,
            'stores' => $stores
        ]);
        exit;
    }

    if (!price_sync_tables_ready($conn)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'tables_ready' => false,
            'message' => 'Tabel sinkronisasi harga belum dibuat di database. Jalankan database/migration_price_sync.sql terlebih dahulu.'
        ]);
        exit;
    }

    if ($action === 'search_products') {
        $srcStoreId = (int)($_GET['source_store_id'] ?? $activeStoreId);
        if (!isset($storeIdSet[$srcStoreId])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Toko sumber tidak valid untuk tenant ini.']);
            exit;
        }
        $q = trim((string)($_GET['q'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(50, max(10, (int)($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $where = "tenant_id = ? AND store_id = ? AND is_active = 1";
        $types = 'ii';
        $vals = [$tenantId, $srcStoreId];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where .= " AND (nama LIKE ? OR kode LIKE ? OR kode_bar LIKE ?)";
            $types .= 'sss';
            array_push($vals, $like, $like, $like);
        }

        $cStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM produk WHERE {$where}");
        $cStmt->bind_param($types, ...$vals);
        $cStmt->execute();
        $total = (int)($cStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $cStmt->close();

        $dTypes = $types . 'ii';
        $dVals = array_merge($vals, [$limit, $offset]);
        $dStmt = $conn->prepare("SELECT id, kode, kode_bar, nama, satuan_default, harga_beli, harga_jual FROM produk WHERE {$where} ORDER BY nama ASC LIMIT ? OFFSET ?");
        $dStmt->bind_param($dTypes, ...$dVals);
        $dStmt->execute();
        $items = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $dStmt->close();

        echo json_encode([
            'success' => true,
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'has_more' => ($offset + count($items)) < $total
        ]);
        exit;
    }

    if ($action === 'list_categories') {
        $srcStoreId = (int)($_GET['source_store_id'] ?? $activeStoreId);
        if (!isset($storeIdSet[$srcStoreId])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Toko sumber tidak valid untuk tenant ini.']);
            exit;
        }
        $categories = price_sync_get_store_categories($conn, $tenantId, $srcStoreId);
        echo json_encode(['success' => true, 'categories' => $categories]);
        exit;
    }

    if ($action === 'preview_manual') {
        $srcStoreId = (int)($_POST['source_store_id'] ?? 0);
        $targetIds = json_decode((string)($_POST['target_store_ids'] ?? '[]'), true);
        $scope = trim((string)($_POST['product_scope'] ?? 'selected'));
        if (!in_array($scope, ['selected', 'category', 'all'], true)) $scope = 'selected';
        $categoryIds = json_decode((string)($_POST['category_ids'] ?? '[]'), true);
        $productIdsRaw = json_decode((string)($_POST['product_ids'] ?? '[]'), true);
        $priceTypes = json_decode((string)($_POST['price_types'] ?? '[]'), true);

        if (!isset($storeIdSet[$srcStoreId])) {
            throw new Exception('Toko sumber tidak valid.');
        }
        $resolvedIds = price_sync_resolve_product_ids_by_scope(
            $conn,
            $tenantId,
            $srcStoreId,
            $scope,
            is_array($categoryIds) ? $categoryIds : [],
            is_array($productIdsRaw) ? $productIdsRaw : []
        );
        if (empty($resolvedIds)) {
            throw new Exception('Tidak ada produk yang cocok dengan cakupan yang dipilih.');
        }
        $totalProducts = count($resolvedIds);
        $previewIds = array_slice($resolvedIds, 0, 150);
        $rows = price_sync_preview_batch(
            $conn,
            $tenantId,
            $srcStoreId,
            is_array($targetIds) ? $targetIds : [],
            $previewIds,
            is_array($priceTypes) ? $priceTypes : []
        );
        echo json_encode([
            'success' => true,
            'rows' => $rows,
            'total_products' => $totalProducts,
            'preview_truncated' => $totalProducts > count($previewIds)
        ]);
        exit;
    }

    if ($action === 'execute_manual') {
        $srcStoreId = (int)($_POST['source_store_id'] ?? 0);
        $targetIds = json_decode((string)($_POST['target_store_ids'] ?? '[]'), true);
        $scope = trim((string)($_POST['product_scope'] ?? 'selected'));
        if (!in_array($scope, ['selected', 'category', 'all'], true)) $scope = 'selected';
        $categoryIds = json_decode((string)($_POST['category_ids'] ?? '[]'), true);
        $productIdsRaw = json_decode((string)($_POST['product_ids'] ?? '[]'), true);
        $priceTypes = json_decode((string)($_POST['price_types'] ?? '[]'), true);

        if (!isset($storeIdSet[$srcStoreId])) {
            throw new Exception('Toko sumber tidak valid.');
        }
        $resolvedIds = price_sync_resolve_product_ids_by_scope(
            $conn,
            $tenantId,
            $srcStoreId,
            $scope,
            is_array($categoryIds) ? $categoryIds : [],
            is_array($productIdsRaw) ? $productIdsRaw : []
        );
        if (empty($resolvedIds)) {
            throw new Exception('Tidak ada produk yang cocok dengan cakupan yang dipilih.');
        }

        $catSummary = $scope === 'all' ? 'Semua Produk' : ($scope === 'selected' ? count($resolvedIds) . ' Produk Terpilih' : null);
        if ($scope === 'category' && is_array($categoryIds)) {
            $storeCats = price_sync_get_store_categories($conn, $tenantId, $srcStoreId);
            $catNameMap = [];
            foreach ($storeCats as $sc) $catNameMap[(int)$sc['id']] = (string)$sc['nama'];
            $names = [];
            foreach ($categoryIds as $cid) {
                $cid = (int)$cid;
                if (isset($catNameMap[$cid])) $names[] = $catNameMap[$cid];
            }
            $catSummary = !empty($names) ? mb_substr(implode(', ', $names), 0, 240) : 'Kategori Terpilih';
        }

        $res = price_sync_execute_sync(
            $conn,
            $tenantId,
            $srcStoreId,
            is_array($targetIds) ? $targetIds : [],
            $resolvedIds,
            is_array($priceTypes) ? $priceTypes : [],
            [
                'method' => 'manual',
                'category_summary' => $catSummary,
                'user_id' => $userId,
                'user_name' => $userName,
                'detect_conflicts' => false
            ]
        );
        echo json_encode($res);
        exit;
    }

    if ($action === 'list_rules') {
        $stmt = $conn->prepare("SELECT * FROM price_sync_rules WHERE tenant_id = ? ORDER BY is_active DESC, id DESC");
        $stmt->bind_param('i', $tenantId);
        $stmt->execute();
        $rules = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $hasRuleCatTbl = price_sync_has_table($conn, 'price_sync_rule_categories');

        foreach ($rules as &$r) {
            $r['source_store_name'] = $storeIdSet[(int)$r['source_store_id']]['store_name'] ?? ('Toko #' . $r['source_store_id']);
            $tIds = json_decode((string)$r['target_store_ids'], true);
            $tNames = [];
            if (is_array($tIds)) {
                foreach ($tIds as $tid) {
                    $tNames[] = $storeIdSet[(int)$tid]['store_name'] ?? ('Toko #' . $tid);
                }
            }
            $r['target_store_names'] = $tNames;
            $r['target_store_ids_arr'] = is_array($tIds) ? $tIds : [];
            $cntStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM price_sync_rule_items WHERE rule_id = ? AND tenant_id = ?");
            $cntStmt->bind_param('ii', $r['id'], $tenantId);
            $cntStmt->execute();
            $r['product_count'] = (int)($cntStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $cntStmt->close();

            $r['category_names'] = [];
            if ($hasRuleCatTbl && $r['product_scope'] === 'category') {
                $cStmt = $conn->prepare("SELECT kategori_nama_snapshot FROM price_sync_rule_categories WHERE rule_id = ? AND tenant_id = ? ORDER BY id ASC");
                if ($cStmt) {
                    $cStmt->bind_param('ii', $r['id'], $tenantId);
                    $cStmt->execute();
                    $cRows = $cStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $cStmt->close();
                    foreach ($cRows as $cr) {
                        $r['category_names'][] = (string)($cr['kategori_nama_snapshot'] ?? '');
                    }
                }
            }
        }
        echo json_encode(['success' => true, 'rules' => $rules]);
        exit;
    }

    if ($action === 'save_rule') {
        $ruleName = trim((string)($_POST['rule_name'] ?? ''));
        $srcStoreId = (int)($_POST['source_store_id'] ?? 0);
        $targetIdsRaw = json_decode((string)($_POST['target_store_ids'] ?? '[]'), true);
        $productScope = trim((string)($_POST['product_scope'] ?? 'selected'));
        if (!in_array($productScope, ['selected', 'category', 'all'], true)) $productScope = 'selected';
        $categoryIdsRaw = json_decode((string)($_POST['category_ids'] ?? '[]'), true);
        $productIdsRaw = json_decode((string)($_POST['product_ids'] ?? '[]'), true);
        $priceTypes = price_sync_normalize_types(json_decode((string)($_POST['price_types'] ?? '[]'), true) ?: []);

        if ($ruleName === '') throw new Exception('Nama aturan wajib diisi.');
        if (!isset($storeIdSet[$srcStoreId])) throw new Exception('Toko sumber tidak valid.');
        if (empty($priceTypes)) throw new Exception('Pilih minimal satu jenis harga.');

        $validTargets = [];
        if (is_array($targetIdsRaw)) {
            foreach ($targetIdsRaw as $tid) {
                $tid = (int)$tid;
                if ($tid > 0 && $tid !== $srcStoreId && isset($storeIdSet[$tid]) && !in_array($tid, $validTargets, true)) {
                    $validTargets[] = $tid;
                }
            }
        }
        if (empty($validTargets)) throw new Exception('Pilih minimal satu toko tujuan yang valid.');
        if ($productScope === 'selected' && (!is_array($productIdsRaw) || empty($productIdsRaw))) {
            throw new Exception('Pilih minimal satu produk untuk cakupan produk terpilih.');
        }
        if ($productScope === 'category') {
            if (!price_sync_has_table($conn, 'price_sync_rule_categories')) {
                throw new Exception('Tabel price_sync_rule_categories belum tersedia. Jalankan database/migration_price_sync_category.sql terlebih dahulu.');
            }
            if (!is_array($categoryIdsRaw) || empty($categoryIdsRaw)) {
                throw new Exception('Pilih minimal satu kategori untuk cakupan kategori.');
            }
        }

        $sModal = in_array('modal', $priceTypes, true) ? 1 : 0;
        $sJual = in_array('jual', $priceTypes, true) ? 1 : 0;
        $sGrosir = in_array('grosir', $priceTypes, true) ? 1 : 0;
        $sMulti = in_array('multisatuan', $priceTypes, true) ? 1 : 0;
        $sPromo = in_array('promo', $priceTypes, true) ? 1 : 0;
        $targetsJson = json_encode($validTargets);

        $conn->begin_transaction();
        try {
            $ins = $conn->prepare("INSERT INTO price_sync_rules (tenant_id, rule_name, source_store_id, target_store_ids, product_scope, sync_modal, sync_jual, sync_grosir, sync_multisatuan, sync_promo, is_active, created_by, created_by_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)");
            $ins->bind_param('isissiiiiiis', $tenantId, $ruleName, $srcStoreId, $targetsJson, $productScope, $sModal, $sJual, $sGrosir, $sMulti, $sPromo, $userId, $userName);
            $ins->execute();
            $ruleId = (int)$conn->insert_id;
            $ins->close();

            if ($productScope === 'selected' && is_array($productIdsRaw)) {
                $insIt = $conn->prepare("INSERT IGNORE INTO price_sync_rule_items (tenant_id, rule_id, source_produk_id, kode_snapshot, barcode_snapshot, nama_snapshot) SELECT tenant_id, ?, id, kode, kode_bar, nama FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
                foreach ($productIdsRaw as $pid) {
                    $pid = (int)$pid;
                    if ($pid <= 0) continue;
                    $insIt->bind_param('iiii', $ruleId, $pid, $tenantId, $srcStoreId);
                    $insIt->execute();
                }
                $insIt->close();
            } elseif ($productScope === 'category' && is_array($categoryIdsRaw)) {
                $catNameCol = price_sync_has_column($conn, 'kategori', 'nama_kategori') ? 'nama_kategori' : 'nama';
                $insCat = $conn->prepare("INSERT IGNORE INTO price_sync_rule_categories (tenant_id, rule_id, source_kategori_id, kategori_nama_snapshot) SELECT tenant_id, ?, id, `{$catNameCol}` FROM kategori WHERE id = ? AND tenant_id = ? AND store_id = ?");
                foreach ($categoryIdsRaw as $cid) {
                    $cid = (int)$cid;
                    if ($cid <= 0) continue;
                    $insCat->bind_param('iiii', $ruleId, $cid, $tenantId, $srcStoreId);
                    $insCat->execute();
                }
                $insCat->close();
            }

            $conn->commit();
            echo json_encode(['success' => true, 'rule_id' => $ruleId, 'message' => 'Aturan sinkronisasi otomatis berhasil disimpan dan diaktifkan.']);
        } catch (Throwable $e) {
            if ($conn->in_transaction) $conn->rollback();
            throw $e;
        }
        exit;
    }

    if ($action === 'toggle_rule') {
        $ruleId = (int)($_POST['rule_id'] ?? 0);
        $isActive = (int)($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
        $stmt = $conn->prepare("UPDATE price_sync_rules SET is_active = ? WHERE id = ? AND tenant_id = ?");
        $stmt->bind_param('iii', $isActive, $ruleId, $tenantId);
        $stmt->execute();
        $aff = $stmt->affected_rows;
        $stmt->close();
        if ($aff === 0) throw new Exception('Aturan tidak ditemukan atau status tidak berubah.');
        echo json_encode(['success' => true, 'message' => $isActive ? 'Aturan diaktifkan.' : 'Aturan dijeda/dinonaktifkan.']);
        exit;
    }

    if ($action === 'delete_rule') {
        $ruleId = (int)($_POST['rule_id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM price_sync_rules WHERE id = ? AND tenant_id = ?");
        $stmt->bind_param('ii', $ruleId, $tenantId);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Aturan dihapus. Riwayat sinkronisasi tetap tersimpan.']);
        exit;
    }

    if ($action === 'list_history') {
        $fStore = (int)($_GET['store_id'] ?? 0);
        $fMethod = trim((string)($_GET['method'] ?? ''));
        $fStatus = trim((string)($_GET['status'] ?? ''));
        $fDate = trim((string)($_GET['date'] ?? ''));
        $fProduct = trim((string)($_GET['q'] ?? ''));

        $where = ["b.tenant_id = ?"];
        $types = 'i';
        $vals = [$tenantId];

        if ($fStore > 0) {
            $where[] = "(b.source_store_id = ? OR b.target_store_id = ?)";
            $types .= 'ii';
            array_push($vals, $fStore, $fStore);
        }
        if ($fMethod === 'manual' || $fMethod === 'auto') {
            $where[] = "b.method = ?";
            $types .= 's';
            $vals[] = $fMethod;
        }
        if (in_array($fStatus, ['success', 'partial', 'failed'], true)) {
            $where[] = "b.status = ?";
            $types .= 's';
            $vals[] = $fStatus;
        }
        if ($fDate !== '') {
            $where[] = "DATE(b.created_at) = ?";
            $types .= 's';
            $vals[] = $fDate;
        }
        if ($fProduct !== '') {
            $like = '%' . $fProduct . '%';
            $where[] = "EXISTS (SELECT 1 FROM price_sync_log_items li WHERE li.batch_id = b.id AND li.tenant_id = b.tenant_id AND li.produk_nama LIKE ?)";
            $types .= 's';
            $vals[] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $conn->prepare("SELECT b.* FROM price_sync_batches b WHERE {$whereSql} ORDER BY b.id DESC LIMIT 50");
        $stmt->bind_param($types, ...$vals);
        $stmt->execute();
        $batches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($batches as &$b) {
            $b['source_store_name'] = $storeIdSet[(int)$b['source_store_id']]['store_name'] ?? ('Toko #' . $b['source_store_id']);
            $b['target_store_name'] = $storeIdSet[(int)$b['target_store_id']]['store_name'] ?? ('Toko #' . $b['target_store_id']);
        }
        echo json_encode(['success' => true, 'batches' => $batches]);
        exit;
    }

    if ($action === 'get_batch_detail') {
        $batchId = (int)($_GET['batch_id'] ?? 0);
        $bStmt = $conn->prepare("SELECT * FROM price_sync_batches WHERE id = ? AND tenant_id = ? LIMIT 1");
        $bStmt->bind_param('ii', $batchId, $tenantId);
        $bStmt->execute();
        $batch = $bStmt->get_result()->fetch_assoc();
        $bStmt->close();
        if (!$batch) throw new Exception('Riwayat batch tidak ditemukan.');

        $iStmt = $conn->prepare("SELECT * FROM price_sync_log_items WHERE batch_id = ? AND tenant_id = ? ORDER BY id ASC LIMIT 300");
        $iStmt->bind_param('ii', $batchId, $tenantId);
        $iStmt->execute();
        $items = $iStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $iStmt->close();

        $batch['source_store_name'] = $storeIdSet[(int)$batch['source_store_id']]['store_name'] ?? ('Toko #' . $batch['source_store_id']);
        $batch['target_store_name'] = $storeIdSet[(int)$batch['target_store_id']]['store_name'] ?? ('Toko #' . $batch['target_store_id']);
        echo json_encode(['success' => true, 'batch' => $batch, 'items' => $items]);
        exit;
    }

    if ($action === 'list_conflicts') {
        $stmt = $conn->prepare("SELECT * FROM price_sync_conflicts WHERE tenant_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 100");
        $stmt->bind_param('i', $tenantId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$r) {
            $r['source_store_name'] = $storeIdSet[(int)$r['source_store_id']]['store_name'] ?? ('Toko #' . $r['source_store_id']);
            $r['target_store_name'] = $storeIdSet[(int)$r['target_store_id']]['store_name'] ?? ('Toko #' . $r['target_store_id']);
        }
        echo json_encode(['success' => true, 'conflicts' => $rows]);
        exit;
    }

    if ($action === 'resolve_conflict') {
        $conflictId = (int)($_POST['conflict_id'] ?? 0);
        $resolution = trim((string)($_POST['resolution'] ?? ''));
        if (!in_array($resolution, ['resolved_source', 'resolved_target', 'dismissed'], true)) {
            throw new Exception('Pilihan penyelesaian konflik tidak valid.');
        }

        $cStmt = $conn->prepare("SELECT * FROM price_sync_conflicts WHERE id = ? AND tenant_id = ? AND status = 'pending' LIMIT 1");
        $cStmt->bind_param('ii', $conflictId, $tenantId);
        $cStmt->execute();
        $conf = $cStmt->get_result()->fetch_assoc();
        $cStmt->close();
        if (!$conf) throw new Exception('Konflik tidak ditemukan atau sudah diselesaikan.');

        if ($resolution === 'resolved_source') {
            $res = price_sync_execute_sync(
                $conn,
                $tenantId,
                (int)$conf['source_store_id'],
                [(int)$conf['target_store_id']],
                [(int)$conf['source_produk_id']],
                [(string)$conf['price_type']],
                ['method' => 'manual', 'user_id' => $userId, 'user_name' => $userName, 'detect_conflicts' => false]
            );
            if (empty($res['success'])) {
                throw new Exception($res['message'] ?? 'Gagal menerapkan harga sumber.');
            }
        }

        $up = $conn->prepare("UPDATE price_sync_conflicts SET status = ?, resolved_by = ?, resolved_by_name = ?, resolved_at = NOW() WHERE id = ? AND tenant_id = ?");
        $up->bind_param('sisii', $resolution, $userId, $userName, $conflictId, $tenantId);
        $up->execute();
        $up->close();

        echo json_encode(['success' => true, 'message' => 'Konflik harga berhasil diselesaikan.']);
        exit;
    }

    throw new Exception('Aksi tidak dikenali.');
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
