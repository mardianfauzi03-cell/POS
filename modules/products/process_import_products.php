<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Sesi login tidak valid. Silakan login kembali.'
    ]);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

// Enforce menu access
enforceMenuAccess($conn, 'products');
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Metode request tidak diizinkan.'
    ]);
    exit;
}

// Ambil input JSON
$inputRaw = file_get_contents('php://input');
$data = json_decode($inputRaw, true);

if (!is_array($data) || empty($data['items']) || !is_array($data['items'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Data import kosong atau format tidak valid.'
    ]);
    exit;
}

$items = $data['items'];
$duplicateAction = isset($data['duplicate_action']) && $data['duplicate_action'] === 'skip' ? 'skip' : 'update';
$stockMode = isset($data['stock_mode']) && $data['stock_mode'] === 'add' ? 'add' : 'replace';

$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;

// Pastikan kolom dan tabel yang dibutuhkan ada
try {
    $conn->set_charset("utf8mb4");

    // Pastikan kolom kode_bar ada
    $colKb = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if (!$colKb || $colKb->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
    }

    // Pastikan kolom kategori_id ada
    $colKat = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
    if (!$colKat || $colKat->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kategori_id INT NULL AFTER stok");
    }

    // Pastikan kolom satuan_default ada
    $colSat = $conn->query("SHOW COLUMNS FROM produk LIKE 'satuan_default'");
    if (!$colSat || $colSat->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN satuan_default VARCHAR(50) DEFAULT 'pcs' AFTER kategori_id");
    }

    // Pastikan kolom is_active ada
    $colAct = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
    if (!$colAct || $colAct->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER stok");
    }

    // Cek kolom berat_kg pada tabel satuan
    $hasBeratKg = false;
    $colCheckBerat = $conn->query("SHOW COLUMNS FROM satuan LIKE 'berat_kg'");
    if ($colCheckBerat && $colCheckBerat->num_rows > 0) {
        $hasBeratKg = true;
    }

    // Cek kolom konversi_override pada tabel produk_satuan
    $hasKonversiOverride = false;
    $colCheckKonversi = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
    if ($colCheckKonversi && $colCheckKonversi->num_rows > 0) {
        $hasKonversiOverride = true;
    }

    // Cache kategori & satuan untuk efisiensi batch (scoped ke toko aktif)
    $categoryCache = [];
    $resKat = $conn->query("SELECT id, LOWER(nama) AS nama_lower, nama FROM kategori WHERE tenant_id = {$tenantId} AND store_id = {$storeId}");
    if ($resKat) {
        while ($rowK = $resKat->fetch_assoc()) {
            $categoryCache[$rowK['nama_lower']] = (int)$rowK['id'];
        }
    }

    $unitCache = [];
    $resSat = $conn->query("SELECT id, LOWER(nama_satuan) AS nama_lower, nama_satuan FROM satuan WHERE tenant_id = {$tenantId} AND store_id = {$storeId}");
    if ($resSat) {
        while ($rowS = $resSat->fetch_assoc()) {
            $unitCache[$rowS['nama_lower']] = (int)$rowS['id'];
        }
    }

    // Helper untuk alokasi nomor kode produk otomatis
    $lastNumber = 0;
    $stmtLastCode = $conn->query("SELECT kode FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND kode REGEXP '^BR[0-9]+$' ORDER BY CAST(SUBSTRING(kode, 3) AS UNSIGNED) DESC LIMIT 1");
    if ($stmtLastCode && $stmtLastCode->num_rows > 0) {
        $rowLast = $stmtLastCode->fetch_assoc();
        if (preg_match('/^BR(\d+)$/', $rowLast['kode'] ?? '', $m)) {
            $lastNumber = (int)$m[1];
        }
    }

    $allocatedCodes = [];
    $getNextAutoCode = function() use (&$lastNumber, &$allocatedCodes, $conn, $tenantId, $storeId) {
        $maxLoop = 50000;
        while ($maxLoop-- > 0) {
            $lastNumber++;
            $candidate = 'BR' . str_pad((string)$lastNumber, 3, '0', STR_PAD_LEFT);
            if (isset($allocatedCodes[$candidate])) {
                continue;
            }
            $check = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ? AND kode = ? LIMIT 1");
            $check->bind_param('iis', $tenantId, $storeId, $candidate);
            $check->execute();
            $res = $check->get_result();
            $exists = ($res && $res->num_rows > 0);
            $check->close();

            if (!$exists) {
                $allocatedCodes[$candidate] = true;
                return $candidate;
            }
        }
        return 'BR' . uniqid();
    };

    // Helper sinkronisasi satuan default produk
    $syncDefaultSatuan = function($produkId, $satuanId, $hargaJual, $barcode) use ($conn, $hasKonversiOverride, $tenantId, $storeId) {
        // Reset default lama
        $stmtReset = $conn->prepare("UPDATE produk_satuan SET is_default = 0 WHERE produk_id = ? AND tenant_id = ? AND store_id = ?");
        if ($stmtReset) {
            $stmtReset->bind_param('iii', $produkId, $tenantId, $storeId);
            $stmtReset->execute();
            $stmtReset->close();
        }

        // Upsert produk_satuan
        if ($hasKonversiOverride) {
            $stmtUpsert = $conn->prepare("
                INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override)
                VALUES (?, ?, ?, ?, ?, 1, ?, 1)
                ON DUPLICATE KEY UPDATE 
                    harga_jual = VALUES(harga_jual), 
                    is_default = 1, 
                    barcode = VALUES(barcode), 
                    konversi_override = 1, 
                    updated_at = CURRENT_TIMESTAMP
            ");
        } else {
            $stmtUpsert = $conn->prepare("
                INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode)
                VALUES (?, ?, ?, ?, ?, 1, ?)
                ON DUPLICATE KEY UPDATE 
                    harga_jual = VALUES(harga_jual), 
                    is_default = 1, 
                    barcode = VALUES(barcode), 
                    updated_at = CURRENT_TIMESTAMP
            ");
        }

        if ($stmtUpsert) {
            $stmtUpsert->bind_param('iiiids', $tenantId, $storeId, $produkId, $satuanId, $hargaJual, $barcode);
            $stmtUpsert->execute();
            $stmtUpsert->close();
        }
    };

    $insertedCount = 0;
    $updatedCount = 0;
    $skippedCount = 0;
    $errors = [];

    foreach ($items as $idx => $item) {
        $rowNumber = $idx + 1;
        $nama = trim($item['nama'] ?? '');
        $kode = trim($item['kode'] ?? '');
        $kode_bar = trim($item['barcode'] ?? ($item['kode_bar'] ?? ''));
        $kategoriNama = trim($item['kategori'] ?? '');
        $satuanNama = trim($item['satuan'] ?? '');
        if ($satuanNama === '') {
            $satuanNama = 'pcs';
        }

        $harga_beli = isset($item['harga_beli']) ? (float)$item['harga_beli'] : 0;
        $harga_jual = isset($item['harga_jual']) ? (float)$item['harga_jual'] : 0;
        $stok = isset($item['stok']) ? (float)$item['stok'] : 0;

        // Validasi dasar
        if ($nama === '') {
            $errors[] = "Baris $rowNumber: Nama barang tidak boleh kosong.";
            continue;
        }

        if ($harga_beli <= 0) {
            $errors[] = "Baris $rowNumber ('$nama'): Harga modal/beli harus lebih dari 0.";
            continue;
        }

        if ($harga_jual < $harga_beli) {
            $errors[] = "Baris $rowNumber ('$nama'): Harga jual (Rp " . number_format($harga_jual, 0, ',', '.') . ") tidak boleh lebih kecil dari harga modal (Rp " . number_format($harga_beli, 0, ',', '.') . ").";
            continue;
        }

        if ($stok < 0) {
            $errors[] = "Baris $rowNumber ('$nama'): Stok tidak boleh bernilai negatif.";
            continue;
        }

        // Resolusi Kategori
        $kategori_id = null;
        if ($kategoriNama !== '') {
            $katLower = strtolower($kategoriNama);
            if (isset($categoryCache[$katLower])) {
                $kategori_id = $categoryCache[$katLower];
            } else {
                $stmtKat = $conn->prepare("INSERT INTO kategori (tenant_id, store_id, nama, deskripsi, is_active) VALUES (?, ?, ?, 'Dibuat dari import Excel', 1)");
                if ($stmtKat) {
                    $stmtKat->bind_param('iis', $tenantId, $storeId, $kategoriNama);
                    if ($stmtKat->execute()) {
                        $kategori_id = (int)$conn->insert_id;
                        $categoryCache[$katLower] = $kategori_id;
                    }
                    $stmtKat->close();
                }
            }
        }

        // Resolusi Satuan
        $satuan_id = null;
        $satLower = strtolower($satuanNama);
        if (isset($unitCache[$satLower])) {
            $satuan_id = $unitCache[$satLower];
        } else {
            if ($hasBeratKg) {
                $stmtSat = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, konversi, is_active) VALUES (?, ?, ?, 1, 1, 1)");
            } else {
                $stmtSat = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, 1, 1)");
            }
            if ($stmtSat) {
                $stmtSat->bind_param('iis', $tenantId, $storeId, $satuanNama);
                if ($stmtSat->execute()) {
                    $satuan_id = (int)$conn->insert_id;
                    $unitCache[$satLower] = $satuan_id;
                }
                $stmtSat->close();
            }
        }

        // Cek apakah produk sudah ada di toko aktif (berdasarkan kode atau barcode)
        $existingProduct = null;
        if ($kode !== '') {
            $checkStmt = $conn->prepare("SELECT id, kode, kode_bar, nama, stok FROM produk WHERE tenant_id = ? AND store_id = ? AND kode = ? LIMIT 1");
            $checkStmt->bind_param('iis', $tenantId, $storeId, $kode);
            $checkStmt->execute();
            $res = $checkStmt->get_result();
            if ($res && $res->num_rows > 0) {
                $existingProduct = $res->fetch_assoc();
            }
            $checkStmt->close();
        }

        if (!$existingProduct && $kode_bar !== '') {
            $checkStmt2 = $conn->prepare("SELECT id, kode, kode_bar, nama, stok FROM produk WHERE tenant_id = ? AND store_id = ? AND kode_bar = ? LIMIT 1");
            $checkStmt2->bind_param('iis', $tenantId, $storeId, $kode_bar);
            $checkStmt2->execute();
            $res2 = $checkStmt2->get_result();
            if ($res2 && $res2->num_rows > 0) {
                $existingProduct = $res2->fetch_assoc();
            }
            $checkStmt2->close();
        }

        // Penanganan duplikasi
        if ($existingProduct) {
            if ($duplicateAction === 'skip') {
                $skippedCount++;
                continue;
            }

            // Mode UPDATE
            $prodId = (int)$existingProduct['id'];
            $targetKode = ($kode !== '') ? $kode : $existingProduct['kode'];
            $targetBarcode = ($kode_bar !== '') ? $kode_bar : ($existingProduct['kode_bar'] ?? null);
            if ($targetBarcode === '') {
                $targetBarcode = null;
            }
            
            $finalStok = ($stockMode === 'add') ? ((float)$existingProduct['stok'] + $stok) : $stok;

            if ($kategori_id !== null) {
                $stmtUpd = $conn->prepare("
                    UPDATE produk 
                    SET kode = ?, kode_bar = ?, nama = ?, harga_beli = ?, harga_jual = ?, stok = ?, kategori_id = ?, satuan_default = ? 
                    WHERE id = ? AND tenant_id = ? AND store_id = ?
                ");
                $stmtUpd->bind_param('sssddiisiii', $targetKode, $targetBarcode, $nama, $harga_beli, $harga_jual, $finalStok, $kategori_id, $satuanNama, $prodId, $tenantId, $storeId);
            } else {
                $stmtUpd = $conn->prepare("
                    UPDATE produk 
                    SET kode = ?, kode_bar = ?, nama = ?, harga_beli = ?, harga_jual = ?, stok = ?, satuan_default = ? 
                    WHERE id = ? AND tenant_id = ? AND store_id = ?
                ");
                $stmtUpd->bind_param('sssddisiii', $targetKode, $targetBarcode, $nama, $harga_beli, $harga_jual, $finalStok, $satuanNama, $prodId, $tenantId, $storeId);
            }

            if ($stmtUpd && $stmtUpd->execute()) {
                $stmtUpd->close();
                if ($satuan_id) {
                    $syncDefaultSatuan($prodId, $satuan_id, $harga_jual, $targetBarcode ?? '');
                }
                if ($user_id) {
                    logProduct($conn, $user_id, 'Import Excel (Update)', $targetKode, $nama, $prodId);
                }
                $updatedCount++;
            } else {
                $err = $stmtUpd ? $stmtUpd->error : $conn->error;
                if ($stmtUpd) $stmtUpd->close();
                $errors[] = "Baris $rowNumber ('$nama'): Gagal update: $err";
            }

        } else {
            // Mode INSERT (Barang Baru)
            if ($kode === '') {
                $kode = $getNextAutoCode();
            } else {
                $allocatedCodes[$kode] = true;
            }

            $insertBarcode = ($kode_bar !== '') ? $kode_bar : null;

            if ($kategori_id !== null) {
                $stmtIns = $conn->prepare("
                    INSERT INTO produk (tenant_id, store_id, kode, kode_bar, nama, harga_beli, harga_jual, stok, kategori_id, satuan_default, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stmtIns->bind_param('iisssddiis', $tenantId, $storeId, $kode, $insertBarcode, $nama, $harga_beli, $harga_jual, $stok, $kategori_id, $satuanNama);
            } else {
                $stmtIns = $conn->prepare("
                    INSERT INTO produk (tenant_id, store_id, kode, kode_bar, nama, harga_beli, harga_jual, stok, satuan_default, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stmtIns->bind_param('iisssddis', $tenantId, $storeId, $kode, $insertBarcode, $nama, $harga_beli, $harga_jual, $stok, $satuanNama);
            }

            if ($stmtIns && $stmtIns->execute()) {
                $newId = (int)$conn->insert_id;
                $stmtIns->close();

                if ($satuan_id) {
                    $syncDefaultSatuan($newId, $satuan_id, $harga_jual, $insertBarcode ?? '');
                }
                if ($user_id) {
                    logProduct($conn, $user_id, 'Import Excel (Tambah)', $kode, $nama, $newId);
                }
                $insertedCount++;
            } else {
                $err = $stmtIns ? $stmtIns->error : $conn->error;
                if ($stmtIns) $stmtIns->close();
                $errors[] = "Baris $rowNumber ('$nama'): Gagal menambahkan produk: $err";
            }
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Proses import data selesai.',
        'total' => count($items),
        'inserted' => $insertedCount,
        'updated' => $updatedCount,
        'skipped' => $skippedCount,
        'errors' => $errors
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi kesalahan sistem saat memproses import: ' . $e->getMessage()
    ]);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
