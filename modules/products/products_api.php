<?php
if (!function_exists('queryPaginatedProducts')) {
    function queryPaginatedProducts($conn, $params = []) {
        $page = max(1, (int)($params['page'] ?? 1));
        $perPageRaw = (int)($params['per_page'] ?? 50);
        $perPage = in_array($perPageRaw, [25, 50, 100], true) ? $perPageRaw : 50;

        $q = trim((string)($params['q'] ?? ''));
        $kategoriFilter = trim((string)($params['kategori_filter'] ?? ''));
        $statusFilter = trim((string)($params['status_filter'] ?? ''));
        $sort = trim((string)($params['sort'] ?? 'terbaru'));

        if (!function_exists('getCurrentTenantId')) {
            @require_once __DIR__ . '/../../helpers/tenant_helper.php';
        }
        $tenantId = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
        $storeId = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0;
        if ($tenantId <= 0 || $storeId <= 0) {
            return [
                'items' => [],
                'pagination' => ['page' => 1, 'per_page' => $perPage, 'total' => 0, 'total_all' => 0, 'total_pages' => 1, 'from' => 0, 'to' => 0]
            ];
        }
        $whereParts = ["p.tenant_id = ?", "p.store_id = ?"];
        $types = 'ii';
        $bindVals = [$tenantId, $storeId];
        $needsKategoriJoinForCount = false;

        if ($q !== '') {
            $like = '%' . $q . '%';
            $whereParts[] = "(p.kode LIKE ? OR p.kode_bar LIKE ? OR p.nama LIKE ? OR k.nama LIKE ? OR p.satuan_default LIKE ? OR EXISTS (SELECT 1 FROM produk_satuan ps_s JOIN satuan s_s ON ps_s.satuan_id = s_s.id WHERE ps_s.produk_id = p.id AND ps_s.tenant_id = p.tenant_id AND ps_s.store_id = p.store_id AND (ps_s.barcode LIKE ? OR s_s.nama_satuan LIKE ?)))";
            $types .= 'sssssss';
            array_push($bindVals, $like, $like, $like, $like, $like, $like, $like);
            $needsKategoriJoinForCount = true;
        }

        if ($kategoriFilter !== '' && is_numeric($kategoriFilter)) {
            $whereParts[] = "p.kategori_id = ?";
            $types .= 'i';
            $bindVals[] = (int)$kategoriFilter;
        }

        if ($statusFilter !== '' && ($statusFilter === '0' || $statusFilter === '1')) {
            $whereParts[] = "p.is_active = ?";
            $types .= 'i';
            $bindVals[] = (int)$statusFilter;
        }

        $whereSql = !empty($whereParts) ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

        $orderMap = [
            'terbaru' => 'p.id DESC',
            'nama' => 'p.nama ASC',
            'nama_desc' => 'p.nama DESC',
            'kategori' => 'k.nama ASC, p.nama ASC',
            'stok_desc' => 'p.stok DESC, p.nama ASC',
            'stok_asc' => 'p.stok ASC, p.nama ASC',
            'harga_desc' => 'p.harga_jual DESC, p.nama ASC',
            'harga_asc' => 'p.harga_jual ASC, p.nama ASC'
        ];
        $orderBy = $orderMap[$sort] ?? 'p.id DESC';

        // 1. Total filtered count
        $countJoin = $needsKategoriJoinForCount ? 'LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id' : '';
        $countSql = "SELECT COUNT(*) AS cnt FROM produk p $countJoin $whereSql";
        $total = 0;
        if ($types !== '') {
            $stmtCount = $conn->prepare($countSql);
            if ($stmtCount) {
                $stmtCount->bind_param($types, ...$bindVals);
                $stmtCount->execute();
                $resCount = $stmtCount->get_result();
                if ($resCount && ($rc = $resCount->fetch_assoc())) {
                    $total = (int)$rc['cnt'];
                }
                $stmtCount->close();
            }
        } else {
            $resCount = $conn->query($countSql);
            if ($resCount && ($rc = $resCount->fetch_assoc())) {
                $total = (int)$rc['cnt'];
            }
        }

        $totalPages = max(1, (int)ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        // 2. Paginated items
        $dataSql = "SELECT p.id, p.kode, p.kode_bar, p.nama, p.kategori_id, p.satuan_default,
                           p.harga_beli, p.harga_jual, p.stok, p.is_active,
                           k.nama AS kategori_nama
                    FROM produk p
                    LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id
                    $whereSql
                    ORDER BY $orderBy
                    LIMIT ? OFFSET ?";

        $items = [];
        $stmtData = $conn->prepare($dataSql);
        if ($stmtData) {
            $dataTypes = $types . 'ii';
            $dataVals = array_merge($bindVals, [$perPage, $offset]);
            $stmtData->bind_param($dataTypes, ...$dataVals);
            $stmtData->execute();
            $resData = $stmtData->get_result();
            if ($resData) {
                while ($r = $resData->fetch_assoc()) {
                    $items[] = [
                        'id' => (int)$r['id'],
                        'kode' => (string)($r['kode'] ?? ''),
                        'kode_bar' => (string)($r['kode_bar'] ?? ''),
                        'nama' => (string)($r['nama'] ?? ''),
                        'kategori_id' => $r['kategori_id'] !== null ? (int)$r['kategori_id'] : null,
                        'kategori_nama' => (string)($r['kategori_nama'] ?? ''),
                        'satuan_default' => (string)($r['satuan_default'] ?? 'pcs'),
                        'harga_beli' => (float)($r['harga_beli'] ?? 0),
                        'harga_jual' => (float)($r['harga_jual'] ?? 0),
                        'stok' => (float)($r['stok'] ?? 0),
                        'is_active' => isset($r['is_active']) ? (int)$r['is_active'] : 1
                    ];
                }
            }
            $stmtData->close();
        }

        $totalAll = $total;
        if ($whereSql !== '') {
            $resAll = $conn->query("SELECT COUNT(*) AS cnt FROM produk WHERE tenant_id = " . (int)$tenantId . " AND store_id = " . (int)$storeId);
            if ($resAll && ($ra = $resAll->fetch_assoc())) {
                $totalAll = (int)$ra['cnt'];
            }
        }

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_all' => $totalAll,
                'total_pages' => $totalPages,
                'from' => $total > 0 ? ($offset + 1) : 0,
                'to' => min($total, $offset + count($items))
            ]
        ];
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    session_start();
    header('Content-Type: application/json; charset=utf-8');

    if (!isset($_SESSION['loggedin'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    require_once dirname(__DIR__, 2) . '/config/db.php';
    require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
    enforceMenuAccess($conn, 'products');

    $tStart = microtime(true);
    $result = queryPaginatedProducts($conn, $_GET);
    $elapsedMs = round((microtime(true) - $tStart) * 1000, 2);

    echo json_encode([
        'success' => true,
        'items' => $result['items'],
        'pagination' => $result['pagination'],
        'query_time_ms' => $elapsedMs
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
