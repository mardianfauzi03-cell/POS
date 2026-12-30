<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/store_helper.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

// Pastikan migrasi tabel discounts & logo sudah jalan
if (isset($conn)) {
    runDiscountsAndLogoMigration($conn);
}

header('Content-Type: application/json; charset=utf-8');

// Cek autentikasi
if (!isset($_SESSION['loggedin']) || !$_SESSION['loggedin']) {
    echo json_encode(['status' => 'error', 'message' => 'Sesi login telah berakhir. Silakan login kembali.']);
    exit;
}

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$managementActions = ['get_single', 'create', 'update', 'toggle_status', 'delete'];
if (in_array($action, $managementActions, true)) {
    $role = strtolower((string)($_SESSION['role'] ?? ''));
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = ($role === 'admin') ? [] : getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'discounts', $role)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Akses ditolak untuk pengelolaan diskon.']);
        exit;
    }
}

try {
    switch ($action) {
        case 'get_product_units':
            // Endpoint untuk mengambil daftar multisatuan dari suatu produk
            $product_id = intval($_GET['produk_id'] ?? 0);
            if (!$product_id) {
                echo json_encode(['status' => 'success', 'data' => []]);
                exit;
            }

            $units = [];
            $unit_stmt = $conn->prepare("
                SELECT ps.id as ps_id, s.id as satuan_id, s.nama_satuan, 
                       COALESCE(ps.konversi_override, s.konversi) as konversi, 
                       ps.harga_jual as satuan_harga, ps.is_default
                FROM produk_satuan ps
                JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
                WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
                ORDER BY COALESCE(ps.konversi_override, s.konversi) ASC
            ");
            if ($unit_stmt) {
                $unit_stmt->bind_param("iii", $product_id, $tenantId, $storeId);
                $unit_stmt->execute();
                $unit_res = $unit_stmt->get_result();
                while ($u = $unit_res->fetch_assoc()) {
                    $units[] = $u;
                }
                $unit_stmt->close();
            }

            echo json_encode([
                'status' => 'success',
                'data' => $units
            ]);
            break;

        case 'get_active_discounts':
            // Endpoint untuk halaman Kasir (sales.php) - hanya yang aktif dan hari ini dalam rentang tanggal
            $today = date('Y-m-d');
            $stmt = $conn->prepare("
                SELECT d.*, 
                       k.nama as nama_kategori,
                       p.nama as nama_barang,
                       p.kode as kode_barang,
                       s.nama_satuan
                FROM discounts d
                LEFT JOIN kategori k ON d.kategori_id = k.id
                LEFT JOIN produk p ON d.produk_id = p.id
                LEFT JOIN satuan s ON d.satuan_id = s.id
                WHERE d.tenant_id = ? AND d.store_id = ?
                  AND d.is_active = 1 
                  AND ? BETWEEN d.start_date AND d.end_date
                ORDER BY d.cakupan ASC, d.nama_promo ASC
            ");
            $stmt->bind_param("iis", $tenantId, $storeId, $today);
            $stmt->execute();
            $result = $stmt->get_result();
            $discounts = [];
            while ($row = $result->fetch_assoc()) {
                $discounts[] = $row;
            }
            $stmt->close();

            echo json_encode([
                'status' => 'success',
                'data' => $discounts
            ]);
            break;

        case 'get_single':
            $id = intval($_GET['id'] ?? 0);
            if (!$id) {
                throw new Exception('ID promo tidak valid.');
            }

            $stmt = $conn->prepare("
                SELECT d.*, 
                       k.nama as nama_kategori,
                       p.nama as nama_barang,
                       p.kode as kode_barang,
                       s.nama_satuan
                FROM discounts d
                LEFT JOIN kategori k ON d.kategori_id = k.id
                LEFT JOIN produk p ON d.produk_id = p.id
                LEFT JOIN satuan s ON d.satuan_id = s.id
                WHERE d.id = ? AND d.tenant_id = ? AND d.store_id = ?
            ");
            $stmt->bind_param("iii", $id, $tenantId, $storeId);
            $stmt->execute();
            $result = $stmt->get_result();
            $discount = $result->fetch_assoc();
            $stmt->close();

            if (!$discount) {
                throw new Exception('Data promo diskon tidak ditemukan.');
            }

            echo json_encode([
                'status' => 'success',
                'data' => $discount
            ]);
            break;

        case 'create':
            $nama_promo = trim($_POST['nama_promo'] ?? '');
            $jenis_metode = trim($_POST['jenis_metode'] ?? 'persen');
            $nilai_diskon = ($jenis_metode === 'nominal')
                ? parseRupiahNominal($_POST['nilai_diskon'] ?? 0)
                : floatval($_POST['nilai_diskon'] ?? 0);
            $cakupan = trim($_POST['cakupan'] ?? 'semua');
            $kategori_id = !empty($_POST['kategori_id']) ? intval($_POST['kategori_id']) : null;
            $produk_id = !empty($_POST['produk_id']) ? intval($_POST['produk_id']) : null;
            $satuan_id = !empty($_POST['satuan_id']) ? intval($_POST['satuan_id']) : null;
            $start_date = trim($_POST['start_date'] ?? '');
            $end_date = trim($_POST['end_date'] ?? '');
            $is_active = isset($_POST['is_active']) ? (intval($_POST['is_active']) === 1 ? 1 : 0) : 1;
            $keterangan = trim($_POST['keterangan'] ?? '');

            foreach ([['kategori', $kategori_id, 'Kategori'], ['produk', $produk_id, 'Produk'], ['satuan', $satuan_id, 'Satuan']] as [$tbl, $refId, $lbl]) {
                if ($refId !== null) {
                    $chkRef = $conn->prepare("SELECT id FROM `$tbl` WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
                    $chkRef->bind_param("iii", $refId, $tenantId, $storeId);
                    $chkRef->execute();
                    if (!$chkRef->get_result()->fetch_assoc()) {
                        $chkRef->close();
                        throw new Exception("$lbl tidak valid atau bukan milik toko aktif.");
                    }
                    $chkRef->close();
                }
            }

            // Validasi
            if (empty($nama_promo)) {
                throw new Exception('Nama promo/diskon wajib diisi.');
            }
            if ($nilai_diskon <= 0) {
                throw new Exception('Nilai diskon harus lebih besar dari 0.');
            }
            if ($jenis_metode === 'persen' && $nilai_diskon > 100) {
                throw new Exception('Diskon persentase tidak boleh melebihi 100%.');
            }
            if (empty($start_date) || empty($end_date)) {
                throw new Exception('Tanggal mulai dan tanggal berakhir promo wajib diisi.');
            }
            if (strtotime($end_date) < strtotime($start_date)) {
                throw new Exception('Tanggal berakhir tidak boleh mendahului tanggal mulai promo.');
            }
            if ($cakupan === 'kategori' && empty($kategori_id)) {
                throw new Exception('Silakan pilih kategori produk untuk cakupan promo kategori.');
            }
            if ($cakupan === 'produk' && empty($produk_id)) {
                throw new Exception('Silakan pilih produk spesifik untuk cakupan promo produk.');
            }

            // Normalisasi ID target berdasarkan cakupan
            if ($cakupan === 'semua') {
                $kategori_id = null;
                $produk_id = null;
                $satuan_id = null;
            } elseif ($cakupan === 'kategori') {
                $produk_id = null;
                $satuan_id = null;
            } elseif ($cakupan === 'produk') {
                $kategori_id = null;
            }

            $stmt = $conn->prepare("
                INSERT INTO discounts (
                    tenant_id, store_id,
                    nama_promo, jenis_metode, nilai_diskon, cakupan, 
                    kategori_id, produk_id, satuan_id, start_date, end_date, 
                    is_active, keterangan, created_at, updated_at
                ) VALUES (
                    ?, ?,
                    ?, ?, ?, ?, 
                    ?, ?, ?, ?, ?, 
                    ?, ?, NOW(), NOW()
                )
            ");
            $stmt->bind_param(
                "iisdssiissis",
                $tenantId,
                $storeId,
                $nama_promo,
                $jenis_metode,
                $nilai_diskon,
                $cakupan,
                $kategori_id,
                $produk_id,
                $satuan_id,
                $start_date,
                $end_date,
                $is_active,
                $keterangan
            );
            $stmt->execute();
            $stmt->close();

            echo json_encode([
                'status' => 'success',
                'message' => 'Aturan promo diskon berhasil ditambahkan.'
            ]);
            break;

        case 'update':
            $id = intval($_POST['id'] ?? 0);
            if (!$id) {
                throw new Exception('ID promo tidak valid.');
            }

            $nama_promo = trim($_POST['nama_promo'] ?? '');
            $jenis_metode = trim($_POST['jenis_metode'] ?? 'persen');
            $nilai_diskon = ($jenis_metode === 'nominal')
                ? parseRupiahNominal($_POST['nilai_diskon'] ?? 0)
                : floatval($_POST['nilai_diskon'] ?? 0);
            $cakupan = trim($_POST['cakupan'] ?? 'semua');
            $kategori_id = !empty($_POST['kategori_id']) ? intval($_POST['kategori_id']) : null;
            $produk_id = !empty($_POST['produk_id']) ? intval($_POST['produk_id']) : null;
            $satuan_id = !empty($_POST['satuan_id']) ? intval($_POST['satuan_id']) : null;
            $start_date = trim($_POST['start_date'] ?? '');
            $end_date = trim($_POST['end_date'] ?? '');
            $is_active = isset($_POST['is_active']) ? (intval($_POST['is_active']) === 1 ? 1 : 0) : 1;
            $keterangan = trim($_POST['keterangan'] ?? '');

            foreach ([['kategori', $kategori_id, 'Kategori'], ['produk', $produk_id, 'Produk'], ['satuan', $satuan_id, 'Satuan']] as [$tbl, $refId, $lbl]) {
                if ($refId !== null) {
                    $chkRef = $conn->prepare("SELECT id FROM `$tbl` WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
                    $chkRef->bind_param("iii", $refId, $tenantId, $storeId);
                    $chkRef->execute();
                    if (!$chkRef->get_result()->fetch_assoc()) {
                        $chkRef->close();
                        throw new Exception("$lbl tidak valid atau bukan milik toko aktif.");
                    }
                    $chkRef->close();
                }
            }

            // Validasi
            if (empty($nama_promo)) {
                throw new Exception('Nama promo/diskon wajib diisi.');
            }
            if ($nilai_diskon <= 0) {
                throw new Exception('Nilai diskon harus lebih besar dari 0.');
            }
            if ($jenis_metode === 'persen' && $nilai_diskon > 100) {
                throw new Exception('Diskon persentase tidak boleh melebihi 100%.');
            }
            if (empty($start_date) || empty($end_date)) {
                throw new Exception('Tanggal mulai dan tanggal berakhir promo wajib diisi.');
            }
            if (strtotime($end_date) < strtotime($start_date)) {
                throw new Exception('Tanggal berakhir tidak boleh mendahului tanggal mulai promo.');
            }
            if ($cakupan === 'kategori' && empty($kategori_id)) {
                throw new Exception('Silakan pilih kategori produk untuk cakupan promo kategori.');
            }
            if ($cakupan === 'produk' && empty($produk_id)) {
                throw new Exception('Silakan pilih produk spesifik untuk cakupan promo produk.');
            }

            if ($cakupan === 'semua') {
                $kategori_id = null;
                $produk_id = null;
                $satuan_id = null;
            } elseif ($cakupan === 'kategori') {
                $produk_id = null;
                $satuan_id = null;
            } elseif ($cakupan === 'produk') {
                $kategori_id = null;
            }

            $stmt = $conn->prepare("
                UPDATE discounts SET 
                    nama_promo = ?, 
                    jenis_metode = ?, 
                    nilai_diskon = ?, 
                    cakupan = ?, 
                    kategori_id = ?, 
                    produk_id = ?, 
                    satuan_id = ?, 
                    start_date = ?, 
                    end_date = ?, 
                    is_active = ?, 
                    keterangan = ?, 
                    updated_at = NOW()
                WHERE id = ? AND tenant_id = ? AND store_id = ?
            ");
            $stmt->bind_param(
                "ssdssiissisiii",
                $nama_promo,
                $jenis_metode,
                $nilai_diskon,
                $cakupan,
                $kategori_id,
                $produk_id,
                $satuan_id,
                $start_date,
                $end_date,
                $is_active,
                $keterangan,
                $id,
                $tenantId,
                $storeId
            );
            $stmt->execute();
            $stmt->close();

            if ($cakupan === 'produk' && $produk_id > 0) {
                try {
                    $psHelper = __DIR__ . '/../../helpers/price_sync_helper.php';
                    if (file_exists($psHelper)) {
                        require_once $psHelper;
                        if (function_exists('price_sync_on_source_price_changed')) {
                            $uIdSync = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
                            price_sync_on_source_price_changed($conn, $tenantId, $storeId, (int)$produk_id, ['promo'], $uIdSync, (string)($_SESSION['username'] ?? ''));
                        }
                    }
                } catch (Throwable $eSync) {
                    error_log('price_sync_on_source_price_changed (process_discount): ' . $eSync->getMessage());
                }
            }

            echo json_encode([
                'status' => 'success',
                'message' => 'Aturan promo diskon berhasil diperbarui.'
            ]);
            break;

        case 'toggle_status':
            $id = intval($_POST['id'] ?? 0);
            if (!$id) {
                throw new Exception('ID promo tidak valid.');
            }

            $stmt = $conn->prepare("SELECT is_active FROM discounts WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $stmt->bind_param("iii", $id, $tenantId, $storeId);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stmt->close();

            if (!$row) {
                throw new Exception('Data promo tidak ditemukan.');
            }

            $new_status = ($row['is_active'] == 1) ? 0 : 1;
            $update = $conn->prepare("UPDATE discounts SET is_active = ?, updated_at = NOW() WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $update->bind_param("iiii", $new_status, $id, $tenantId, $storeId);
            $update->execute();
            $update->close();

            echo json_encode([
                'status' => 'success',
                'message' => 'Status promo berhasil diubah menjadi ' . ($new_status ? 'Aktif' : 'Non-aktif') . '.',
                'new_status' => $new_status
            ]);
            break;

        case 'delete':
            $id = intval($_POST['id'] ?? 0);
            if (!$id) {
                throw new Exception('ID promo tidak valid.');
            }

            $stmt = $conn->prepare("DELETE FROM discounts WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $stmt->bind_param("iii", $id, $tenantId, $storeId);
            $stmt->execute();
            $stmt->close();

            echo json_encode([
                'status' => 'success',
                'message' => 'Aturan promo diskon berhasil dihapus.'
            ]);
            break;

        default:
            throw new Exception('Aksi tidak valid atau tidak didukung.');
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ]);
}
