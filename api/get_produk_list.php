<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

try {
    $t0 = microtime(true);
    $mode = strtolower(trim((string)($_GET['mode'] ?? '')));
    $isPaged = ($mode === 'search' || isset($_GET['limit']) || isset($_GET['offset']) || isset($_GET['q']) || isset($_GET['barcode']));

    $hasKodeBar = false;
    $colCheck = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if ($colCheck && $colCheck->num_rows > 0) {
        $hasKodeBar = true;
    }

    $hasActiveCol = false;
    $actCheck = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
    if ($actCheck && $actCheck->num_rows > 0) {
        $hasActiveCol = true;
    }

    $hasBundleCol = false;
    $bndCheck = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_bundle'");
    if ($bndCheck && $bndCheck->num_rows > 0) {
        $hasBundleCol = true;
    }

    $hasTaxCols = false;
    $taxCheck = $conn->query("SHOW COLUMNS FROM produk LIKE 'pajak_pembelian_mode'");
    if ($taxCheck && $taxCheck->num_rows > 0) {
        $hasTaxCols = true;
    }

    $hasPsTable = false;
    $psCheck = $conn->query("SHOW TABLES LIKE 'produk_satuan'");
    if ($psCheck && $psCheck->num_rows > 0) {
        $hasPsTable = true;
    }

    $selectParts = [
        'p.id',
        'p.kode',
        $hasKodeBar ? 'p.kode_bar' : "'' AS kode_bar",
        'p.nama',
        'p.harga_jual',
        'p.harga_beli',
        'p.stok',
        "COALESCE(p.satuan_default, 'pcs') AS satuan_default"
    ];
    if ($hasTaxCols) {
        $selectParts[] = "COALESCE(p.pajak_pembelian_mode, 'inherit') AS pajak_pembelian_mode";
        $selectParts[] = 'p.pajak_pembelian_persen';
        $selectParts[] = 'COALESCE(p.harga_beli_inklusif_pajak, 0) AS harga_beli_inklusif_pajak';
        $selectParts[] = 'COALESCE(p.harga_modal_sebelum_pajak, p.harga_beli) AS harga_modal_sebelum_pajak';
        $selectParts[] = 'COALESCE(p.nominal_pajak_modal, 0) AS nominal_pajak_modal';
        $selectParts[] = 'COALESCE(p.harga_modal_setelah_pajak, p.harga_beli) AS harga_modal_setelah_pajak';
    }
    $selectSql = implode(', ', $selectParts);

    $tenantId = (int)requireValidTenantContext(true);
    $storeId = (int)getCurrentStoreId();
    if ($storeId <= 0) {
        http_response_code(403);
        echo json_encode(['success' => false, 'items' => [], 'error' => 'Konteks toko aktif tidak valid.']);
        exit;
    }
    if (!$isPaged) {
        $whereLegacy = 'WHERE p.tenant_id = ' . $tenantId . ' AND p.store_id = ' . $storeId . ($hasActiveCol ? ' AND COALESCE(p.is_active, 1) = 1' : '');
        $query = "SELECT {$selectSql} FROM produk p {$whereLegacy} ORDER BY p.nama ASC, p.id ASC";
        $result = $conn->query($query);
        if (!$result) {
            throw new Exception("Error query produk: " . $conn->error);
        }

        $produk_list = [];
        while ($row = $result->fetch_assoc()) {
            $produk_list[] = [
                'id' => intval($row['id']),
                'nama' => (string)$row['nama'],
                'kode' => (string)$row['kode'],
                'kode_bar' => (string)($row['kode_bar'] ?? ''),
                'stok' => floatval($row['stok']),
                'harga_jual' => floatval($row['harga_jual'] ?? 0),
                'harga_beli' => floatval($row['harga_beli'] ?? 0),
                'harga_modal' => floatval($row['harga_beli'] ?? 0),
                'satuan_default' => (string)($row['satuan_default'] ?? 'pcs')
            ];
        }
        echo json_encode($produk_list, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $q = trim((string)($_GET['q'] ?? ''));
    $barcodeExact = trim((string)($_GET['barcode'] ?? ''));
    $excludeBundle = ((string)($_GET['exclude_bundle'] ?? '') === '1');
    $limit = intval($_GET['limit'] ?? 25);
    if ($limit < 1) $limit = 25;
    if ($limit > 100) $limit = 100;
    $offset = max(0, intval($_GET['offset'] ?? 0));

    $conds = ['p.tenant_id = ?', 'p.store_id = ?'];
    $types = 'ii';
    $args = [$tenantId, $storeId];

    if ($hasActiveCol) {
        $conds[] = 'COALESCE(p.is_active, 1) = 1';
    }
    if ($excludeBundle && $hasBundleCol) {
        $conds[] = '(p.is_bundle = 0 OR p.is_bundle IS NULL)';
    }

    if ($barcodeExact !== '') {
        if ($hasKodeBar && $hasPsTable) {
            $conds[] = '(LOWER(p.kode_bar) = LOWER(?) OR LOWER(p.kode) = LOWER(?) OR EXISTS (SELECT 1 FROM produk_satuan ps_b WHERE ps_b.produk_id = p.id AND ps_b.tenant_id = p.tenant_id AND ps_b.store_id = p.store_id AND LOWER(ps_b.barcode) = LOWER(?)))';
            $types .= 'sss';
            $args[] = $barcodeExact;
            $args[] = $barcodeExact;
            $args[] = $barcodeExact;
        } elseif ($hasKodeBar) {
            $conds[] = '(LOWER(p.kode_bar) = LOWER(?) OR LOWER(p.kode) = LOWER(?))';
            $types .= 'ss';
            $args[] = $barcodeExact;
            $args[] = $barcodeExact;
        } else {
            $conds[] = 'LOWER(p.kode) = LOWER(?)';
            $types .= 's';
            $args[] = $barcodeExact;
        }
    } elseif ($q !== '') {
        $like = '%' . $q . '%';
        if ($hasKodeBar && $hasPsTable) {
            $conds[] = '(p.nama LIKE ? OR p.kode LIKE ? OR p.kode_bar LIKE ? OR EXISTS (SELECT 1 FROM produk_satuan ps_b WHERE ps_b.produk_id = p.id AND ps_b.tenant_id = p.tenant_id AND ps_b.store_id = p.store_id AND ps_b.barcode LIKE ?))';
            $types .= 'ssss';
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        } elseif ($hasKodeBar) {
            $conds[] = '(p.nama LIKE ? OR p.kode LIKE ? OR p.kode_bar LIKE ?)';
            $types .= 'sss';
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        } else {
            $conds[] = '(p.nama LIKE ? OR p.kode LIKE ?)';
            $types .= 'ss';
            $args[] = $like;
            $args[] = $like;
        }
    }

    $whereSql = !empty($conds) ? (' WHERE ' . implode(' AND ', $conds)) : '';

    $total = 0;
    $stmtCount = $conn->prepare("SELECT COUNT(*) AS cnt FROM produk p" . $whereSql);
    if ($stmtCount) {
        if ($types !== '') {
            $stmtCount->bind_param($types, ...$args);
        }
        $stmtCount->execute();
        $total = (int)($stmtCount->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmtCount->close();
    }

    $dataSql = "SELECT {$selectSql} FROM produk p{$whereSql} ORDER BY p.nama ASC, p.id ASC LIMIT ? OFFSET ?";
    $items = [];
    $stmt = $conn->prepare($dataSql);
    if ($stmt) {
        $qTypes = $types . 'ii';
        $qArgs = array_merge($args, [$limit, $offset]);
        $stmt->bind_param($qTypes, ...$qArgs);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $item = [
                    'id' => intval($row['id']),
                    'nama' => (string)$row['nama'],
                    'kode' => (string)$row['kode'],
                    'kode_bar' => (string)($row['kode_bar'] ?? ''),
                    'stok' => floatval($row['stok']),
                    'harga_jual' => floatval($row['harga_jual'] ?? 0),
                    'harga_beli' => floatval($row['harga_beli'] ?? 0),
                    'harga_modal' => floatval($row['harga_beli'] ?? 0),
                    'satuan_default' => (string)($row['satuan_default'] ?? 'pcs')
                ];
                if ($hasTaxCols) {
                    $item['pajak_pembelian_mode'] = (string)$row['pajak_pembelian_mode'];
                    $item['pajak_pembelian_persen'] = $row['pajak_pembelian_persen'] !== null ? floatval($row['pajak_pembelian_persen']) : null;
                    $item['harga_beli_inklusif_pajak'] = intval($row['harga_beli_inklusif_pajak']);
                    $item['harga_modal_sebelum_pajak'] = floatval($row['harga_modal_sebelum_pajak']);
                    $item['nominal_pajak_modal'] = floatval($row['nominal_pajak_modal']);
                    $item['harga_modal_setelah_pajak'] = floatval($row['harga_modal_setelah_pajak']);
                }
                $items[] = $item;
            }
        }
        $stmt->close();
    }

    $nextOffset = $offset + count($items);
    $hasMore = ($nextOffset < $total) && (count($items) >= $limit);

    echo json_encode([
        'success' => true,
        'items' => $items,
        'total' => $total,
        'limit' => $limit,
        'offset' => $offset,
        'next_offset' => $nextOffset,
        'has_more' => $hasMore,
        'query_time_ms' => round((microtime(true) - $t0) * 1000, 2)
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log('api/get_produk_list.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'items' => [], 'error' => 'Gagal memuat daftar produk dari server.']);
}
