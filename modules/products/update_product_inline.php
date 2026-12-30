<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'products'
enforceMenuAccess($conn, 'products');
require_once __DIR__ . '/../../helpers/log_helper.php';

function syncDefaultSatuanProdukInline(mysqli $conn, int $produkId, string $satuanDefault, float $hargaJual, string $barcode, int $tenantId, int $storeId): bool
{
    $satuanName = trim($satuanDefault) !== '' ? trim($satuanDefault) : 'pcs';

    $satuanId = null;
    $checkSatuan = $conn->prepare("SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?) LIMIT 1");
    if (!$checkSatuan) {
        return false;
    }
    $checkSatuan->bind_param("iis", $tenantId, $storeId, $satuanName);
    $checkSatuan->execute();
    $resultSatuan = $checkSatuan->get_result();
    if ($resultSatuan && $resultSatuan->num_rows > 0) {
        $satuanId = (int)$resultSatuan->fetch_assoc()['id'];
    }
    $checkSatuan->close();

    if (!$satuanId) {
        $hasBeratKg = false;
        $colCheckBerat = $conn->query("SHOW COLUMNS FROM satuan LIKE 'berat_kg'");
        if ($colCheckBerat && $colCheckBerat->num_rows > 0) {
            $hasBeratKg = true;
        }

        if ($hasBeratKg) {
            $stmtNewSatuan = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, konversi, is_active) VALUES (?, ?, ?, 1, 1, 1)");
        } else {
            $stmtNewSatuan = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, 1, 1)");
        }

        if (!$stmtNewSatuan) {
            return false;
        }

        $stmtNewSatuan->bind_param("iis", $tenantId, $storeId, $satuanName);
        if (!$stmtNewSatuan->execute()) {
            $stmtNewSatuan->close();
            return false;
        }
        $satuanId = (int)$conn->insert_id;
        $stmtNewSatuan->close();
    }

    $oldDefaultId = 0;
    $oldDefaultSatuanId = 0;
    $oldDefaultStmt = $conn->prepare("SELECT id, satuan_id FROM produk_satuan WHERE produk_id = ? AND is_default = 1 ORDER BY id ASC LIMIT 1");
    if ($oldDefaultStmt) {
        $oldDefaultStmt->bind_param('i', $produkId);
        $oldDefaultStmt->execute();
        $oldDefaultRes = $oldDefaultStmt->get_result();
        if ($oldDefaultRes && $oldDefaultRes->num_rows > 0) {
            $oldDefault = $oldDefaultRes->fetch_assoc();
            $oldDefaultId = (int)($oldDefault['id'] ?? 0);
            $oldDefaultSatuanId = (int)($oldDefault['satuan_id'] ?? 0);
        }
        $oldDefaultStmt->close();
    }

    $resetDefaultStmt = $conn->prepare("UPDATE produk_satuan SET is_default = 0 WHERE produk_id = ?");
    if (!$resetDefaultStmt) {
        return false;
    }
    $resetDefaultStmt->bind_param('i', $produkId);
    $resetOk = $resetDefaultStmt->execute();
    $resetDefaultStmt->close();
    if (!$resetOk) {
        return false;
    }

    $hasKonversiOverride = false;
    $checkKonversiOverride = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
    if ($checkKonversiOverride && $checkKonversiOverride->num_rows > 0) {
        $hasKonversiOverride = true;
    }

    if ($hasKonversiOverride) {
        $stmtPs = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override) VALUES (?, ?, ?, ?, ?, 1, ?, 1) ON DUPLICATE KEY UPDATE harga_jual = VALUES(harga_jual), is_default = 1, barcode = VALUES(barcode), konversi_override = 1, updated_at = CURRENT_TIMESTAMP");
    } else {
        $stmtPs = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode) VALUES (?, ?, ?, ?, ?, 1, ?) ON DUPLICATE KEY UPDATE harga_jual = VALUES(harga_jual), is_default = 1, barcode = VALUES(barcode), updated_at = CURRENT_TIMESTAMP");
    }

    if (!$stmtPs) {
        return false;
    }
    $stmtPs->bind_param("iiiids", $tenantId, $storeId, $produkId, $satuanId, $hargaJual, $barcode);
    $upsertOk = $stmtPs->execute();
    $stmtPs->close();
    if (!$upsertOk) {
        return false;
    }

    if ($oldDefaultId > 0 && $oldDefaultSatuanId !== $satuanId) {
        $deleteOldStmt = $conn->prepare("DELETE FROM produk_satuan WHERE id = ? AND produk_id = ?");
        if ($deleteOldStmt) {
            $deleteOldStmt->bind_param('ii', $oldDefaultId, $produkId);
            $deleteOldStmt->execute();
            $deleteOldStmt->close();
        }
    }

    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenantId = requireValidTenantContext(false);
    $storeId = getCurrentStoreId();

    // Ensure kode_bar column exists
    $chk = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if (!$chk || $chk->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
    }

    $id = intval($_POST['id'] ?? 0);
    $kode = trim($_POST['kode'] ?? '');
    $kode_bar = trim($_POST['kode_bar'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $harga_beli = floatval($_POST['harga_beli'] ?? 0);
    $harga_jual = floatval($_POST['harga_jual'] ?? 0);
    $stok = intval($_POST['stok'] ?? 0);
    $satuan_default = isset($_POST['satuan_default']) && !empty($_POST['satuan_default']) ? trim($_POST['satuan_default']) : 'pcs';

    if ($id <= 0 || empty($kode) || empty($nama) || $harga_beli <= 0 || $harga_jual <= 0 || $stok < 0) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Data tidak valid. Pastikan semua field diisi dengan benar.'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Guard: jual tidak boleh lebih kecil dari modal
    if ($harga_jual < $harga_beli) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Harga jual tidak boleh lebih kecil dari harga modal. Harga jual (Rp ' . number_format($harga_jual, 0, ',', '.') . ') harus lebih besar atau sama dengan harga modal (Rp ' . number_format($harga_beli, 0, ',', '.') . ')'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Check kode uniqueness (ignore current record)
    $pk = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ? AND kode = ? AND id <> ? LIMIT 1");
    $pk->bind_param("iisi", $tenantId, $storeId, $kode, $id);
    $pk->execute();
    $pk->store_result();
    if ($pk->num_rows > 0) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Kode produk sudah digunakan.'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Check kode_bar uniqueness if provided
    if (!empty($kode_bar)) {
        $pb = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ? AND kode_bar = ? AND id <> ? LIMIT 1");
        $pb->bind_param("iisi", $tenantId, $storeId, $kode_bar, $id);
        $pb->execute();
        $pb->store_result();
        if ($pb->num_rows > 0) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => '❌ Barcode/kode_bar sudah digunakan.'
            ];
            echo "<script>window.location='products.php';</script>";
            exit;
        }
    }

    $stmt = $conn->prepare("UPDATE produk SET kode = ?, kode_bar = ?, nama = ?, harga_beli = ?, harga_jual = ?, stok = ?, satuan_default = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmt->bind_param("sssddisiii", $kode, $kode_bar, $nama, $harga_beli, $harga_jual, $stok, $satuan_default, $id, $tenantId, $storeId);

    if ($stmt->execute()) {
        $syncOk = syncDefaultSatuanProdukInline($conn, $id, $satuan_default, $harga_jual, $kode_bar, $tenantId, $storeId);
        if (!$syncOk) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => '❌ Gagal sinkronisasi satuan default produk.'
            ];
            echo "<script>window.location='products.php';</script>";
            exit;
        }
        // Log aktivitas
        $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        if ($user_id) {
            logProduct($conn, $user_id, 'Edit', $kode, $nama, $id);
        }
        try {
            $psHelper = __DIR__ . '/../../helpers/price_sync_helper.php';
            if (file_exists($psHelper)) {
                require_once $psHelper;
                if (function_exists('price_sync_on_source_price_changed')) {
                    price_sync_on_source_price_changed($conn, $tenantId, $storeId, $id, ['modal', 'jual'], $user_id ? (int)$user_id : null, (string)($_SESSION['username'] ?? ''));
                }
            }
        } catch (Throwable $eSync) {}
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => '✓ Produk berhasil diupdate'
        ];
        echo "<script>window.location='products.php';</script>";
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Gagal update: ' . $stmt->error
        ];
        echo "<script>window.location='products.php';</script>";
    }
    $stmt->close();
    
} else {
    header("Location: products.php");
}
?>
