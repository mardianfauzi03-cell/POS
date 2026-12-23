<?php
/**
 * Stock Report Server-Side Pagination & Filter API
 * Supports both direct HTTP JSON requests and SSR inclusion from stock_report.php.
 */
require_once dirname(__DIR__, 2) . '/helpers/expiry_helper.php';

if (!function_exists('getProductInitials')) {
    function getProductInitials($name) {
        $name = trim(strip_tags((string)$name));
        if ($name === '') return 'Pr';
        $clean = preg_replace('/^[^\p{L}\p{N}]+/u', '', $name);
        if ($clean === '' || $clean === null) return 'Pr';
        $first = mb_substr($clean, 0, 1, 'UTF-8');
        $second = mb_substr($clean, 1, 1, 'UTF-8');
        return mb_strtoupper($first, 'UTF-8') . mb_strtolower($second, 'UTF-8');
    }
}

if (!function_exists('formatMultisatuanStock')) {
    function formatMultisatuanStock($stokBase, $satuanDefault, $unitList) {
        $fmtQty = function($val) {
            $s = number_format((float)$val, 3, ',', '.');
            if (strpos($s, ',') !== false) {
                $s = rtrim(rtrim($s, '0'), ',');
            }
            return $s;
        };

        $baseUnit = trim((string)$satuanDefault);
        if ($baseUnit === '') $baseUnit = 'pcs';
        $effectiveBaseUnit = $baseUnit;

        $largerUnits = [];
        $seenKonv = [];
        foreach ((array)$unitList as $u) {
            $name = trim((string)($u['nama_satuan'] ?? ''));
            $konv = (float)($u['konversi'] ?? 1);
            if ($name === '' || $konv <= 0) continue;
            if (abs($konv - 1.0) <= 0.0001) {
                $effectiveBaseUnit = $name;
                continue;
            }
            if ($konv > 1.0001) {
                $kKey = number_format($konv, 4, '.', '');
                if (!isset($seenKonv[$kKey])) {
                    $seenKonv[$kKey] = true;
                    $largerUnits[] = [
                        'nama_satuan' => $name,
                        'konversi' => $konv
                    ];
                }
            }
        }

        if (empty($largerUnits)) {
            return [
                'display' => $fmtQty($stokBase) . ' ' . $effectiveBaseUnit,
                'sub' => '',
                'base_unit' => $effectiveBaseUnit
            ];
        }

        usort($largerUnits, function($a, $b) {
            return $b['konversi'] <=> $a['konversi'];
        });

        $rem = (float)$stokBase;
        if ($rem <= 0.0001) {
            return [
                'display' => $fmtQty($rem) . ' ' . $effectiveBaseUnit,
                'sub' => '',
                'base_unit' => $effectiveBaseUnit
            ];
        }

        $parts = [];
        $infoParts = [];
        foreach ($largerUnits as $u) {
            $konv = (float)$u['konversi'];
            $uName = $u['nama_satuan'];
            $infoParts[] = '1 ' . $uName . ' = ' . $fmtQty($konv) . ' ' . $effectiveBaseUnit;
            if (($rem + 1e-6) >= $konv) {
                $whole = (int)floor(($rem + 1e-6) / $konv);
                if ($whole > 0) {
                    $parts[] = number_format($whole, 0, ',', '.') . ' ' . $uName;
                    $rem -= ($whole * $konv);
                    if ($rem < 0) $rem = 0.0;
                }
            }
        }

        if ($rem > 0.0001 || empty($parts)) {
            $parts[] = $fmtQty($rem) . ' ' . $effectiveBaseUnit;
        }

        $display = implode(' ', $parts);
        $sub = 'Total: ' . $fmtQty($stokBase) . ' ' . $effectiveBaseUnit;
        if (!empty($infoParts)) {
            $sub .= ' (' . implode(', ', $infoParts) . ')';
        }

        return [
            'display' => $display,
            'sub' => $sub,
            'base_unit' => $effectiveBaseUnit
        ];
    }
}

if (!function_exists('queryStockReportData')) {
    function queryStockReportData($conn, $params = []) {
        $t0 = microtime(true);

        $q = trim((string)($params['q'] ?? ''));
        $kategoriFilter = isset($params['kategori_filter']) && $params['kategori_filter'] !== ''
            ? max(0, intval($params['kategori_filter']))
            : 0;
        $statusFilter = strtolower(trim((string)($params['status_filter'] ?? 'all')));
        if (!in_array($statusFilter, ['all', 'tersedia', 'sedikit', 'habis'], true)) {
            $statusFilter = 'all';
        }

        $sort = strtolower(trim((string)($params['sort'] ?? 'nama_asc')));
        $mode = strtolower(trim((string)($params['mode'] ?? 'paged')));
        $isAllMode = ($mode === 'all');

        $perPage = intval($params['per_page'] ?? 25);
        if (!in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }
        $page = max(1, intval($params['page'] ?? 1));

        // Schema checks
        $hasActiveCol = false;
        $resActive = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
        if ($resActive && $resActive->num_rows > 0) {
            $hasActiveCol = true;
        }

        $hasKatTable = false;
        $resKat = $conn->query("SHOW TABLES LIKE 'kategori'");
        if ($resKat && $resKat->num_rows > 0) {
            $hasKatTable = true;
        }

        $tenantId = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 1;
        $storeId = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 1;
        $baseConds = ['p.tenant_id = ?', 'p.store_id = ?'];
        $baseTypes = 'ii';
        $baseArgs = [$tenantId, $storeId];

        if ($hasActiveCol) {
            $baseConds[] = 'p.is_active = 1';
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $baseConds[] = '(p.nama LIKE ? OR p.kode LIKE ? OR p.kode_bar LIKE ?)';
            $baseTypes .= 'sss';
            $baseArgs[] = $like;
            $baseArgs[] = $like;
            $baseArgs[] = $like;
        }
        if ($hasKatTable && $kategoriFilter > 0) {
            $baseConds[] = 'p.kategori_id = ?';
            $baseTypes .= 'i';
            $baseArgs[] = $kategoriFilter;
        }

        $baseWhere = !empty($baseConds) ? (' WHERE ' . implode(' AND ', $baseConds)) : '';

        // 1. Status pill counts (for active search + category)
        $countSql = "SELECT
                        COUNT(*) AS count_all,
                        COALESCE(SUM(CASE WHEN p.stok > 10 THEN 1 ELSE 0 END), 0) AS count_tersedia,
                        COALESCE(SUM(CASE WHEN p.stok > 0 AND p.stok <= 10 THEN 1 ELSE 0 END), 0) AS count_sedikit,
                        COALESCE(SUM(CASE WHEN p.stok <= 0 THEN 1 ELSE 0 END), 0) AS count_habis
                     FROM produk p" . $baseWhere;

        $countAll = 0;
        $countTersedia = 0;
        $countSedikit = 0;
        $countHabis = 0;

        $stmtCount = $conn->prepare($countSql);
        if ($stmtCount) {
            if ($baseTypes !== '') {
                $stmtCount->bind_param($baseTypes, ...$baseArgs);
            }
            $stmtCount->execute();
            $cRow = $stmtCount->get_result()->fetch_assoc();
            if ($cRow) {
                $countAll = (int)$cRow['count_all'];
                $countTersedia = (int)$cRow['count_tersedia'];
                $countSedikit = (int)$cRow['count_sedikit'];
                $countHabis = (int)$cRow['count_habis'];
            }
            $stmtCount->close();
        }

        // 2. Full filtered WHERE (including statusFilter) for summary totals & pagination
        $fullConds = $baseConds;
        if ($statusFilter === 'tersedia') {
            $fullConds[] = 'p.stok > 10';
        } elseif ($statusFilter === 'sedikit') {
            $fullConds[] = 'p.stok > 0 AND p.stok <= 10';
        } elseif ($statusFilter === 'habis') {
            $fullConds[] = 'p.stok <= 0';
        }
        $fullWhere = !empty($fullConds) ? (' WHERE ' . implode(' AND ', $fullConds)) : '';

        $summarySql = "SELECT
                          COUNT(*) AS total_produk,
                          COALESCE(SUM(p.stok), 0) AS total_stok,
                          COALESCE(SUM(p.stok * p.harga_beli), 0) AS total_modal
                       FROM produk p" . $fullWhere;

        $totalProduk = 0;
        $totalStok = 0.0;
        $totalModal = 0.0;

        $stmtSum = $conn->prepare($summarySql);
        if ($stmtSum) {
            if ($baseTypes !== '') {
                $stmtSum->bind_param($baseTypes, ...$baseArgs);
            }
            $stmtSum->execute();
            $sRow = $stmtSum->get_result()->fetch_assoc();
            if ($sRow) {
                $totalProduk = (int)$sRow['total_produk'];
                $totalStok = (float)$sRow['total_stok'];
                $totalModal = (float)$sRow['total_modal'];
            }
            $stmtSum->close();
        }

        $totalPages = $isAllMode ? 1 : max(1, (int)ceil($totalProduk / $perPage));
        if (!$isAllMode && $page > $totalPages) {
            $page = $totalPages;
        }
        $offset = $isAllMode ? 0 : (($page - 1) * $perPage);

        // Order mapping
        $orderMap = [
            'nama_asc' => 'p.nama ASC',
            'nama_desc' => 'p.nama DESC',
            'stok_asc' => 'p.stok ASC, p.nama ASC',
            'stok_desc' => 'p.stok DESC, p.nama ASC',
            'kategori_asc' => $hasKatTable ? 'k.nama ASC, p.nama ASC' : 'p.nama ASC',
            'nilai_desc' => '(p.stok * p.harga_beli) DESC, p.nama ASC'
        ];
        $orderBy = $orderMap[$sort] ?? 'p.nama ASC';

        $selectKat = $hasKatTable ? ', k.nama AS kategori_nama' : ', NULL AS kategori_nama';
        $joinKat = $hasKatTable ? ' LEFT JOIN kategori k ON p.kategori_id = k.id' : '';

        $dataSql = "SELECT p.*{$selectKat} FROM produk p{$joinKat}" . $fullWhere . " ORDER BY {$orderBy}";
        if (!$isAllMode) {
            $dataSql .= " LIMIT ? OFFSET ?";
        }

        $rawRows = [];
        $productIds = [];

        $stmtData = $conn->prepare($dataSql);
        if ($stmtData) {
            $dataTypes = $baseTypes . ($isAllMode ? '' : 'ii');
            $dataArgs = $baseArgs;
            if (!$isAllMode) {
                $dataArgs[] = $perPage;
                $dataArgs[] = $offset;
            }
            if ($dataTypes !== '') {
                $stmtData->bind_param($dataTypes, ...$dataArgs);
            }
            $stmtData->execute();
            $resData = $stmtData->get_result();
            if ($resData) {
                while ($row = $resData->fetch_assoc()) {
                    $rawRows[] = $row;
                    $pid = (int)($row['id'] ?? 0);
                    if ($pid > 0) {
                        $productIds[] = $pid;
                    }
                }
            }
            $stmtData->close();
        }

        // Batch-load produk_satuan only for visible product IDs (eliminates N+1 and full-table scan)
        $produkSatuanMap = [];
        if (!empty($productIds)) {
            $checkPs = $conn->query("SHOW TABLES LIKE 'produk_satuan'");
            $checkSat = $conn->query("SHOW TABLES LIKE 'satuan'");
            if ($checkPs && $checkPs->num_rows > 0 && $checkSat && $checkSat->num_rows > 0) {
                $colOverride = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
                $hasKonvOverride = ($colOverride && $colOverride->num_rows > 0);
                $konvExpr = $hasKonvOverride
                    ? "COALESCE(ps.konversi_override, s.konversi, 1)"
                    : "COALESCE(s.konversi, 1)";

                $productIds = array_values(array_unique($productIds));
                $inList = implode(',', array_map('intval', $productIds));
                $psSql = "SELECT ps.produk_id, s.nama_satuan, {$konvExpr} AS konversi_aktif
                          FROM produk_satuan ps
                          JOIN satuan s ON ps.satuan_id = s.id
                          WHERE ps.produk_id IN ({$inList})
                          ORDER BY konversi_aktif DESC, s.nama_satuan ASC";
                $psRes = $conn->query($psSql);
                if ($psRes) {
                    while ($psRow = $psRes->fetch_assoc()) {
                        $pid = (int)($psRow['produk_id'] ?? 0);
                        if ($pid <= 0) continue;
                        if (!isset($produkSatuanMap[$pid])) {
                            $produkSatuanMap[$pid] = [];
                        }
                        $produkSatuanMap[$pid][] = [
                            'nama_satuan' => trim((string)($psRow['nama_satuan'] ?? '')),
                            'konversi' => (float)($psRow['konversi_aktif'] ?? 1)
                        ];
                    }
                }
            }
        }

        $expiryMap = getBatchExpirySummariesForProducts($conn, $productIds);

        $items = [];
        foreach ($rawRows as $row) {
            $stokVal = (float)($row['stok'] ?? 0);
            $hargaBeli = (float)($row['harga_beli'] ?? 0);
            $hargaJual = (float)($row['harga_jual'] ?? 0);

            $status = $stokVal > 10 ? 'Tersedia' : ($stokVal > 0 ? 'Sedikit' : 'Habis');
            $statusSlug = strtolower($status);
            $pricePerKg = function_exists('format_price_per_kg')
                ? (string)format_price_per_kg($hargaBeli, $row['nama'] ?? '')
                : '';

            $jumlahRupiah = $stokVal * $hargaBeli;
            $potensiOmset = $stokVal * $hargaJual;
            $potensiLaba = $potensiOmset - $jumlahRupiah;
            $marginUnit = $hargaJual - $hargaBeli;
            $marginPct = ($hargaBeli > 0) ? round(($marginUnit / $hargaBeli) * 100, 1) : 0;

            $pid = (int)($row['id'] ?? 0);
            $satInfo = formatMultisatuanStock(
                $stokVal,
                $row['satuan_default'] ?? 'pcs',
                $produkSatuanMap[$pid] ?? []
            );

            $items[] = [
                'id' => $pid,
                'kode' => (string)($row['kode'] ?? ''),
                'kode_bar' => (string)($row['kode_bar'] ?? ''),
                'nama' => (string)($row['nama'] ?? ''),
                'initials' => getProductInitials($row['nama'] ?? ''),
                'kategori_id' => (int)($row['kategori_id'] ?? 0),
                'kategori_nama' => (string)($row['kategori_nama'] ?? '-'),
                'satuan_default' => (string)($row['satuan_default'] ?? 'pcs'),
                'satuan_dasar_efektif' => (string)$satInfo['base_unit'],
                'stok' => $stokVal,
                'stok_multisatuan' => (string)$satInfo['display'],
                'stok_multisatuan_sub' => (string)$satInfo['sub'],
                'harga_beli' => $hargaBeli,
                'harga_jual' => $hargaJual,
                'jumlah_rupiah' => $jumlahRupiah,
                'potensi_omset' => $potensiOmset,
                'potensi_laba' => $potensiLaba,
                'margin_unit' => $marginUnit,
                'margin_pct' => $marginPct,
                'status_stok' => $status,
                'status_slug' => $statusSlug,
                'price_per_kg' => $pricePerKg,
                'expiry_nearest_date' => $expiryMap[$pid]['nearest_expired_date'] ?? '',
                'expiry_status_slug' => $expiryMap[$pid]['status_slug'] ?? 'none',
                'expiry_status_label' => $expiryMap[$pid]['status_label'] ?? '-',
                'expiry_batch_count' => $expiryMap[$pid]['batch_count'] ?? 0,
                'expiry_batches' => $expiryMap[$pid]['batches'] ?? []
            ];
        }

        $elapsedMs = round((microtime(true) - $t0) * 1000, 2);

        return [
            'success' => true,
            'summary' => [
                'total_produk' => $totalProduk,
                'total_stok' => $totalStok,
                'total_modal' => $totalModal,
                'count_all' => $countAll,
                'count_tersedia' => $countTersedia,
                'count_sedikit' => $countSedikit,
                'count_habis' => $countHabis
            ],
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $isAllMode ? count($items) : $perPage,
                'total_items' => $totalProduk,
                'total_pages' => $totalPages,
                'mode' => $isAllMode ? 'all' : 'paged'
            ],
            'query_time_ms' => $elapsedMs
        ];
    }
}

// Direct HTTP JSON endpoint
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
    require_once dirname(__DIR__, 2) . '/helpers/price_calculator.php';
    require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
    enforceMenuAccess($conn, 'stock_report');

    $data = queryStockReportData($conn, $_GET);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
