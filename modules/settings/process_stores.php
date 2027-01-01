<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';
require_once __DIR__ . '/../../helpers/license_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

enforceMenuAccess($conn, 'settings');
$tenantId = requireValidTenantContext(false);
if (!isAdminPusat($conn)) {
    if (!empty($_SESSION['user_id'])) {
        logActivity($conn, (int)$_SESSION['user_id'], 'Percobaan akses tidak sah ke process_stores.php (' . ($_POST['action'] ?? $_SERVER['REQUEST_METHOD']) . ')', 'stores', getCurrentStoreId());
    }
    http_response_code(403);
    die('Akses ditolak (403): Hanya Admin Pusat yang diizinkan mengelola atau berpindah cabang.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: stores.php');
    exit;
}
verifyCsrfOrDie(false);

$action = trim((string)($_POST['action'] ?? ''));

if ($action === 'switch_store') {
    $targetStoreId = (int)($_POST['store_id'] ?? 0);
    if (switchActiveStore($conn, $targetStoreId)) {
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Cabang aktif berhasil dipindahkan ke toko #' . $targetStoreId . '.'];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Cabang tidak valid atau bukan milik tenant Anda.'];
    }
    header('Location: stores.php');
    exit;
}

if ($action === 'create_store') {
    enforceWritableLicense($conn, false);

    $storeName = trim((string)($_POST['store_name'] ?? ''));
    $storeCode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)($_POST['store_code'] ?? ''))));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));

    if ($storeName === '' || $storeCode === '') {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama toko dan kode cabang wajib diisi.'];
        header('Location: stores.php');
        exit;
    }

    $licInfo = getCurrentLicenseStatus($conn, $tenantId);
    $maxStores = max(1, (int)($licInfo['max_stores'] ?? 1));
    $existingStores = getTenantStores($conn, $tenantId);
    if (count($existingStores) >= $maxStores) {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => "Batas maksimal toko ($maxStores) pada lisensi Anda telah tercapai."];
        header('Location: stores.php');
        exit;
    }

    $conn->begin_transaction();
    try {
        // 1. Buat record toko baru
        $insS = $conn->prepare("INSERT INTO stores (tenant_id, store_code, store_name, address, phone, is_pusat, is_active) VALUES (?, ?, ?, ?, ?, 0, 1)");
        $insS->bind_param("issss", $tenantId, $storeCode, $storeName, $address, $phone);
        if (!$insS->execute()) {
            throw new RuntimeException('Kode cabang sudah digunakan atau gagal menyimpan toko.');
        }
        $newStoreId = (int)$conn->insert_id;
        $insS->close();

        // 2. Buat baris pengaturan default bersih khusus toko baru (TIDAK menyalin data toko lain)
        $insP = $conn->prepare("INSERT INTO pengaturan (tenant_id, store_id, nama_toko, alamat_toko, no_tlp_toko, footer_struk) VALUES (?, ?, ?, ?, ?, 'Terima Kasih Atas Kunjungannya')");
        $insP->bind_param("iisss", $tenantId, $newStoreId, $storeName, $address, $phone);
        $insP->execute();
        $insP->close();

        // 3. Buat level pelanggan default netral (Eceran) khusus untuk toko baru
        if (!function_exists('ensureDefaultCustomerLevelsForStore')) {
            require_once dirname(__DIR__, 2) . '/app/root-php/migrate_smart_pricing.php';
        }
        ensureDefaultCustomerLevelsForStore($conn, $tenantId, $newStoreId);

        $conn->commit();
        if (!empty($_SESSION['user_id'])) {
            logActivity($conn, (int)$_SESSION['user_id'], "Buat toko baru - $storeName ($storeCode)", 'stores', $newStoreId);
        }
        $switchedMsg = '';
        if (!empty($_POST['activate_after_create'])) {
            if (switchActiveStore($conn, $newStoreId)) {
                $switchedMsg = " Toko aktif sesi ini otomatis berpindah ke '$storeName'.";
            }
        } else {
            $curActiveName = trim((string)($_SESSION['active_store_name'] ?? ''));
            if ($curActiveName === '') {
                $curSid = (int)getCurrentStoreId();
                $stCur = $conn->prepare("SELECT store_name FROM stores WHERE id = ? AND tenant_id = ? LIMIT 1");
                if ($stCur) {
                    $stCur->bind_param("ii", $curSid, $tenantId);
                    $stCur->execute();
                    $rCur = $stCur->get_result()->fetch_assoc();
                    $curActiveName = (string)($rCur['store_name'] ?? ('#' . $curSid));
                    $stCur->close();
                }
            }
            $switchedMsg = " Anda saat ini masih mengelola toko '$curActiveName'. Klik 'Aktifkan Toko Ini' pada '$storeName' jika ingin masuk ke toko baru.";
        }
        $_SESSION['alert'] = ['type' => 'success', 'message' => "Toko baru '$storeName' berhasil dibuat dengan data operasional kosong.$switchedMsg"];
    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Gagal membuat toko: ' . $e->getMessage()];
    }
    header('Location: stores.php');
    exit;
}

header('Location: stores.php');
exit;
