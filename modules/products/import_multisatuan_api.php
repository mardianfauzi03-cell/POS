<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';
enforceMenuAccess($conn, 'products');
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$rawInput = json_decode(file_get_contents('php://input'), true);
if (!is_array($rawInput)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Payload JSON tidak valid']);
    exit;
}

$mode = ($rawInput['mode'] ?? 'preview') === 'commit' ? 'commit' : 'preview';
$masterRows = is_array($rawInput['master_rows'] ?? null) ? $rawInput['master_rows'] : [];
$productUnitRows = is_array($rawInput['product_unit_rows'] ?? null) ? $rawInput['product_unit_rows'] : [];
$multisatuanRows = is_array($rawInput['multisatuan_rows'] ?? null) ? $rawInput['multisatuan_rows'] : [];
$approvedConflictsRaw = is_array($rawInput['approved_conflict_keys'] ?? null) ? $rawInput['approved_conflict_keys'] : [];
$approvedConflictSet = array_flip(array_map('strval', $approvedConflictsRaw));

if (empty($masterRows) && empty($productUnitRows) && empty($multisatuanRows)) {
    echo json_encode(['success' => false, 'message' => 'Tidak ada baris data yang ditemukan pada file Excel.']);
    exit;
}

function ms_column_exists($conn, $tableName, $colName) {
    $stmt = $conn->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param('ss', $tableName, $colName);
    $stmt->execute();
    $res = $stmt->get_result();
    $ok = $res && $res->num_rows > 0;
    $stmt->close();
    return $ok;
}

function ms_count_unit_usage($conn, $unitName, $produkId = null) {
    $total = 0;
    $unitName = trim((string)$unitName);
    if ($unitName === '') return 0;
    $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
    $sid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0;
    if ($tid <= 0 || $sid <= 0) return 0;

    if ($produkId !== null && $produkId > 0) {
        $queries = [
            "SELECT COUNT(*) AS c FROM transaksi_detail WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND LOWER(satuan_digunakan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM pembelian WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND LOWER(satuan_digunakan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM po_barang_detail WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND LOWER(satuan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM pengiriman_antar_toko_detail WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND LOWER(satuan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM retur_penjualan WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND LOWER(satuan_digunakan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM retur_pembelian WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND LOWER(satuan_digunakan) = LOWER(?)"
        ];
        foreach ($queries as $sql) {
            $st = @$conn->prepare($sql);
            if ($st) {
                $st->bind_param('iiis', $tid, $sid, $produkId, $unitName);
                $st->execute();
                $r = $st->get_result()->fetch_assoc();
                $total += (int)($r['c'] ?? 0);
                $st->close();
            }
        }
    } else {
        $queries = [
            "SELECT COUNT(*) AS c FROM transaksi_detail WHERE tenant_id = ? AND store_id = ? AND LOWER(satuan_digunakan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM pembelian WHERE tenant_id = ? AND store_id = ? AND LOWER(satuan_digunakan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM po_barang_detail WHERE tenant_id = ? AND store_id = ? AND LOWER(satuan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM pengiriman_antar_toko_detail WHERE tenant_id = ? AND store_id = ? AND LOWER(satuan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM retur_penjualan WHERE tenant_id = ? AND store_id = ? AND LOWER(satuan_digunakan) = LOWER(?)",
            "SELECT COUNT(*) AS c FROM retur_pembelian WHERE tenant_id = ? AND store_id = ? AND LOWER(satuan_digunakan) = LOWER(?)"
        ];
        foreach ($queries as $sql) {
            $st = @$conn->prepare($sql);
            if ($st) {
                $st->bind_param('iis', $tid, $sid, $unitName);
                $st->execute();
                $r = $st->get_result()->fetch_assoc();
                $total += (int)($r['c'] ?? 0);
                $st->close();
            }
        }
    }
    return $total;
}

function ms_parse_num($val) {
    if ($val === null || $val === '') return null;
    if (is_numeric($val)) return (float)$val;
    $str = trim((string)$val);
    // Support ID comma decimal if single comma without dots, or clean thousands separators
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $str)) {
        $str = str_replace('.', '', $str);
        $str = str_replace(',', '.', $str);
    } elseif (substr_count($str, ',') === 1 && substr_count($str, '.') === 0) {
        $str = str_replace(',', '.', $str);
    } else {
        $str = str_replace([',', 'Rp', 'rp', ' '], '', $str);
    }
    return is_numeric($str) ? (float)$str : null;
}

function ms_parse_bool_active($val, $default = 1) {
    $s = strtolower(trim((string)$val));
    if ($s === '') return $default;
    if (in_array($s, ['1', 'aktif', 'active', 'ya', 'yes', 'true'], true)) return 1;
    if (in_array($s, ['0', 'nonaktif', 'tidak aktif', 'inactive', 'tidak', 'no', 'false'], true)) return 0;
    return null;
}

// Load current DB maps (scoped ke toko aktif)
$existingUnits = [];
$resU = $conn->query("SELECT * FROM satuan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY id ASC");
if ($resU) {
    while ($u = $resU->fetch_assoc()) {
        $key = strtolower(trim((string)$u['nama_satuan']));
        $existingUnits[$key] = [
            'id' => (int)$u['id'],
            'nama_satuan' => trim((string)$u['nama_satuan']),
            'konversi' => (float)($u['konversi'] ?? ($u['berat_kg'] ?? 1)),
            'deskripsi' => (string)($u['deskripsi'] ?? ''),
            'is_active' => isset($u['is_active']) ? (int)$u['is_active'] : 1
        ];
    }
}

$existingProductsByCode = [];
$existingProductsByBarcode = [];
$existingProductsByBarcodeNoZero = [];
$existingProductsByName = [];
$resP = $conn->query("SELECT id, kode, kode_bar, nama, harga_jual FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId}");
if ($resP) {
    while ($p = $resP->fetch_assoc()) {
        $k = strtolower(trim((string)$p['kode']));
        $kb = strtolower(trim((string)($p['kode_bar'] ?? '')));
        $n = strtolower(trim((string)$p['nama']));
        if ($k !== '') $existingProductsByCode[$k] = $p;
        if ($kb !== '') {
            $existingProductsByBarcode[$kb] = $p;
            $kbNoZero = ltrim($kb, '0');
            if ($kbNoZero !== '' && !isset($existingProductsByBarcodeNoZero[$kbNoZero])) {
                $existingProductsByBarcodeNoZero[$kbNoZero] = $p;
            }
        }
        if ($n !== '') $existingProductsByName[$n] = $p;
    }
}

$existingProductUnits = [];
$productsWithDefault = [];
$resPu = $conn->query("SELECT * FROM produk_satuan WHERE tenant_id = {$tenantId} AND store_id = {$storeId}");
if ($resPu) {
    while ($pu = $resPu->fetch_assoc()) {
        $key = ((int)$pu['produk_id']) . ':' . ((int)$pu['satuan_id']);
        $existingProductUnits[$key] = $pu;
        if ((int)($pu['is_default'] ?? 0) === 1) {
            $productsWithDefault[(int)$pu['produk_id']] = true;
        }
    }
}

$seenMasterKeys = [];
$validMasterAfterFile = $existingUnits;
$evaluatedMaster = [];

foreach ($masterRows as $idx => $row) {
    $rowNum = (int)($row['_row'] ?? ($idx + 2));
    $nama = trim((string)($row['nama_satuan'] ?? ''));
    $konvRaw = $row['konversi'] ?? '';
    $deskripsi = trim((string)($row['deskripsi'] ?? ''));
    $statusRaw = $row['status'] ?? 'Aktif';

    $errors = [];
    $warnings = [];
    $key = strtolower($nama);

    if ($nama === '') {
        $errors[] = 'Nama satuan wajib diisi.';
    } elseif (mb_strlen($nama, 'UTF-8') > 50) {
        $errors[] = 'Nama satuan maksimal 50 karakter.';
    } elseif (isset($seenMasterKeys[$key])) {
        $errors[] = 'Nama satuan duplikat di dalam file pada baris ' . $seenMasterKeys[$key] . '.';
    }
    if ($key !== '') {
        $seenMasterKeys[$key] = $rowNum;
    }

    $konv = ms_parse_num($konvRaw);
    if ($konv === null || $konv <= 0 || $konv > 1000000) {
        $errors[] = 'Nilai konversi harus berupa angka lebih besar dari 0 (maks. 1.000.000).';
    }

    $isActive = ms_parse_bool_active($statusRaw, 1);
    if ($isActive === null) {
        $errors[] = 'Status tidak valid (gunakan Aktif / Nonaktif).';
    }

    $action = 'create';
    $requiresApproval = false;
    $usedTxCount = 0;
    $conflictKey = '';

    if (empty($errors) && isset($existingUnits[$key])) {
        $old = $existingUnits[$key];
        $konvChanged = abs($konv - $old['konversi']) > 0.0001;
        $metaChanged = ($deskripsi !== '' && $deskripsi !== $old['deskripsi']) || ($isActive !== $old['is_active']);

        if ($konvChanged) {
            $usedTxCount = ms_count_unit_usage($conn, $old['nama_satuan'], null);
            if ($usedTxCount > 0) {
                $requiresApproval = true;
                $conflictKey = 'satuan:' . $key;
                $warnings[] = 'Satuan sudah dipakai di ' . $usedTxCount . ' baris transaksi/dokumen. Perubahan konversi (' . $old['konversi'] . ' -> ' . $konv . ') memerlukan persetujuan.';
            } else {
                $warnings[] = 'Satuan sudah ada: konversi diperbarui (' . $old['konversi'] . ' -> ' . $konv . ').';
            }
            $action = 'update_conversion';
        } elseif ($metaChanged) {
            $action = 'update_meta';
            $warnings[] = 'Satuan sudah ada: metadata/status akan diperbarui.';
        } else {
            $action = 'unchanged';
        }
    }

    $rowStatus = !empty($errors) ? 'invalid' : ($requiresApproval ? 'needs_approval' : ($action === 'unchanged' ? 'unchanged' : 'valid'));

    if (empty($errors) && !isset($validMasterAfterFile[$key])) {
        $validMasterAfterFile[$key] = [
            'id' => 0,
            'nama_satuan' => $nama,
            'konversi' => $konv,
            'deskripsi' => $deskripsi,
            'is_active' => $isActive
        ];
    }

    $evaluatedMaster[] = [
        'sheet' => 'Master Satuan',
        'row_num' => $rowNum,
        'nama_satuan' => $nama,
        'konversi' => $konv,
        'deskripsi' => $deskripsi,
        'is_active' => $isActive ?? 1,
        'status' => $rowStatus,
        'action' => $action,
        'requires_approval' => $requiresApproval,
        'conflict_key' => $conflictKey,
        'used_in_transactions' => $usedTxCount,
        'errors' => $errors,
        'warnings' => $warnings
    ];
}

// Evaluate Product Unit rows
$seenPuKeys = [];
$evaluatedPu = [];
foreach ($productUnitRows as $idx => $row) {
    $rowNum = (int)($row['_row'] ?? ($idx + 2));
    $kodeProduk = trim((string)($row['kode_produk'] ?? ''));
    $namaProduk = trim((string)($row['nama_produk'] ?? ''));
    $namaSatuan = trim((string)($row['nama_satuan'] ?? ''));
    $konvOverrideRaw = $row['konversi_override'] ?? '';
    $hargaJualRaw = $row['harga_jual'] ?? '';
    $isDefaultRaw = $row['is_default'] ?? 'Tidak';

    $errors = [];
    $warnings = [];

    $prod = null;
    if ($kodeProduk !== '' && isset($existingProductsByCode[strtolower($kodeProduk)])) {
        $prod = $existingProductsByCode[strtolower($kodeProduk)];
    } elseif ($namaProduk !== '' && isset($existingProductsByName[strtolower($namaProduk)])) {
        $prod = $existingProductsByName[strtolower($namaProduk)];
    } else {
        $errors[] = 'Produk dengan kode "' . ($kodeProduk ?: '-') . '" / nama "' . ($namaProduk ?: '-') . '" tidak ditemukan.';
    }

    $unitKey = strtolower($namaSatuan);
    $unitInfo = $unitKey !== '' ? ($validMasterAfterFile[$unitKey] ?? null) : null;
    if ($namaSatuan === '' || !$unitInfo) {
        $errors[] = 'Satuan "' . ($namaSatuan ?: '-') . '" tidak ditemukan di Master Satuan maupun di file import.';
    }

    $konvOverride = null;
    if ($konvOverrideRaw !== '' && $konvOverrideRaw !== null) {
        $konvOverride = ms_parse_num($konvOverrideRaw);
        if ($konvOverride === null || $konvOverride <= 0) {
            $errors[] = 'Konversi override harus lebih besar dari 0 atau dikosongkan.';
        }
    }

    $hargaJual = ms_parse_num($hargaJualRaw);
    if ($hargaJual === null || $hargaJual < 0) {
        $errors[] = 'Harga jual harus berupa angka >= 0.';
    }

    $isDef = ms_parse_bool_active($isDefaultRaw, 0);
    if ($isDef === null) {
        $isDef = 0;
    }

    $puDedupKey = ($prod ? $prod['id'] : $kodeProduk) . ':' . $unitKey;
    if ($prod && $unitKey !== '') {
        if (isset($seenPuKeys[$puDedupKey])) {
            $errors[] = 'Duplikat kombinasi produk & satuan di dalam file pada baris ' . $seenPuKeys[$puDedupKey] . '.';
        }
        $seenPuKeys[$puDedupKey] = $rowNum;
    }

    $action = 'create';
    $requiresApproval = false;
    $usedTxCount = 0;
    $conflictKey = '';

    if (empty($errors) && $prod && $unitInfo && $unitInfo['id'] > 0) {
        $puKey = ((int)$prod['id']) . ':' . ((int)$unitInfo['id']);
        if (isset($existingProductUnits[$puKey])) {
            $oldPu = $existingProductUnits[$puKey];
            $oldKonvOv = $oldPu['konversi_override'] !== null ? (float)$oldPu['konversi_override'] : null;
            $konvOvChanged = ($konvOverride === null && $oldKonvOv !== null) ||
                             ($konvOverride !== null && ($oldKonvOv === null || abs($konvOverride - $oldKonvOv) > 0.0001));
            if ($konvOvChanged) {
                $usedTxCount = ms_count_unit_usage($conn, $unitInfo['nama_satuan'], (int)$prod['id']);
                if ($usedTxCount > 0) {
                    $requiresApproval = true;
                    $conflictKey = 'ps:' . (int)$prod['id'] . ':' . $unitKey;
                    $warnings[] = 'Konversi produk-satuan sudah digunakan pada ' . $usedTxCount . ' transaksi. Perubahan memerlukan persetujuan.';
                }
            }
            $action = 'update';
        }
    }

    $rowStatus = !empty($errors) ? 'invalid' : ($requiresApproval ? 'needs_approval' : 'valid');

    $evaluatedPu[] = [
        'sheet' => 'Harga Multisatuan Produk',
        'row_num' => $rowNum,
        'produk_id' => $prod ? (int)$prod['id'] : 0,
        'kode_produk' => $prod ? $prod['kode'] : $kodeProduk,
        'nama_produk' => $prod ? $prod['nama'] : $namaProduk,
        'nama_satuan' => $namaSatuan,
        'konversi_override' => $konvOverride,
        'harga_jual' => $hargaJual ?? 0,
        'is_default' => $isDef,
        'status' => $rowStatus,
        'action' => $action,
        'requires_approval' => $requiresApproval,
        'conflict_key' => $conflictKey,
        'used_in_transactions' => $usedTxCount,
        'errors' => $errors,
        'warnings' => $warnings
    ];
}

// Evaluate unified `multisatuan` sheet rows:
// kode_barang, nama_barang, tipe_satuan, harga, jumlah_per_satuan, satuan_terkecil
$seenMsKeys = [];
$autoCreateUnits = [];
$evaluatedMs = [];
foreach ($multisatuanRows as $idx => $row) {
    $rowNum = (int)($row['_row'] ?? ($idx + 2));
    $kodeBarang = trim((string)($row['kode_barang'] ?? ''));
    $namaBarang = trim((string)($row['nama_barang'] ?? ''));
    $tipeSatuan = trim((string)($row['tipe_satuan'] ?? ''));
    $hargaRaw = $row['harga'] ?? '';
    $jumlahPerSatuanRaw = $row['jumlah_per_satuan'] ?? '';
    $satuanTerkecil = trim((string)($row['satuan_terkecil'] ?? ''));

    $errors = [];
    $warnings = [];

    $prod = null;
    $kodeLower = strtolower($kodeBarang);
    $kodeNoZero = ltrim($kodeLower, '0');
    if ($kodeLower !== '' && isset($existingProductsByCode[$kodeLower])) {
        $prod = $existingProductsByCode[$kodeLower];
    } elseif ($kodeLower !== '' && isset($existingProductsByBarcode[$kodeLower])) {
        $prod = $existingProductsByBarcode[$kodeLower];
    } elseif ($kodeNoZero !== '' && isset($existingProductsByBarcodeNoZero[$kodeNoZero])) {
        $prod = $existingProductsByBarcodeNoZero[$kodeNoZero];
    } elseif ($namaBarang !== '' && isset($existingProductsByName[strtolower($namaBarang)])) {
        $prod = $existingProductsByName[strtolower($namaBarang)];
        if ($kodeBarang !== '') {
            $warnings[] = 'Produk dicocokkan berdasarkan nama_barang.';
        }
    } else {
        $errors[] = 'Produk dengan kode "' . ($kodeBarang ?: '-') . '" / nama "' . ($namaBarang ?: '-') . '" tidak ditemukan.';
    }

    if ($tipeSatuan === '') {
        $errors[] = 'tipe_satuan wajib diisi.';
    } elseif (mb_strlen($tipeSatuan, 'UTF-8') > 50) {
        $errors[] = 'tipe_satuan maksimal 50 karakter.';
    }

    if ($satuanTerkecil !== '' && mb_strlen($satuanTerkecil, 'UTF-8') > 50) {
        $errors[] = 'satuan_terkecil maksimal 50 karakter.';
    }

    $harga = ms_parse_num($hargaRaw);
    if ($harga === null || $harga < 0) {
        $errors[] = 'harga harus berupa angka >= 0.';
    }

    $jumlahPerSatuan = ms_parse_num($jumlahPerSatuanRaw);
    if ($jumlahPerSatuan === null || $jumlahPerSatuan <= 0 || $jumlahPerSatuan > 1000000) {
        $errors[] = 'jumlah_per_satuan harus > 0 (maks. 1.000.000).';
    }

    $unitKey = strtolower($tipeSatuan);
    $msDedupKey = ($prod ? $prod['id'] : ($kodeLower ?: strtolower($namaBarang))) . ':' . $unitKey;
    if ($unitKey !== '') {
        if (isset($seenMsKeys[$msDedupKey])) {
            $errors[] = 'Duplikat produk & tipe_satuan di dalam file pada baris ' . $seenMsKeys[$msDedupKey] . '.';
        }
        $seenMsKeys[$msDedupKey] = $rowNum;
    }

    $unitInfo = $unitKey !== '' ? ($validMasterAfterFile[$unitKey] ?? null) : null;
    if (empty($errors) && !$unitInfo && $unitKey !== '') {
        $unitInfo = [
            'id' => 0,
            'nama_satuan' => $tipeSatuan,
            'konversi' => $jumlahPerSatuan,
            'deskripsi' => $satuanTerkecil !== '' ? ('1 ' . $tipeSatuan . ' = ' . $jumlahPerSatuan . ' ' . $satuanTerkecil) : '',
            'is_active' => 1
        ];
        $validMasterAfterFile[$unitKey] = $unitInfo;
        $autoCreateUnits[$unitKey] = $unitInfo;
        $warnings[] = 'Satuan "' . $tipeSatuan . '" akan dibuat otomatis.';
    }

    $action = 'create';
    $requiresApproval = false;
    $usedTxCount = 0;
    $conflictKey = '';
    $konvOverride = null;

    if (empty($errors) && $prod && $unitInfo) {
        $masterKonv = (float)($unitInfo['konversi'] ?? 1);
        if (abs($jumlahPerSatuan - $masterKonv) > 0.0001) {
            $konvOverride = $jumlahPerSatuan;
        }
        if ($unitInfo['id'] > 0) {
            $puKey = ((int)$prod['id']) . ':' . ((int)$unitInfo['id']);
            if (isset($existingProductUnits[$puKey])) {
                $oldPu = $existingProductUnits[$puKey];
                $oldEffKonv = $oldPu['konversi_override'] !== null ? (float)$oldPu['konversi_override'] : $masterKonv;
                $konvChanged = abs($jumlahPerSatuan - $oldEffKonv) > 0.0001;
                if ($konvChanged) {
                    $usedTxCount = ms_count_unit_usage($conn, $unitInfo['nama_satuan'], (int)$prod['id']);
                    if ($usedTxCount > 0) {
                        $requiresApproval = true;
                        $conflictKey = 'ps:' . (int)$prod['id'] . ':' . $unitKey;
                        $warnings[] = 'Satuan produk sudah dipakai pada ' . $usedTxCount . ' transaksi. Perubahan isi (' . $oldEffKonv . ' -> ' . $jumlahPerSatuan . ') memerlukan persetujuan.';
                    }
                }
                $action = 'update';
            }
        }
    }

    $rowStatus = !empty($errors) ? 'invalid' : ($requiresApproval ? 'needs_approval' : 'valid');

    $evaluatedMs[] = [
        'sheet' => 'multisatuan',
        'row_num' => $rowNum,
        'produk_id' => $prod ? (int)$prod['id'] : 0,
        'kode_barang' => $kodeBarang ?: ($prod ? ($prod['kode_bar'] ?: $prod['kode']) : ''),
        'kode_produk' => $prod ? $prod['kode'] : $kodeBarang,
        'nama_produk' => $prod ? $prod['nama'] : $namaBarang,
        'nama_satuan' => $tipeSatuan,
        'tipe_satuan' => $tipeSatuan,
        'konversi_override' => $konvOverride,
        'jumlah_per_satuan' => $jumlahPerSatuan ?? 1,
        'satuan_terkecil' => $satuanTerkecil,
        'harga_jual' => $harga ?? 0,
        'status' => $rowStatus,
        'action' => $action,
        'requires_approval' => $requiresApproval,
        'conflict_key' => $conflictKey,
        'used_in_transactions' => $usedTxCount,
        'errors' => $errors,
        'warnings' => $warnings
    ];
}

$allEvaluated = array_merge($evaluatedMaster, $evaluatedPu, $evaluatedMs);
$summary = [
    'total' => count($allEvaluated),
    'valid' => 0,
    'needs_approval' => 0,
    'unchanged' => 0,
    'invalid' => 0
];
foreach ($allEvaluated as $item) {
    $summary[$item['status']] = ($summary[$item['status']] ?? 0) + 1;
}

if ($mode === 'preview') {
    echo json_encode([
        'success' => true,
        'mode' => 'preview',
        'summary' => $summary,
        'rows' => $allEvaluated
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// COMMIT mode with DB transaction
$hasBerat = ms_column_exists($conn, 'satuan', 'berat_kg');
$hasKonv = ms_column_exists($conn, 'satuan', 'konversi');
$hasActive = ms_column_exists($conn, 'satuan', 'is_active');
$hasDesc = ms_column_exists($conn, 'satuan', 'deskripsi');

$results = [
    'success_count' => 0,
    'skipped_count' => 0,
    'failed_count' => 0,
    'success_rows' => [],
    'failed_rows' => []
];

$unitIdByKey = [];
foreach ($existingUnits as $k => $u) {
    $unitIdByKey[$k] = (int)$u['id'];
}

$conn->begin_transaction();
try {
    // 1. Process Master Satuan rows
    foreach ($evaluatedMaster as $r) {
        if ($r['status'] === 'invalid') {
            $results['failed_count']++;
            $results['failed_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => $r['nama_satuan'] ?: '(Kosong)',
                'reason' => implode(' ', $r['errors'])
            ];
            continue;
        }
        if ($r['status'] === 'unchanged') {
            $results['skipped_count']++;
            continue;
        }
        if ($r['requires_approval'] && !isset($approvedConflictSet[$r['conflict_key']])) {
            $results['failed_count']++;
            $results['failed_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => $r['nama_satuan'],
                'reason' => 'Perubahan konversi ditolak/belum disetujui karena satuan sudah digunakan pada ' . $r['used_in_transactions'] . ' transaksi.'
            ];
            continue;
        }

        $key = strtolower($r['nama_satuan']);
        if ($r['action'] === 'create') {
            $cols = ['tenant_id', 'store_id', 'nama_satuan'];
            $placeholders = ['?', '?', '?'];
            $types = 'iis';
            $vals = [$tenantId, $storeId, $r['nama_satuan']];
            if ($hasKonv) { $cols[] = 'konversi'; $placeholders[] = '?'; $types .= 'd'; $vals[] = $r['konversi']; }
            if ($hasBerat) { $cols[] = 'berat_kg'; $placeholders[] = '?'; $types .= 'd'; $vals[] = $r['konversi']; }
            if ($hasDesc) { $cols[] = 'deskripsi'; $placeholders[] = '?'; $types .= 's'; $vals[] = $r['deskripsi']; }
            if ($hasActive) { $cols[] = 'is_active'; $placeholders[] = '?'; $types .= 'i'; $vals[] = $r['is_active']; }

            $sql = "INSERT INTO satuan (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ")";
            $st = $conn->prepare($sql);
            if (!$st) throw new Exception($conn->error);
            $st->bind_param($types, ...$vals);
            if (!$st->execute()) throw new Exception($st->error);
            $newId = (int)$conn->insert_id;
            $st->close();
            $unitIdByKey[$key] = $newId;

            $results['success_count']++;
            $results['success_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => $r['nama_satuan'] . ' (×' . $r['konversi'] . ')',
                'detail' => 'Satuan baru ditambahkan'
            ];
        } else {
            $uid = $unitIdByKey[$key] ?? 0;
            $sets = [];
            $types = '';
            $vals = [];
            if ($r['action'] === 'update_conversion') {
                if ($hasKonv) { $sets[] = 'konversi = ?'; $types .= 'd'; $vals[] = $r['konversi']; }
                if ($hasBerat) { $sets[] = 'berat_kg = ?'; $types .= 'd'; $vals[] = $r['konversi']; }
            }
            if ($hasDesc && $r['deskripsi'] !== '') {
                $sets[] = 'deskripsi = ?';
                $types .= 's';
                $vals[] = $r['deskripsi'];
            }
            if ($hasActive) {
                $sets[] = 'is_active = ?';
                $types .= 'i';
                $vals[] = $r['is_active'];
            }
            if (!empty($sets) && $uid > 0) {
                $types .= 'iii';
                $vals[] = $uid;
                $vals[] = $tenantId;
                $vals[] = $storeId;
                $sql = "UPDATE satuan SET " . implode(', ', $sets) . " WHERE id = ? AND tenant_id = ? AND store_id = ?";
                $st = $conn->prepare($sql);
                if (!$st) throw new Exception($conn->error);
                $st->bind_param($types, ...$vals);
                if (!$st->execute()) throw new Exception($st->error);
                $st->close();
            }
            $results['success_count']++;
            $results['success_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => $r['nama_satuan'] . ' (×' . $r['konversi'] . ')',
                'detail' => $r['action'] === 'update_conversion' ? 'Konversi diperbarui' : 'Status/deskripsi diperbarui'
            ];
        }
    }

    // 2. Process Product Unit rows
    foreach ($evaluatedPu as $r) {
        if ($r['status'] === 'invalid') {
            $results['failed_count']++;
            $results['failed_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => ($r['kode_produk'] ?: $r['nama_produk']) . ' - ' . $r['nama_satuan'],
                'reason' => implode(' ', $r['errors'])
            ];
            continue;
        }
        if ($r['requires_approval'] && !isset($approvedConflictSet[$r['conflict_key']])) {
            $results['failed_count']++;
            $results['failed_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => $r['nama_produk'] . ' - ' . $r['nama_satuan'],
                'reason' => 'Perubahan konversi belum disetujui (sudah digunakan pada transaksi).'
            ];
            continue;
        }

        $unitKey = strtolower($r['nama_satuan']);
        $satuanId = $unitIdByKey[$unitKey] ?? 0;
        if ($satuanId <= 0 || $r['produk_id'] <= 0) {
            $results['failed_count']++;
            $results['failed_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => $r['nama_produk'] . ' - ' . $r['nama_satuan'],
                'reason' => 'Satuan target tidak tersedia (Master Satuan gagal diimpor).'
            ];
            continue;
        }

        if ($r['is_default'] === 1) {
            $rst = $conn->prepare("UPDATE produk_satuan SET is_default = 0 WHERE produk_id = ? AND tenant_id = ? AND store_id = ?");
            if ($rst) {
                $rst->bind_param('iii', $r['produk_id'], $tenantId, $storeId);
                $rst->execute();
                $rst->close();
            }
        }

        $puKey = $r['produk_id'] . ':' . $satuanId;
        if (isset($existingProductUnits[$puKey])) {
            if ($r['konversi_override'] !== null) {
                $up = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, konversi_override = ?, is_default = ? WHERE produk_id = ? AND satuan_id = ? AND tenant_id = ? AND store_id = ?");
                $up->bind_param('ddiiiii', $r['harga_jual'], $r['konversi_override'], $r['is_default'], $r['produk_id'], $satuanId, $tenantId, $storeId);
            } else {
                $up = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, is_default = ? WHERE produk_id = ? AND satuan_id = ? AND tenant_id = ? AND store_id = ?");
                $up->bind_param('diiiii', $r['harga_jual'], $r['is_default'], $r['produk_id'], $satuanId, $tenantId, $storeId);
            }
            if (!$up->execute()) throw new Exception($up->error);
            $up->close();
        } else {
            $ins = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, konversi_override, is_default) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $ins->bind_param('iiiiddi', $tenantId, $storeId, $r['produk_id'], $satuanId, $r['harga_jual'], $r['konversi_override'], $r['is_default']);
            if (!$ins->execute()) throw new Exception($ins->error);
            $ins->close();
        }

        $results['success_count']++;
        $results['success_rows'][] = [
            'sheet' => $r['sheet'],
            'row_num' => $r['row_num'],
            'label' => $r['nama_produk'] . ' / ' . $r['nama_satuan'],
            'detail' => 'Harga Rp ' . number_format($r['harga_jual'], 0, ',', '.')
        ];
    }

    // 3. Process unified `multisatuan` rows
    foreach ($evaluatedMs as $r) {
        if ($r['status'] === 'invalid') {
            $results['failed_count']++;
            $results['failed_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => ($r['kode_barang'] ?: $r['nama_produk']) . ' - ' . $r['tipe_satuan'],
                'reason' => implode(' ', $r['errors'])
            ];
            continue;
        }
        if ($r['requires_approval'] && !isset($approvedConflictSet[$r['conflict_key']])) {
            $results['failed_count']++;
            $results['failed_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => $r['nama_produk'] . ' - ' . $r['tipe_satuan'],
                'reason' => 'Perubahan isi per satuan belum disetujui (sudah digunakan pada transaksi).'
            ];
            continue;
        }

        $unitKey = strtolower($r['tipe_satuan']);
        $satuanId = $unitIdByKey[$unitKey] ?? 0;
        if ($satuanId <= 0 && isset($autoCreateUnits[$unitKey])) {
            $au = $autoCreateUnits[$unitKey];
            $cols = ['tenant_id', 'store_id', 'nama_satuan'];
            $placeholders = ['?', '?', '?'];
            $types = 'iis';
            $vals = [$tenantId, $storeId, $au['nama_satuan']];
            if ($hasKonv) { $cols[] = 'konversi'; $placeholders[] = '?'; $types .= 'd'; $vals[] = $au['konversi']; }
            if ($hasBerat) { $cols[] = 'berat_kg'; $placeholders[] = '?'; $types .= 'd'; $vals[] = $au['konversi']; }
            if ($hasDesc) { $cols[] = 'deskripsi'; $placeholders[] = '?'; $types .= 's'; $vals[] = $au['deskripsi']; }
            if ($hasActive) { $cols[] = 'is_active'; $placeholders[] = '?'; $types .= 'i'; $vals[] = 1; }

            $sql = "INSERT INTO satuan (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ")";
            $st = $conn->prepare($sql);
            if (!$st) throw new Exception($conn->error);
            $st->bind_param($types, ...$vals);
            if (!$st->execute()) throw new Exception($st->error);
            $satuanId = (int)$conn->insert_id;
            $st->close();
            $unitIdByKey[$unitKey] = $satuanId;
        }

        if ($satuanId <= 0 || $r['produk_id'] <= 0) {
            $results['failed_count']++;
            $results['failed_rows'][] = [
                'sheet' => $r['sheet'],
                'row_num' => $r['row_num'],
                'label' => $r['nama_produk'] . ' - ' . $r['tipe_satuan'],
                'reason' => 'Produk atau satuan tidak valid.'
            ];
            continue;
        }

        $puKey = $r['produk_id'] . ':' . $satuanId;
        if (isset($existingProductUnits[$puKey])) {
            $oldPu = $existingProductUnits[$puKey];
            $keepDefault = (int)($oldPu['is_default'] ?? 0);
            if ($r['konversi_override'] !== null) {
                $up = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, konversi_override = ?, is_default = ? WHERE produk_id = ? AND satuan_id = ? AND tenant_id = ? AND store_id = ?");
                $up->bind_param('ddiiiii', $r['harga_jual'], $r['konversi_override'], $keepDefault, $r['produk_id'], $satuanId, $tenantId, $storeId);
            } else {
                $up = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, konversi_override = NULL, is_default = ? WHERE produk_id = ? AND satuan_id = ? AND tenant_id = ? AND store_id = ?");
                $up->bind_param('diiiii', $r['harga_jual'], $keepDefault, $r['produk_id'], $satuanId, $tenantId, $storeId);
            }
            if (!$up->execute()) throw new Exception($up->error);
            $up->close();
        } else {
            $isDef = (abs((float)$r['jumlah_per_satuan'] - 1.0) < 0.0001 && empty($productsWithDefault[$r['produk_id']])) ? 1 : 0;
            if ($isDef === 1) {
                $productsWithDefault[$r['produk_id']] = true;
            }
            $ins = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, konversi_override, is_default) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $ins->bind_param('iiiiddi', $tenantId, $storeId, $r['produk_id'], $satuanId, $r['harga_jual'], $r['konversi_override'], $isDef);
            if (!$ins->execute()) throw new Exception($ins->error);
            $ins->close();
            $existingProductUnits[$puKey] = [
                'produk_id' => $r['produk_id'],
                'satuan_id' => $satuanId,
                'harga_jual' => $r['harga_jual'],
                'konversi_override' => $r['konversi_override'],
                'is_default' => $isDef
            ];
        }

        $results['success_count']++;
        $results['success_rows'][] = [
            'sheet' => $r['sheet'],
            'row_num' => $r['row_num'],
            'label' => $r['nama_produk'] . ' • ' . $r['tipe_satuan'] . ' (×' . $r['jumlah_per_satuan'] . ')',
            'detail' => 'Rp ' . number_format($r['harga_jual'], 0, ',', '.')
        ];
    }

    $userId = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
    if ($userId && function_exists('logActivity')) {
        logActivity(
            $conn,
            $userId,
            'Import Excel Multisatuan - Berhasil: ' . $results['success_count'] . ', Gagal/Dilewati: ' . ($results['failed_count'] + $results['skipped_count']),
            'satuan',
            null
        );
    }

    $conn->commit();
    echo json_encode([
        'success' => true,
        'mode' => 'commit',
        'results' => $results
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Transaksi import dibatalkan: ' . $e->getMessage()
    ]);
}
