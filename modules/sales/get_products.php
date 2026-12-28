<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/bundle_helper.php';

header('Content-Type: application/json; charset=utf-8');

$tStart = microtime(true);
$mode = strtolower(trim((string)($_GET['mode'] ?? '')));

// Schema checks (fast)
$has_active_column = false;
$active_col = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
if ($active_col && $active_col->num_rows > 0) {
    $has_active_column = true;
}

$has_kategori_column = false;
$kat_col = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
if ($kat_col && $kat_col->num_rows > 0) {
    $has_kategori_column = true;
}

$has_ps_table = false;
$check_ps = $conn->query("SHOW TABLES LIKE 'produk_satuan'");
if ($check_ps && $check_ps->num_rows > 0) {
    $has_ps_table = true;
}

$has_hb_table = false;
$check_hb = $conn->query("SHOW TABLES LIKE 'harga_bertingkat'");
if ($check_hb && $check_hb->num_rows > 0) {
    $has_hb_table = true;
}

$has_foto_column = false;
$foto_col = $conn->query("SHOW COLUMNS FROM produk LIKE 'foto'");
if ($foto_col && $foto_col->num_rows > 0) {
    $has_foto_column = true;
}
$foto_select_expr = $has_foto_column
    ? "COALESCE(NULLIF(p.foto, ''), p.bundle_foto) AS foto"
    : "p.bundle_foto AS foto";
$active_select_expr = $has_active_column ? "COALESCE(p.is_active, 1) AS is_active" : "1 AS is_active";
$active_plain_expr = $has_active_column ? "COALESCE(is_active, 1) AS is_active" : "1 AS is_active";

/**
 * Helper: Hydrate 1..N product rows with bundle_components, satuan_list, tier_rules, tax_policy.
 */
function hydrateSalesProductRows($conn, $rows, $has_ps_table, $has_hb_table, $globalTax, $tenantId = null, $storeId = null) {
    if (empty($rows)) return [];
    $tenantId = $tenantId !== null ? (int)$tenantId : (int)getCurrentTenantId();
    $storeId = $storeId !== null ? (int)$storeId : (int)getCurrentStoreId();

    $productIds = [];
    $bundleIds = [];
    foreach ($rows as $r) {
        $pid = (int)($r['id'] ?? 0);
        if ($pid > 0) {
            $productIds[] = $pid;
            if ((int)($r['is_bundle'] ?? 0) === 1) {
                $bundleIds[] = $pid;
            }
        }
    }
    $productIds = array_values(array_unique($productIds));
    $bundleIds = array_values(array_unique($bundleIds));

    // Bundle components only for bundle IDs in this batch
    $bundle_comp_map = [];
    if (!empty($bundleIds)) {
        $inBundles = implode(',', $bundleIds);
        $bcRes = @$conn->query("
            SELECT bc.*, cp.nama AS component_nama, cp.kode AS component_kode, cp.stok AS component_stok,
                   cp.satuan_default AS component_satuan_default, cp.is_active AS component_is_active, cp.is_bundle AS component_is_bundle
            FROM bundle_components bc
            JOIN produk cp ON cp.id = bc.component_product_id AND cp.tenant_id = bc.tenant_id AND cp.store_id = bc.store_id
            WHERE bc.bundle_product_id IN ({$inBundles}) AND bc.tenant_id = {$tenantId} AND bc.store_id = {$storeId}
            ORDER BY bc.bundle_product_id ASC, bc.id ASC
        ");
        if ($bcRes && $bcRes->num_rows > 0) {
            while ($bc = $bcRes->fetch_assoc()) {
                $bid = (int)$bc['bundle_product_id'];
                if (!isset($bundle_comp_map[$bid])) $bundle_comp_map[$bid] = [];
                $bundle_comp_map[$bid][] = $bc;
            }
        }
    }

    // Multisatuan only for product IDs in this batch
    $satuan_map = [];
    if ($has_ps_table && !empty($productIds)) {
        $inProds = implode(',', $productIds);
        $satuan_query = "SELECT ps.produk_id, ps.id as ps_id, s.id as satuan_id, s.nama_satuan,
                                COALESCE(ps.konversi_override, s.konversi) as konversi,
                                ps.harga_jual as satuan_harga, ps.is_default, ps.barcode
                         FROM produk_satuan ps
                         JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
                         WHERE ps.produk_id IN ({$inProds}) AND ps.tenant_id = {$tenantId} AND ps.store_id = {$storeId}
                         ORDER BY ps.produk_id ASC, COALESCE(ps.konversi_override, s.konversi) ASC";
        $satuan_res = $conn->query($satuan_query);
        if ($satuan_res && $satuan_res->num_rows > 0) {
            while ($s_row = $satuan_res->fetch_assoc()) {
                $pid = (int)$s_row['produk_id'];
                if (!isset($satuan_map[$pid])) $satuan_map[$pid] = [];
                $satuan_map[$pid][] = $s_row;
            }
        }
    }

    // Smart pricing tiers only for product IDs in this batch
    $tier_map = [];
    if ($has_hb_table && !empty($productIds)) {
        $inProds = implode(',', $productIds);
        $tier_query = "SELECT hb.id, hb.produk_id, hb.satuan_id, hb.level_id, hb.min_qty, hb.max_qty, hb.harga_satuan, hb.is_active,
                              lp.nama as nama_level, lp.kode as kode_level
                       FROM harga_bertingkat hb
                       JOIN level_pelanggan lp ON hb.level_id = lp.id AND lp.tenant_id = hb.tenant_id AND lp.store_id = hb.store_id
                       WHERE hb.produk_id IN ({$inProds}) AND hb.tenant_id = " . (int)$tenantId . " AND hb.store_id = " . (int)$storeId . " AND hb.is_active = 1 AND lp.is_active = 1
                       ORDER BY hb.produk_id ASC, hb.level_id ASC, hb.min_qty ASC";
        $tier_res = $conn->query($tier_query);
        if ($tier_res && $tier_res->num_rows > 0) {
            while ($t_row = $tier_res->fetch_assoc()) {
                $pid = (int)$t_row['produk_id'];
                if (!isset($tier_map[$pid])) $tier_map[$pid] = [];
                $tier_map[$pid][] = [
                    'id' => (int)$t_row['id'],
                    'satuan_id' => $t_row['satuan_id'] ? (int)$t_row['satuan_id'] : null,
                    'level_id' => (int)$t_row['level_id'],
                    'min_qty' => (int)$t_row['min_qty'],
                    'max_qty' => $t_row['max_qty'] !== null ? (int)$t_row['max_qty'] : null,
                    'harga_satuan' => (float)$t_row['harga_satuan'],
                    'nama_level' => $t_row['nama_level'],
                    'kode_level' => $t_row['kode_level'],
                    'is_active' => (int)($t_row['is_active'] ?? 1)
                ];
            }
        }
    }

    $products = [];
    foreach ($rows as $row) {
        $product_id = (int)$row['id'];
        $satuan_list = $satuan_map[$product_id] ?? [];
        $default_satuan = null;
        $default_by_name = null;
        $smallest_satuan = null;
        $preferred_satuan_name = trim((string)($row['satuan_default'] ?? ''));

        foreach ($satuan_list as $satuan_row) {
            if (!$smallest_satuan) $smallest_satuan = $satuan_row;
            if ($preferred_satuan_name !== '' && strcasecmp($satuan_row['nama_satuan'], $preferred_satuan_name) === 0) {
                $default_by_name = $satuan_row;
            }
            if ($satuan_row['is_default']) {
                $default_satuan = $satuan_row;
            }
        }

        if (empty($satuan_list)) {
            $satuan_list = [[
                'ps_id' => null,
                'satuan_id' => null,
                'nama_satuan' => $preferred_satuan_name,
                'konversi' => 1,
                'satuan_harga' => $row['harga_jual'],
                'is_default' => true
            ]];
            $default_satuan = $satuan_list[0];
            $smallest_satuan = $satuan_list[0];
        }

        $is_bundle = ((int)($row['is_bundle'] ?? 0) === 1);
        if ($is_bundle) {
            if (!isBundlePromoActiveNow($row)) {
                continue;
            }
            $bComps = $bundle_comp_map[$product_id] ?? [];
            $row['stok'] = computeBundleAvailableStockFromComponents($bComps);
            $row['bundle_components'] = array_map(function ($c) {
                return [
                    'component_product_id' => (int)$c['component_product_id'],
                    'nama' => $c['component_nama'],
                    'component_nama' => $c['component_nama'],
                    'kode' => $c['component_kode'],
                    'qty' => (float)$c['quantity'],
                    'quantity' => (float)$c['quantity'],
                    'satuan' => $c['satuan_nama'],
                    'konversi' => (float)$c['konversi'],
                    'stok_base' => (float)$c['component_stok'],
                    'component_stok' => (float)$c['component_stok'],
                    'satuan_default' => $c['component_satuan_default'] ?: 'pcs',
                    'component_satuan_default' => $c['component_satuan_default'] ?: 'pcs',
                    'component_is_active' => (int)($c['component_is_active'] ?? 1),
                ];
            }, $bComps);
        } else {
            $row['bundle_components'] = [];
        }

        $row['is_bundle'] = $is_bundle ? 1 : 0;
        $row['tax_policy'] = resolveProductSalesTaxPolicy($conn, $row, null, $globalTax);
        $row['satuan_list'] = $satuan_list;
        $row['default_satuan'] = $default_by_name ?? $default_satuan ?? $smallest_satuan;
        $row['smallest_satuan'] = $smallest_satuan;
        $row['tier_rules'] = $is_bundle ? [] : ($tier_map[$product_id] ?? []);
        $row['has_detail'] = true;
        $products[] = $row;
    }

    return $products;
}

// =========================================================================
// MODE 1: SERVER-SIDE SEARCH (Lightweight, LIMIT 15 by default)
// =========================================================================
if ($mode === 'search') {
    $q = trim((string)($_GET['q'] ?? ''));
    $kategoriId = isset($_GET['kategori_id']) && $_GET['kategori_id'] !== '' ? intval($_GET['kategori_id']) : 0;
    $kategoriNama = trim((string)($_GET['kategori_nama'] ?? ''));
    $includeCategories = ((string)($_GET['include_categories'] ?? '') === '1');
    $limit = intval($_GET['limit'] ?? 20);
    if ($limit < 1) $limit = 20;
    if ($limit > 50) $limit = 50;
    $offset = max(0, intval($_GET['offset'] ?? 0));

    $tenantId = getCurrentTenantId();
    $storeId = getCurrentStoreId();
    $conds = ['p.tenant_id = ?', 'p.store_id = ?'];
    $types = 'ii';
    $args = [$tenantId, $storeId];

    if ($has_active_column) {
        $conds[] = 'p.is_active = 1';
    }
    if ($has_kategori_column && $kategoriId > 0) {
        $conds[] = 'p.kategori_id = ?';
        $types .= 'i';
        $args[] = $kategoriId;
    } elseif ($has_kategori_column && $kategoriNama !== '' && strcasecmp($kategoriNama, 'Semua') !== 0) {
        if (strcasecmp($kategoriNama, 'Lainnya') === 0) {
            $conds[] = "(p.kategori_id IS NULL OR p.kategori_id = 0 OR k.id IS NULL OR LOWER(k.nama) = 'lainnya')";
        } else {
            $conds[] = 'LOWER(k.nama) = LOWER(?)';
            $types .= 's';
            $args[] = $kategoriNama;
        }
    }
    if ($q !== '') {
        $like = '%' . $q . '%';
        if ($has_ps_table) {
            $conds[] = '(p.nama LIKE ? OR p.kode LIKE ? OR p.kode_bar LIKE ? OR EXISTS (SELECT 1 FROM produk_satuan ps_b WHERE ps_b.produk_id = p.id AND ps_b.barcode LIKE ?))';
            $types .= 'ssss';
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        } else {
            $conds[] = '(p.nama LIKE ? OR p.kode LIKE ? OR p.kode_bar LIKE ?)';
            $types .= 'sss';
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }
    }

    $whereSql = !empty($conds) ? (' WHERE ' . implode(' AND ', $conds)) : '';

    $selectKat = $has_kategori_column
        ? "p.kategori_id, COALESCE(k.nama, 'Lainnya') AS kategori_nama"
        : "0 AS kategori_id, 'Semua' AS kategori_nama";
    $joinKat = $has_kategori_column ? " LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id" : "";

    // Total matching products for pagination state
    $total = 0;
    $countSql = "SELECT COUNT(*) AS cnt FROM produk p{$joinKat}{$whereSql}";
    $stmtCount = $conn->prepare($countSql);
    if ($stmtCount) {
        if ($types !== '') {
            $stmtCount->bind_param($types, ...$args);
        }
        $stmtCount->execute();
        $cRow = $stmtCount->get_result()->fetch_assoc();
        $total = (int)($cRow['cnt'] ?? 0);
        $stmtCount->close();
    }

    $sql = "SELECT p.id, p.kode, p.kode_bar, p.nama, {$foto_select_expr}, p.harga_jual, p.harga_beli, p.stok,
                   p.satuan_default, {$active_select_expr}, COALESCE(p.is_bundle, 0) AS is_bundle,
                   p.bundle_harga_normal, p.bundle_diskon_nominal, p.bundle_diskon_persen,
                   p.bundle_tgl_mulai, p.bundle_tgl_berakhir, p.bundle_foto,
                   {$selectKat}
            FROM produk p{$joinKat}{$whereSql}
            ORDER BY p.is_bundle DESC, p.nama ASC, p.id ASC
            LIMIT ? OFFSET ?";

    $stmt = $conn->prepare($sql);
    $items = [];
    $rawFetchedCount = 0;
    if ($stmt) {
        $qTypes = $types . 'ii';
        $qArgs = array_merge($args, [$limit, $offset]);
        $stmt->bind_param($qTypes, ...$qArgs);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rawFetchedCount++;
                $isBundle = ((int)($r['is_bundle'] ?? 0) === 1);
                if ($isBundle && !isBundlePromoActiveNow($r)) {
                    continue;
                }
                $r['is_bundle'] = $isBundle ? 1 : 0;
                $r['has_detail'] = false;
                $items[] = $r;
            }
        }
        $stmt->close();
    }

    // Batch fetch unit counts and bundle virtual stock for the <=15 rows
    if (!empty($items)) {
        $pids = array_map(fn($x) => (int)$x['id'], $items);
        $inIds = implode(',', $pids);

        $unitCounts = [];
        if ($has_ps_table) {
            $ucRes = $conn->query("SELECT produk_id, COUNT(*) AS cnt FROM produk_satuan WHERE produk_id IN ({$inIds}) AND tenant_id = {$tenantId} AND store_id = {$storeId} GROUP BY produk_id");
            if ($ucRes) {
                while ($uc = $ucRes->fetch_assoc()) {
                    $unitCounts[(int)$uc['produk_id']] = (int)$uc['cnt'];
                }
            }
        }

        $bundleIds = array_values(array_map(fn($x) => (int)$x['id'], array_filter($items, fn($x) => (int)$x['is_bundle'] === 1)));
        $bundleComps = [];
        if (!empty($bundleIds)) {
            $inB = implode(',', $bundleIds);
            $bcRes = @$conn->query("SELECT bc.*, cp.stok AS component_stok, COALESCE(cp.is_active, 1) AS component_is_active, COALESCE(cp.is_bundle, 0) AS component_is_bundle FROM bundle_components bc JOIN produk cp ON cp.id = bc.component_product_id AND cp.tenant_id = bc.tenant_id AND cp.store_id = bc.store_id WHERE bc.bundle_product_id IN ({$inB}) AND bc.tenant_id = {$tenantId} AND bc.store_id = {$storeId}");
            if ($bcRes) {
                while ($bc = $bcRes->fetch_assoc()) {
                    $bid = (int)$bc['bundle_product_id'];
                    if (!isset($bundleComps[$bid])) $bundleComps[$bid] = [];
                    $bundleComps[$bid][] = $bc;
                }
            }
        }

        foreach ($items as &$it) {
            $pid = (int)$it['id'];
            $it['unit_count'] = $unitCounts[$pid] ?? 1;
            if ((int)$it['is_bundle'] === 1) {
                $it['stok'] = computeBundleAvailableStockFromComponents($bundleComps[$pid] ?? []);
            }
        }
        unset($it);
    }

    $categoriesList = null;
    if ($includeCategories && $has_kategori_column) {
        $categoriesList = [];
        $katStmt = $conn->prepare("SELECT id, nama FROM kategori WHERE tenant_id = ? AND store_id = ? ORDER BY nama ASC");
        if ($katStmt) {
            $katStmt->bind_param('ii', $tenantId, $storeId);
            $katStmt->execute();
            $katRes = $katStmt->get_result();
            while ($katRes && $kr = $katRes->fetch_assoc()) {
                $categoriesList[] = [
                    'id' => (int)$kr['id'],
                    'nama' => (string)$kr['nama']
                ];
            }
            $katStmt->close();
        }
    }

    $nextOffset = $offset + $rawFetchedCount;
    $hasMore = ($rawFetchedCount >= $limit) && ($nextOffset < $total);

    $payload = [
        'success' => true,
        'items' => $items,
        'total' => $total,
        'limit' => $limit,
        'offset' => $offset,
        'next_offset' => $nextOffset,
        'has_more' => $hasMore,
        'query_time_ms' => round((microtime(true) - $tStart) * 1000, 2)
    ];
    if ($categoriesList !== null) {
        $payload['categories'] = $categoriesList;
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// MODE 2: ON-DEMAND SINGLE PRODUCT DETAIL (Satuan + Smart Pricing + Tax + Bundle)
// =========================================================================
if ($mode === 'detail') {
    $globalTax = getGlobalTaxSettings($conn);
    $id = intval($_GET['id'] ?? 0);
    $kode = trim((string)($_GET['kode'] ?? ''));
    $barcode = trim((string)($_GET['barcode'] ?? ''));

    $matchedPsId = null;
    $matchedSatuanId = null;

    if ($id <= 0 && $kode === '' && $barcode === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Parameter produk tidak valid']);
        exit;
    }

    // If barcode is provided and doesn't match produk.kode_bar/kode directly, check produk_satuan.barcode
    $tenantId = getCurrentTenantId();
    $storeId = getCurrentStoreId();
    if ($id <= 0 && $barcode !== '' && $has_ps_table) {
        $stmtPsBar = $conn->prepare("SELECT ps.produk_id, ps.id AS ps_id, ps.satuan_id FROM produk_satuan ps JOIN produk p ON p.id = ps.produk_id WHERE p.tenant_id = ? AND p.store_id = ? AND ps.tenant_id = p.tenant_id AND ps.store_id = p.store_id AND ps.barcode = ?" . ($has_active_column ? " AND p.is_active = 1" : "") . " LIMIT 1");
        if ($stmtPsBar) {
            $stmtPsBar->bind_param('iis', $tenantId, $storeId, $barcode);
            $stmtPsBar->execute();
            $psBarRow = $stmtPsBar->get_result()->fetch_assoc();
            $stmtPsBar->close();
            if ($psBarRow) {
                $id = (int)$psBarRow['produk_id'];
                $matchedPsId = (int)$psBarRow['ps_id'];
                $matchedSatuanId = (int)$psBarRow['satuan_id'];
            }
        }
    }

    $selectKat = $has_kategori_column
        ? "p.kategori_id, k.pajak_penjualan_mode AS cat_pajak_mode, k.pajak_penjualan_persen AS cat_pajak_persen, COALESCE(k.nama, 'Lainnya') AS kategori_nama"
        : "0 AS kategori_id, 'inherit' AS cat_pajak_mode, NULL AS cat_pajak_persen, 'Semua' AS kategori_nama";
    $joinKat = $has_kategori_column ? " LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id" : "";

    $whereParts = ['p.tenant_id = ?', 'p.store_id = ?'];
    $types = 'ii';
    $args = [$tenantId, $storeId];
    if ($has_active_column) $whereParts[] = 'p.is_active = 1';

    if ($id > 0) {
        $whereParts[] = 'p.id = ?';
        $types .= 'i';
        $args[] = $id;
    } elseif ($kode !== '') {
        $whereParts[] = '(p.kode = ? OR p.kode_bar = ?)';
        $types .= 'ss';
        $args[] = $kode;
        $args[] = $kode;
    } else {
        $whereParts[] = '(p.kode_bar = ? OR p.kode = ?)';
        $types .= 'ss';
        $args[] = $barcode;
        $args[] = $barcode;
    }

    $sql = "SELECT p.id, p.kode, p.kode_bar, p.nama, {$foto_select_expr}, p.harga_jual, p.harga_beli, p.stok, p.satuan_default,
                   p.pajak_penjualan_mode, p.pajak_penjualan_persen, {$active_select_expr},
                   COALESCE(p.is_bundle, 0) AS is_bundle, p.bundle_harga_normal, p.bundle_diskon_nominal, p.bundle_diskon_persen,
                   p.bundle_tgl_mulai, p.bundle_tgl_berakhir, p.bundle_foto,
                   {$selectKat}
            FROM produk p{$joinKat}
            WHERE " . implode(' AND ', $whereParts) . "
            LIMIT 1";

    $rawRows = [];
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$args);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $rawRows[] = $row;
        }
        $stmt->close();
    }

    $hydrated = hydrateSalesProductRows($conn, $rawRows, $has_ps_table, $has_hb_table, $globalTax, $tenantId, $storeId);
    if (empty($hydrated)) {
        echo json_encode([
            'success' => false,
            'message' => 'Produk tidak ditemukan atau tidak aktif',
            'query_time_ms' => round((microtime(true) - $tStart) * 1000, 2)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $item = $hydrated[0];
    if ($matchedPsId !== null) {
        $item['matched_ps_id'] = $matchedPsId;
        $item['matched_satuan_id'] = $matchedSatuanId;
    }

    echo json_encode([
        'success' => true,
        'item' => $item,
        'query_time_ms' => round((microtime(true) - $tStart) * 1000, 2)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// DEFAULT MODE (Full catalog array for offline snapshot / backward compat)
// =========================================================================
$globalTax = getGlobalTaxSettings($conn);
$tenantId = (int)getCurrentTenantId();
$storeId = (int)getCurrentStoreId();
if ($has_kategori_column) {
    $query = "SELECT p.id, p.kode, p.kode_bar, p.nama, {$foto_select_expr}, p.harga_jual, p.harga_beli, p.stok, p.satuan_default, p.kategori_id,
                     p.pajak_penjualan_mode, p.pajak_penjualan_persen, {$active_select_expr},
                     COALESCE(p.is_bundle, 0) AS is_bundle, p.bundle_harga_normal, p.bundle_diskon_nominal, p.bundle_diskon_persen,
                     p.bundle_tgl_mulai, p.bundle_tgl_berakhir, p.bundle_foto,
                     k.pajak_penjualan_mode AS cat_pajak_mode, k.pajak_penjualan_persen AS cat_pajak_persen,
                     COALESCE(k.nama, 'Lainnya') as kategori_nama
              FROM produk p
              LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id
              WHERE p.tenant_id = {$tenantId} AND p.store_id = {$storeId}"
           . ($has_active_column ? " AND p.is_active = 1" : "")
           . " ORDER BY p.is_bundle DESC, p.nama ASC";
} else {
    $foto_plain_expr = $has_foto_column ? "COALESCE(NULLIF(foto, ''), bundle_foto) AS foto" : "bundle_foto AS foto";
    $query = "SELECT id, kode, kode_bar, nama, {$foto_plain_expr}, harga_jual, harga_beli, stok, satuan_default, 0 as kategori_id,
                     pajak_penjualan_mode, pajak_penjualan_persen, {$active_plain_expr},
                     COALESCE(is_bundle, 0) AS is_bundle, bundle_harga_normal, bundle_diskon_nominal, bundle_diskon_persen,
                     bundle_tgl_mulai, bundle_tgl_berakhir, bundle_foto,
                     'inherit' AS cat_pajak_mode, NULL AS cat_pajak_persen,
                     'Semua' as kategori_nama FROM produk
              WHERE tenant_id = {$tenantId} AND store_id = {$storeId}"
           . ($has_active_column ? " AND is_active = 1" : "")
           . " ORDER BY is_bundle DESC, nama ASC";
}

$result = $conn->query($query);
$rawRows = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $rawRows[] = $row;
    }
}

$products = hydrateSalesProductRows($conn, $rawRows, $has_ps_table, $has_hb_table, $globalTax, $tenantId, $storeId);
echo json_encode($products, JSON_UNESCAPED_UNICODE);
