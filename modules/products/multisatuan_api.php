<?php
/**
 * Multisatuan Server-Side Pagination & Search API
 * Paginates produk_satuan joined with produk and satuan (25 / 50 / 100 per page).
 * Supports both SSR inclusion from multisatuan.php and direct AJAX JSON requests.
 */

if (!function_exists('queryPaginatedMultisatuan')) {
    function queryPaginatedMultisatuan($conn, $params = []) {
        $t0 = microtime(true);

        $page = max(1, intval($params['page'] ?? 1));
        $perPage = intval($params['per_page'] ?? 25);
        if (!in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }
        $q = trim((string)($params['q'] ?? ''));
        $satuanFilter = isset($params['satuan_filter']) && $params['satuan_filter'] !== ''
            ? max(0, intval($params['satuan_filter']))
            : 0;
        $sort = strtolower(trim((string)($params['sort'] ?? 'nama_asc')));

        $hasActiveCol = false;
        $resActive = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
        if ($resActive && $resActive->num_rows > 0) {
            $hasActiveCol = true;
        }

        $hasKonvOverride = false;
        $resOv = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
        if ($resOv && $resOv->num_rows > 0) {
            $hasKonvOverride = true;
        }
        $konvExpr = $hasKonvOverride
            ? "COALESCE(ps.konversi_override, s.konversi, 1)"
            : "COALESCE(s.konversi, 1)";
        $ovSelect = $hasKonvOverride ? "ps.konversi_override" : "NULL AS konversi_override";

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
        $conds = ["ps.tenant_id = ?", "ps.store_id = ?", "p.tenant_id = ?", "p.store_id = ?", "s.tenant_id = ?", "s.store_id = ?"];
        $types = 'iiiiii';
        $args = [$tenantId, $storeId, $tenantId, $storeId, $tenantId, $storeId];

        if ($hasActiveCol) {
            $conds[] = "COALESCE(p.is_active, 1) = 1";
        }
        if ($satuanFilter > 0) {
            $conds[] = "ps.satuan_id = ?";
            $types .= 'i';
            $args[] = $satuanFilter;
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $conds[] = "(p.nama LIKE ? OR p.kode LIKE ? OR p.kode_bar LIKE ? OR COALESCE(ps.barcode, '') LIKE ? OR s.nama_satuan LIKE ?)";
            $types .= 'sssss';
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }

        $whereSql = !empty($conds) ? (' WHERE ' . implode(' AND ', $conds)) : '';

        // Filtered count
        $countSql = "SELECT COUNT(*) AS cnt
                     FROM produk_satuan ps
                     JOIN produk p ON ps.produk_id = p.id
                     JOIN satuan s ON ps.satuan_id = s.id" . $whereSql;

        $total = 0;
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

        // Unfiltered total_all
        $totalAll = $total;
        if ($q !== '' || $satuanFilter > 0) {
            $allSql = "SELECT COUNT(*) AS cnt
                       FROM produk_satuan ps
                       JOIN produk p ON ps.produk_id = p.id AND p.tenant_id = ps.tenant_id AND p.store_id = ps.store_id
                       WHERE ps.tenant_id = " . (int)$tenantId . " AND ps.store_id = " . (int)$storeId
                    . ($hasActiveCol ? " AND COALESCE(p.is_active, 1) = 1" : "");
            $allRes = $conn->query($allSql);
            if ($allRes) {
                $totalAll = (int)($allRes->fetch_assoc()['cnt'] ?? $total);
            }
        }

        $totalPages = max(1, (int)ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $orderMap = [
            'nama_asc' => "p.nama ASC, ps.is_default DESC, {$konvExpr} ASC",
            'nama_desc' => "p.nama DESC, ps.is_default DESC, {$konvExpr} ASC",
            'harga_desc' => "ps.harga_jual DESC, p.nama ASC",
            'harga_asc' => "ps.harga_jual ASC, p.nama ASC",
            'konversi_desc' => "{$konvExpr} DESC, p.nama ASC",
            'terbaru' => "ps.id DESC"
        ];
        $orderBy = $orderMap[$sort] ?? $orderMap['nama_asc'];

        $dataSql = "SELECT ps.id, ps.produk_id, ps.satuan_id,
                           p.kode AS produk_kode, p.kode_bar AS produk_barcode, p.nama AS produk_nama,
                           p.satuan_default, p.harga_jual AS harga_jual_utama,
                           s.nama_satuan, s.konversi, {$ovSelect},
                           {$konvExpr} AS konversi_aktif,
                           ps.harga_jual, ps.barcode, ps.is_default
                    FROM produk_satuan ps
                    JOIN produk p ON ps.produk_id = p.id
                    JOIN satuan s ON ps.satuan_id = s.id
                    {$whereSql}
                    ORDER BY {$orderBy}
                    LIMIT ? OFFSET ?";

        $items = [];
        $stmtData = $conn->prepare($dataSql);
        if ($stmtData) {
            $dTypes = $types . 'ii';
            $dArgs = array_merge($args, [$perPage, $offset]);
            $stmtData->bind_param($dTypes, ...$dArgs);
            $stmtData->execute();
            $res = $stmtData->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $items[] = [
                        'id' => (int)$row['id'],
                        'produk_id' => (int)$row['produk_id'],
                        'satuan_id' => (int)$row['satuan_id'],
                        'produk_kode' => (string)($row['produk_kode'] ?? ''),
                        'produk_barcode' => (string)($row['produk_barcode'] ?? ''),
                        'produk_nama' => (string)($row['produk_nama'] ?? ''),
                        'satuan_default' => (string)($row['satuan_default'] ?? 'pcs'),
                        'harga_jual_utama' => (float)($row['harga_jual_utama'] ?? 0),
                        'nama_satuan' => (string)($row['nama_satuan'] ?? ''),
                        'konversi' => (float)($row['konversi'] ?? 1),
                        'konversi_override' => $row['konversi_override'] !== null ? (float)$row['konversi_override'] : null,
                        'konversi_aktif' => (float)($row['konversi_aktif'] ?? 1),
                        'harga_jual' => (float)($row['harga_jual'] ?? 0),
                        'barcode' => (string)($row['barcode'] ?? ''),
                        'is_default' => (int)($row['is_default'] ?? 0)
                    ];
                }
            }
            $stmtData->close();
        }

        $from = $total > 0 ? ($offset + 1) : 0;
        $to = $total > 0 ? min($total, $offset + count($items)) : 0;

        return [
            'success' => true,
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_all' => $totalAll,
                'total_pages' => $totalPages,
                'from' => $from,
                'to' => $to
            ],
            'query_time_ms' => round((microtime(true) - $t0) * 1000, 2)
        ];
    }
}

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    header('Content-Type: application/json; charset=utf-8');

    if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    require_once dirname(__DIR__, 2) . '/config/db.php';
    require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
    enforceMenuAccess($conn, 'products');

    echo json_encode(queryPaginatedMultisatuan($conn, $_GET), JSON_UNESCAPED_UNICODE);
    exit;
}
