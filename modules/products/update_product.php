<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/image_upload_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

enforceMenuAccess($conn, 'products');

ensureTaxBundlePrintSchema($conn);
ensureProductPhotoColumn($conn);

function syncDefaultSatuanProduk(mysqli $conn, int $produkId, string $satuanDefault, float $hargaJual, string $barcode, int $tenantId, int $storeId): bool
{
    $satuanName = trim($satuanDefault) !== '' ? trim($satuanDefault) : 'pcs';

    $satuanId = null;
    $findSatuan = $conn->prepare("SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?) LIMIT 1");
    if (!$findSatuan) {
        return false;
    }
    $findSatuan->bind_param('iis', $tenantId, $storeId, $satuanName);
    $findSatuan->execute();
    $findResult = $findSatuan->get_result();
    if ($findResult && $findResult->num_rows > 0) {
        $satuanId = (int)$findResult->fetch_assoc()['id'];
    }
    $findSatuan->close();

    if (!$satuanId) {
        $hasBeratKg = false;
        $colCheckBerat = $conn->query("SHOW COLUMNS FROM satuan LIKE 'berat_kg'");
        if ($colCheckBerat && $colCheckBerat->num_rows > 0) {
            $hasBeratKg = true;
        }

        if ($hasBeratKg) {
            $insertSatuan = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, konversi, is_active) VALUES (?, ?, ?, 1, 1, 1)");
        } else {
            $insertSatuan = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, 1, 1)");
        }

        if (!$insertSatuan) {
            return false;
        }

        $insertSatuan->bind_param('iis', $tenantId, $storeId, $satuanName);
        if (!$insertSatuan->execute()) {
            $insertSatuan->close();
            return false;
        }
        $satuanId = (int)$conn->insert_id;
        $insertSatuan->close();
    }

    $oldDefaultId = 0;
    $oldDefaultSatuanId = 0;
    $oldDefaultStmt = $conn->prepare("SELECT id, satuan_id FROM produk_satuan WHERE produk_id = ? AND tenant_id = ? AND store_id = ? AND is_default = 1 ORDER BY id ASC LIMIT 1");
    if ($oldDefaultStmt) {
        $oldDefaultStmt->bind_param('iii', $produkId, $tenantId, $storeId);
        $oldDefaultStmt->execute();
        $oldDefaultRes = $oldDefaultStmt->get_result();
        if ($oldDefaultRes && $oldDefaultRes->num_rows > 0) {
            $oldDefault = $oldDefaultRes->fetch_assoc();
            $oldDefaultId = (int)($oldDefault['id'] ?? 0);
            $oldDefaultSatuanId = (int)($oldDefault['satuan_id'] ?? 0);
        }
        $oldDefaultStmt->close();
    }

    $resetDefaultStmt = $conn->prepare("UPDATE produk_satuan SET is_default = 0 WHERE produk_id = ? AND tenant_id = ? AND store_id = ?");
    if (!$resetDefaultStmt) {
        return false;
    }
    $resetDefaultStmt->bind_param('iii', $produkId, $tenantId, $storeId);
    $resetOk = $resetDefaultStmt->execute();
    $resetDefaultStmt->close();
    if (!$resetOk) {
        return false;
    }

    $hasKonversiOverride = false;
    $colCheckKonversi = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
    if ($colCheckKonversi && $colCheckKonversi->num_rows > 0) {
        $hasKonversiOverride = true;
    }

    if ($hasKonversiOverride) {
        $upsertDefaultStmt = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override) VALUES (?, ?, ?, ?, ?, 1, ?, 1) ON DUPLICATE KEY UPDATE harga_jual = VALUES(harga_jual), is_default = 1, barcode = VALUES(barcode), konversi_override = 1, updated_at = CURRENT_TIMESTAMP");
    } else {
        $upsertDefaultStmt = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode) VALUES (?, ?, ?, ?, ?, 1, ?) ON DUPLICATE KEY UPDATE harga_jual = VALUES(harga_jual), is_default = 1, barcode = VALUES(barcode), updated_at = CURRENT_TIMESTAMP");
    }

    if (!$upsertDefaultStmt) {
        return false;
    }
    $upsertDefaultStmt->bind_param('iiiids', $tenantId, $storeId, $produkId, $satuanId, $hargaJual, $barcode);
    $upsertOk = $upsertDefaultStmt->execute();
    $upsertDefaultStmt->close();
    if (!$upsertOk) {
        return false;
    }

    if ($oldDefaultId > 0 && $oldDefaultSatuanId !== $satuanId) {
        $deleteOldStmt = $conn->prepare("DELETE FROM produk_satuan WHERE id = ? AND produk_id = ? AND tenant_id = ? AND store_id = ?");
        if ($deleteOldStmt) {
            $deleteOldStmt->bind_param('iiii', $oldDefaultId, $produkId, $tenantId, $storeId);
            $deleteOldStmt->execute();
            $deleteOldStmt->close();
        }
    }

    return true;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $tenantId = requireValidTenantContext(false);
    $storeId = getCurrentStoreId();
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

    // Ambil data lama untuk fallback (misal form lama tidak kirim kode/barcode) & foto lama
    $stmtCurrent = $conn->prepare("SELECT kode, kode_bar, foto, harga_beli, harga_jual FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmtCurrent->bind_param('iii', $id, $tenantId, $storeId);
    $stmtCurrent->execute();
    $current = $stmtCurrent->get_result()->fetch_assoc();
    $stmtCurrent->close();

    if (!$current) {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Produk tidak ditemukan atau bukan milik toko aktif.'];
        header('Location: products.php');
        exit;
    }

    $kode = isset($_POST['kode']) ? trim($_POST['kode']) : ($current['kode'] ?? '');
    $name = isset($_POST['nama']) ? trim($_POST['nama']) : '';
    $barcode = isset($_POST['kode_bar']) ? trim($_POST['kode_bar']) : ($current['kode_bar'] ?? '');
    $kategori_id = isset($_POST['kategori_id']) ? (int) $_POST['kategori_id'] : 0;
    $cost_price_input = isset($_POST['harga_beli']) ? floatval($_POST['harga_beli']) : 0;
    $price = isset($_POST['harga_jual']) ? floatval($_POST['harga_jual']) : 0;
    $stock = isset($_POST['stok']) ? (int) $_POST['stok'] : 0;
    $satuan_default = isset($_POST['satuan_default']) && !empty($_POST['satuan_default']) ? trim($_POST['satuan_default']) : 'pcs';

    $pajak_pembelian_mode = in_array($_POST['pajak_pembelian_mode'] ?? 'inherit', ['inherit', 'custom', 'exempt'], true) ? $_POST['pajak_pembelian_mode'] : 'inherit';
    $pajak_pembelian_persen = ($pajak_pembelian_mode === 'custom' && isset($_POST['pajak_pembelian_persen']) && $_POST['pajak_pembelian_persen'] !== '')
        ? max(0, min(100, floatval($_POST['pajak_pembelian_persen'])))
        : null;
    $harga_beli_inklusif_raw = $_POST['harga_beli_inklusif_pajak'] ?? '';
    $harga_beli_inklusif_pajak = ($harga_beli_inklusif_raw === '0' || $harga_beli_inklusif_raw === '1') ? intval($harga_beli_inklusif_raw) : null;

    $pajak_penjualan_mode = in_array($_POST['pajak_penjualan_mode'] ?? 'inherit', ['inherit', 'custom', 'exempt'], true) ? $_POST['pajak_penjualan_mode'] : 'inherit';
    $pajak_penjualan_persen = ($pajak_penjualan_mode === 'custom' && isset($_POST['pajak_penjualan_persen']) && $_POST['pajak_penjualan_persen'] !== '')
        ? max(0, min(100, floatval($_POST['pajak_penjualan_persen'])))
        : null;

    $globalTax = getGlobalTaxSettings($conn);
    $buyPolicy = resolveProductPurchaseTaxPolicy($conn, [
        'pajak_pembelian_mode' => $pajak_pembelian_mode,
        'pajak_pembelian_persen' => $pajak_pembelian_persen,
        'harga_beli_inklusif_pajak' => $harga_beli_inklusif_pajak,
    ], $globalTax);
    $costTaxCalc = calculatePurchaseCostWithTax($cost_price_input, $buyPolicy['active'] ? $buyPolicy['rate'] : 0.0, $buyPolicy['is_inclusive']);
    $harga_modal_sebelum_pajak = $costTaxCalc['harga_sebelum_pajak'];
    $nominal_pajak_modal = $costTaxCalc['pajak_nominal'];
    $harga_modal_setelah_pajak = $costTaxCalc['harga_setelah_pajak'];
    $cost_price = $harga_modal_setelah_pajak;

    // Validation
    if ($id <= 0 || $kode === '' || $name === '' || $kategori_id <= 0 || $cost_price_input <= 0 || $price <= 0 || $stock < 0) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '⚠️ Data tidak valid. Pastikan semua field diisi dengan benar.'
        ];
        header('Location: products.php');
        exit;
    }

    // Validasi kepemilikan kategori milik toko aktif
    $katChk = $conn->prepare("SELECT id FROM kategori WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    $katChk->bind_param('iii', $kategori_id, $tenantId, $storeId);
    $katChk->execute();
    if (!$katChk->get_result()->fetch_assoc()) {
        $katChk->close();
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '⚠️ Kategori tidak valid atau bukan milik toko aktif.'
        ];
        header('Location: products.php');
        exit;
    }
    $katChk->close();

    // Guard: jual tidak boleh lebih kecil dari modal
    if ($price < $cost_price) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Harga jual tidak boleh lebih kecil dari harga modal setelah pajak. Harga jual (Rp ' . number_format($price, 0, ',', '.') . ') harus lebih besar atau sama dengan modal efektif (Rp ' . number_format($cost_price, 0, ',', '.') . ')'
        ];
        header('Location: products.php');
        exit;
    }

    $oldFoto = trim((string)($current['foto'] ?? ''));
    $newFoto = $oldFoto !== '' ? $oldFoto : null;
    $hapusFoto = (($_POST['hapus_foto'] ?? '') === '1');
    $photoReplacedOrRemoved = false;

    if (isset($_FILES['foto']) && (int)($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadRes = processAndSaveProductPhoto($_FILES['foto']);
        if (!$uploadRes['ok']) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => '❌ ' . ($uploadRes['message'] ?? 'Upload foto gagal')
            ];
            header('Location: edit_product.php?id=' . $id);
            exit;
        }
        $newFoto = $uploadRes['path'];
        $photoReplacedOrRemoved = ($oldFoto !== '' && $oldFoto !== $newFoto);
    } elseif ($hapusFoto && $oldFoto !== '') {
        $newFoto = null;
        $photoReplacedOrRemoved = true;
    }

    // Use prepared statement for security
    $stmt = $conn->prepare("UPDATE produk SET kode = ?, nama = ?, foto = ?, kode_bar = ?, kategori_id = ?, harga_beli = ?, harga_jual = ?, stok = ?, satuan_default = ?, pajak_pembelian_mode = ?, pajak_pembelian_persen = ?, harga_beli_inklusif_pajak = ?, harga_modal_sebelum_pajak = ?, nominal_pajak_modal = ?, harga_modal_setelah_pajak = ?, pajak_penjualan_mode = ?, pajak_penjualan_persen = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmt->bind_param("ssssiddissdidddsdiii", $kode, $name, $newFoto, $barcode, $kategori_id, $cost_price, $price, $stock, $satuan_default, $pajak_pembelian_mode, $pajak_pembelian_persen, $harga_beli_inklusif_pajak, $harga_modal_sebelum_pajak, $nominal_pajak_modal, $harga_modal_setelah_pajak, $pajak_penjualan_mode, $pajak_penjualan_persen, $id, $tenantId, $storeId);
    
    if ($stmt->execute()) {
        if ($photoReplacedOrRemoved && $oldFoto !== '') {
            safeDeleteProductPhotoIfUnused($conn, $oldFoto, $id);
        }
        $syncOk = syncDefaultSatuanProduk($conn, $id, $satuan_default, $price, $barcode, $tenantId, $storeId);
        if (!$syncOk) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Gagal sinkronisasi satuan default produk ke daftar satuan.'
            ];
            header('Location: products.php');
            exit;
        }

        // Hook sinkronisasi harga otomatis antar toko (hanya jika harga benar-benar berubah)
        try {
            $changedTypes = [];
            if (abs((float)($current['harga_beli'] ?? 0) - (float)$cost_price) >= 0.01) $changedTypes[] = 'modal';
            if (abs((float)($current['harga_jual'] ?? 0) - (float)$price) >= 0.01) $changedTypes[] = 'jual';
            if (!empty($changedTypes)) {
                $psHelper = __DIR__ . '/../../helpers/price_sync_helper.php';
                if (file_exists($psHelper)) {
                    require_once $psHelper;
                    if (function_exists('price_sync_on_source_price_changed')) {
                        $uIdSync = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
                        price_sync_on_source_price_changed($conn, $tenantId, $storeId, $id, $changedTypes, $uIdSync, (string)($_SESSION['username'] ?? ''));
                    }
                }
            }
        } catch (Throwable $eSync) {
            error_log('price_sync_on_source_price_changed (update_product): ' . $eSync->getMessage());
        }

        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => '✅ Produk berhasil diupdate'
        ];
        header('Location: products.php');
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Gagal memperbarui produk: ' . $stmt->error
        ];
        header('Location: products.php');
    }
    $stmt->close();
}
?>