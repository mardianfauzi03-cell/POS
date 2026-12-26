<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/bundle_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

ensureTaxBundlePrintSchema($conn);
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'bundles', $role) && !canUserAccessMenu($allowedMap, 'products', $role)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
        exit;
    }
}

$action = $_REQUEST['action'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

function syncBundleDefaultSatuan(mysqli $conn, int $bundleId, float $hargaPromo, string $barcode, int $tenantId, int $storeId): void {
    $satName = 'paket';
    $satId = 0;
    $q = $conn->prepare("SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?) LIMIT 1");
    if ($q) {
        $q->bind_param('iis', $tenantId, $storeId, $satName);
        $q->execute();
        $r = $q->get_result()->fetch_assoc();
        $satId = (int)($r['id'] ?? 0);
        $q->close();
    }
    if ($satId <= 0) {
        $ins = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, 1, 1)");
        if ($ins) {
            $ins->bind_param('iis', $tenantId, $storeId, $satName);
            $ins->execute();
            $satId = (int)$conn->insert_id;
            $ins->close();
        }
    }
    if ($satId > 0) {
        $reset = $conn->prepare("UPDATE produk_satuan SET is_default = 0 WHERE produk_id = ? AND tenant_id = ? AND store_id = ?");
        if ($reset) {
            $reset->bind_param('iii', $bundleId, $tenantId, $storeId);
            $reset->execute();
            $reset->close();
        }
        $up = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, barcode, konversi_override, is_default)
                              VALUES (?, ?, ?, ?, ?, ?, 1, 1)
                              ON DUPLICATE KEY UPDATE harga_jual = VALUES(harga_jual), barcode = VALUES(barcode), konversi_override = 1, is_default = 1, updated_at = CURRENT_TIMESTAMP");
        if ($up) {
            $up->bind_param('iiiids', $tenantId, $storeId, $bundleId, $satId, $hargaPromo, $barcode);
            $up->execute();
            $up->close();
        }
    }
}

try {
    if ($action === 'get_detail') {
        $id = (int)($_GET['id'] ?? 0);
        $bundle = getBundleWithComponents($conn, $id);
        if (!$bundle) {
            throw new Exception('Paket bundling tidak ditemukan.');
        }
        echo json_encode(['success' => true, 'bundle' => $bundle]);
        exit;
    }

    if ($action === 'get_history') {
        $id = (int)($_GET['id'] ?? 0);
        $hist = [];
        $stmt = $conn->prepare("
            SELECT td.nomor_struk, td.tanggal_transaksi, td.jumlah, td.subtotal, td.pajak_nominal, td.keuntungan, td.nama_pelanggan, td.nama_kasir
            FROM transaksi_detail td
            WHERE td.produk_id = ? AND td.tenant_id = ? AND td.store_id = ? AND td.is_bundle = 1
            ORDER BY td.tanggal_transaksi DESC
            LIMIT 100
        ");
        $stmt->bind_param('iii', $id, $tenantId, $storeId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $hist[] = $row;
        }
        $stmt->close();
        echo json_encode(['success' => true, 'history' => $hist]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Metode request tidak valid.');
    }

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $kode = trim((string)($_POST['kode'] ?? ''));
        $kodeBar = trim((string)($_POST['kode_bar'] ?? ''));
        $nama = trim((string)($_POST['nama'] ?? ''));
        $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
        $kategoriId = (int)($_POST['kategori_id'] ?? 0);
        $hargaPromo = (float)($_POST['harga_jual'] ?? 0);
        $tglMulai = trim((string)($_POST['bundle_tgl_mulai'] ?? ''));
        $tglBerakhir = trim((string)($_POST['bundle_tgl_berakhir'] ?? ''));
        $isActive = isset($_POST['is_active']) && ((string)$_POST['is_active'] === '0') ? 0 : 1;
        $pajakJualMode = in_array($_POST['pajak_penjualan_mode'] ?? 'inherit', ['inherit', 'custom', 'exempt'], true) ? $_POST['pajak_penjualan_mode'] : 'inherit';
        $pajakJualPersen = ($pajakJualMode === 'custom' && ($_POST['pajak_penjualan_persen'] ?? '') !== '')
            ? max(0, min(100, (float)$_POST['pajak_penjualan_persen']))
            : null;
        $componentsJson = $_POST['components_json'] ?? '[]';
        $rawComponents = json_decode($componentsJson, true);

        if ($kode === '') {
            $kode = 'BND-' . date('ymd') . '-' . substr((string)time(), -4);
        }
        if ($nama === '' || $hargaPromo <= 0) {
            throw new Exception('Nama paket dan harga promo paket wajib diisi (> 0).');
        }
        if ($tglMulai !== '' && $tglBerakhir !== '' && $tglBerakhir < $tglMulai) {
            throw new Exception('Tanggal berakhir promo tidak boleh lebih awal dari tanggal mulai.');
        }

        // Validasi komposisi anti-rekursif, nonaktif, duplikat, harga valid
        $val = validateBundleComponentsInput($conn, $id, $rawComponents);
        if (!$val['valid']) {
            throw new Exception($val['message']);
        }
        $components = $val['components'];
        $hargaNormal = $val['total_normal'];
        $estimasiModal = $val['total_modal'];
        $diskonNominal = max(0.0, round($hargaNormal - $hargaPromo, 2));
        $diskonPersen = $hargaNormal > 0 ? round(($diskonNominal / $hargaNormal) * 100.0, 2) : 0.0;

        // Check duplicate kode / barcode in active store
        $chkKode = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ? AND kode = ? AND id != ? LIMIT 1");
        $chkKode->bind_param('iisi', $tenantId, $storeId, $kode, $id);
        $chkKode->execute();
        if ($chkKode->get_result()->num_rows > 0) {
            $chkKode->close();
            throw new Exception('Kode paket "' . $kode . '" sudah digunakan produk lain.');
        }
        $chkKode->close();

        if ($kodeBar !== '') {
            $chkBar = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ? AND kode_bar = ? AND id != ? LIMIT 1");
            $chkBar->bind_param('iisi', $tenantId, $storeId, $kodeBar, $id);
            $chkBar->execute();
            if ($chkBar->get_result()->num_rows > 0) {
                $chkBar->close();
                throw new Exception('Barcode "' . $kodeBar . '" sudah digunakan produk lain.');
            }
            $chkBar->close();
        } else {
            $kodeBar = $kode;
        }

        // Photo upload handling
        $fotoPath = trim((string)($_POST['existing_foto'] ?? ''));
        if (!empty($_FILES['bundle_foto']['name']) && $_FILES['bundle_foto']['error'] === UPLOAD_ERR_OK) {
            $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($_FILES['bundle_foto']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                throw new Exception('Format foto paket harus JPG, PNG, atau WEBP.');
            }
            if ((int)$_FILES['bundle_foto']['size'] > 2 * 1024 * 1024) {
                throw new Exception('Ukuran foto maksimal 2MB.');
            }
            $uploadDir = dirname(__DIR__, 2) . '/uploads/bundles';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }
            $newFilename = 'bundle_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($_FILES['bundle_foto']['tmp_name'], $uploadDir . '/' . $newFilename)) {
                $fotoPath = 'uploads/bundles/' . $newFilename;
            }
        }

        $tglMulaiDb = $tglMulai !== '' ? $tglMulai : null;
        $tglBerakhirDb = $tglBerakhir !== '' ? $tglBerakhir : null;
        $katDb = $kategoriId > 0 ? $kategoriId : null;
        $fotoDb = $fotoPath !== '' ? $fotoPath : null;

        $conn->begin_transaction();

        if ($id > 0) {
            // Ensure existing product is actually a bundle (never overwrite regular product)
            $chkSelf = $conn->prepare("SELECT is_bundle FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            $chkSelf->bind_param('iii', $id, $tenantId, $storeId);
            $chkSelf->execute();
            $selfRow = $chkSelf->get_result()->fetch_assoc();
            $chkSelf->close();
            if (!$selfRow || (int)$selfRow['is_bundle'] !== 1) {
                throw new Exception('ID target bukan produk bundling.');
            }

            $up = $conn->prepare("UPDATE produk SET
                kode = ?, kode_bar = ?, nama = ?, deskripsi = ?, kategori_id = ?,
                harga_beli = ?, harga_jual = ?, stok = 0, satuan_default = 'paket', is_active = ?,
                is_bundle = 1, bundle_harga_normal = ?, bundle_diskon_nominal = ?, bundle_diskon_persen = ?,
                bundle_tgl_mulai = ?, bundle_tgl_berakhir = ?, bundle_foto = ?,
                pajak_penjualan_mode = ?, pajak_penjualan_persen = ?,
                harga_modal_sebelum_pajak = ?, harga_modal_setelah_pajak = ?
                WHERE id = ? AND tenant_id = ? AND store_id = ? AND is_bundle = 1");
            $up->bind_param(
                'ssssiddidddssssdddiii',
                $kode, $kodeBar, $nama, $deskripsi, $katDb,
                $estimasiModal, $hargaPromo, $isActive,
                $hargaNormal, $diskonNominal, $diskonPersen,
                $tglMulaiDb, $tglBerakhirDb, $fotoDb,
                $pajakJualMode, $pajakJualPersen,
                $estimasiModal, $estimasiModal,
                $id, $tenantId, $storeId
            );
            if (!$up->execute()) {
                throw new Exception('Gagal update paket: ' . $up->error);
            }
            $up->close();

            $delComp = $conn->prepare("DELETE FROM bundle_components WHERE bundle_product_id = ? AND tenant_id = ? AND store_id = ?");
            $delComp->bind_param('iii', $id, $tenantId, $storeId);
            $delComp->execute();
            $delComp->close();
            $bundleId = $id;
        } else {
            $ins = $conn->prepare("INSERT INTO produk
                (tenant_id, store_id, kode, kode_bar, nama, deskripsi, kategori_id, harga_beli, harga_jual, stok, satuan_default, is_active,
                 is_bundle, bundle_harga_normal, bundle_diskon_nominal, bundle_diskon_persen,
                 bundle_tgl_mulai, bundle_tgl_berakhir, bundle_foto,
                 pajak_penjualan_mode, pajak_penjualan_persen,
                 harga_modal_sebelum_pajak, harga_modal_setelah_pajak)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'paket', ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $ins->bind_param(
                'iissssiddidddssssddd',
                $tenantId, $storeId,
                $kode, $kodeBar, $nama, $deskripsi, $katDb,
                $estimasiModal, $hargaPromo, $isActive,
                $hargaNormal, $diskonNominal, $diskonPersen,
                $tglMulaiDb, $tglBerakhirDb, $fotoDb,
                $pajakJualMode, $pajakJualPersen,
                $estimasiModal, $estimasiModal
            );
            if (!$ins->execute()) {
                throw new Exception('Gagal menyimpan paket baru: ' . $ins->error);
            }
            $bundleId = (int)$conn->insert_id;
            $ins->close();
        }

        $insComp = $conn->prepare("INSERT INTO bundle_components (tenant_id, store_id, bundle_product_id, component_product_id, quantity, satuan_id, satuan_nama, konversi) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($components as $comp) {
            $cId = (int)$comp['component_product_id'];
            $cQty = (float)$comp['quantity'];
            $cSatId = $comp['satuan_id'] ? (int)$comp['satuan_id'] : null;
            $cSatNama = (string)$comp['satuan_nama'];
            $cKonv = (float)$comp['konversi'];
            $insComp->bind_param('iiiidisd', $tenantId, $storeId, $bundleId, $cId, $cQty, $cSatId, $cSatNama, $cKonv);
            if (!$insComp->execute()) {
                throw new Exception('Gagal menyimpan komponen paket: ' . $insComp->error);
            }
        }
        $insComp->close();

        syncBundleDefaultSatuan($conn, $bundleId, $hargaPromo, $kodeBar, $tenantId, $storeId);
        $conn->commit();

        if ($userId > 0) {
            logActivity($conn, $userId, ($id > 0 ? 'Edit' : 'Tambah') . " Paket Bundling - {$nama} ({$kode})", 'produk', $bundleId);
        }

        echo json_encode(['success' => true, 'message' => 'Paket bundling berhasil disimpan.', 'id' => $bundleId]);
        exit;
    }

    if ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE produk SET is_active = IF(is_active = 1, 0, 1) WHERE id = ? AND tenant_id = ? AND store_id = ? AND is_bundle = 1");
        $stmt->bind_param('iii', $id, $tenantId, $storeId);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Status paket berhasil diperbarui.']);
        exit;
    }

    if ($action === 'duplicate') {
        $id = (int)($_POST['id'] ?? 0);
        $src = getBundleWithComponents($conn, $id);
        if (!$src) {
            throw new Exception('Paket sumber tidak ditemukan.');
        }

        $conn->begin_transaction();
        $newKode = $src['kode'] . '-COPY-' . substr((string)time(), -3);
        $newBar = $newKode;
        $newNama = $src['nama'] . ' (Copy)';
        $katDb = !empty($src['kategori_id']) ? (int)$src['kategori_id'] : null;

        $ins = $conn->prepare("INSERT INTO produk
            (tenant_id, store_id, kode, kode_bar, nama, deskripsi, kategori_id, harga_beli, harga_jual, stok, satuan_default, is_active,
             is_bundle, bundle_harga_normal, bundle_diskon_nominal, bundle_diskon_persen,
             bundle_tgl_mulai, bundle_tgl_berakhir, bundle_foto,
             pajak_penjualan_mode, pajak_penjualan_persen,
             harga_modal_sebelum_pajak, harga_modal_setelah_pajak)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'paket', 0, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param(
            'iissssiddidddssssddd',
            $tenantId, $storeId,
            $newKode, $newBar, $newNama, $src['deskripsi'], $katDb,
            $src['harga_beli'], $src['harga_jual'],
            $src['bundle_harga_normal'], $src['bundle_diskon_nominal'], $src['bundle_diskon_persen'],
            $src['bundle_tgl_mulai'], $src['bundle_tgl_berakhir'], $src['bundle_foto'],
            $src['pajak_penjualan_mode'], $src['pajak_penjualan_persen'],
            $src['harga_modal_sebelum_pajak'], $src['harga_modal_setelah_pajak']
        );
        if (!$ins->execute()) {
            throw new Exception('Gagal menduplikasi paket: ' . $ins->error);
        }
        $newId = (int)$conn->insert_id;
        $ins->close();

        $insComp = $conn->prepare("INSERT INTO bundle_components (tenant_id, store_id, bundle_product_id, component_product_id, quantity, satuan_id, satuan_nama, konversi) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($src['components'] as $c) {
            $cId = (int)$c['component_product_id'];
            $cQty = (float)$c['quantity'];
            $cSatId = !empty($c['satuan_id']) ? (int)$c['satuan_id'] : null;
            $cSatNama = (string)$c['satuan_nama'];
            $cKonv = (float)$c['konversi'];
            $insComp->bind_param('iiiidisd', $tenantId, $storeId, $newId, $cId, $cQty, $cSatId, $cSatNama, $cKonv);
            $insComp->execute();
        }
        $insComp->close();
        syncBundleDefaultSatuan($conn, $newId, (float)$src['harga_jual'], $newBar, $tenantId, $storeId);
        $conn->commit();

        echo json_encode(['success' => true, 'message' => 'Paket berhasil diduplikasi (status default: Nonaktif).', 'id' => $newId]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        // Check if bundle has sales history
        $chkSales = $conn->prepare("SELECT COUNT(*) AS cnt FROM transaksi_detail WHERE produk_id = ? AND tenant_id = ? AND store_id = ? AND is_bundle = 1");
        $chkSales->bind_param('iii', $id, $tenantId, $storeId);
        $chkSales->execute();
        $cnt = (int)($chkSales->get_result()->fetch_assoc()['cnt'] ?? 0);
        $chkSales->close();

        if ($cnt > 0) {
            // Preserve financial audit history cleanly by deactivating instead of destructive delete
            $up = $conn->prepare("UPDATE produk SET is_active = 0 WHERE id = ? AND tenant_id = ? AND store_id = ? AND is_bundle = 1");
            $up->bind_param('iii', $id, $tenantId, $storeId);
            $up->execute();
            $up->close();
            echo json_encode(['success' => true, 'message' => 'Paket pernah terjual sehingga dinonaktifkan agar riwayat transaksi & laporan tetap aman.']);
            exit;
        }

        $del = $conn->prepare("DELETE FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? AND is_bundle = 1");
        $del->bind_param('iii', $id, $tenantId, $storeId);
        $del->execute();
        $del->close();
        echo json_encode(['success' => true, 'message' => 'Paket bundling berhasil dihapus.']);
        exit;
    }

    throw new Exception('Aksi tidak dikenali.');
} catch (Throwable $e) {
    if ($conn && $conn->errno === 0) {
        @$conn->rollback();
    } else {
        @$conn->rollback();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
