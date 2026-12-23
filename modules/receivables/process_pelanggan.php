<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'customers'
enforceMenuAccess($conn, 'customers');

$action = $_POST['action'] ?? '';
$tenantId = (int)requireValidTenantContext($action === 'sync_contacts_ajax');
$storeId = (int)getCurrentStoreId();

$resolveValidLevelId = function($requestedLevelId) use ($conn, $tenantId, $storeId) {
    $lvl = (int)$requestedLevelId;
    if ($lvl > 0) {
        $chk = $conn->prepare("SELECT id FROM level_pelanggan WHERE id = ? AND tenant_id = ? AND store_id = ? AND is_active = 1 LIMIT 1");
        if ($chk) {
            $chk->bind_param("iii", $lvl, $tenantId, $storeId);
            $chk->execute();
            $r = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($r) return (int)$r['id'];
        }
    }
    $def = $conn->prepare("SELECT id FROM level_pelanggan WHERE tenant_id = ? AND store_id = ? AND is_default_baru = 1 AND is_active = 1 LIMIT 1");
    if ($def) {
        $def->bind_param("ii", $tenantId, $storeId);
        $def->execute();
        $r = $def->get_result()->fetch_assoc();
        $def->close();
        if ($r) return (int)$r['id'];
    }
    return null;
};

if ($action === 'add') {
    $nama = trim($_POST['nama'] ?? '');
    $telepon = trim($_POST['telepon'] ?? '');
    $surel = trim($_POST['surel'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $kota = trim($_POST['kota'] ?? '');
    
    // Generate kode pelanggan: PLG + 4 digit
    // Get last kode safely
    $last_row = $conn->query("SELECT kode FROM pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY id DESC LIMIT 1");
    $last_pelanggan = $last_row ? $last_row->fetch_assoc() : null;
    $last_code = $last_pelanggan['kode'] ?? '';

    if (preg_match('/PLG(\d{4})/', $last_code, $matches)) {
        $last_number = intval($matches[1]);
        $new_number = $last_number + 1;
    } else {
        $new_number = 1;
    }

    // Ensure kode is unique within tenant+store
    do {
        $candidate = 'PLG' . str_pad($new_number, 4, '0', STR_PAD_LEFT);
        $chk = $conn->prepare('SELECT COUNT(*) as cnt FROM pelanggan WHERE tenant_id = ? AND store_id = ? AND kode = ?');
        $chk->bind_param('iis', $tenantId, $storeId, $candidate);
        $chk->execute();
        $res = $chk->get_result();
        $exists = ($res && ($r = $res->fetch_assoc()) && $r['cnt'] > 0);
        $chk->close();
        if ($exists) $new_number++;
    } while ($exists);

    $kode = $candidate;
    
    $poin = max(0, intval($_POST['poin'] ?? 0));
    $level_id = $resolveValidLevelId($_POST['level_id'] ?? 0);
    
    $stmt = $conn->prepare("INSERT INTO pelanggan (tenant_id, store_id, kode, nama, level_id, telepon, surel, alamat, kota, poin) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iississssi", $tenantId, $storeId, $kode, $nama, $level_id, $telepon, $surel, $alamat, $kota, $poin);
    
    if ($stmt->execute()) {
        // Log aktivitas
        $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        if ($user_id) {
            $pelanggan_id = $conn->insert_id;
            logActivity($conn, $user_id, "Tambah pelanggan - [$kode] $nama", "pelanggan", $pelanggan_id);
        }
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Pelanggan berhasil ditambahkan dengan kode ' . $kode];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Gagal menambahkan pelanggan: ' . $conn->error];
    }
    
    $stmt->close();

    $redirect = 'piutang.php';
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $refererPath = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PATH);
        $refererQuery = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_QUERY);

        if (!empty($refererPath)) {
            // Ambil nama file saja agar redirect tetap relatif ke folder saat ini
            // dan tidak menghasilkan path ganda seperti modules/receivables/modules/receivables/...
            $targetFile = basename((string)$refererPath);
            $allowedTargets = ['piutang.php', 'pelanggan.php'];

            if (in_array($targetFile, $allowedTargets, true)) {
                $redirect = $targetFile;
                if (!empty($refererQuery)) {
                    $redirect .= '?' . $refererQuery;
                }
            }
        }
    }

    header("Location: " . $redirect);
    exit;
}

if ($action === 'edit') {
    $id = $_POST['id'];
    $nama = $_POST['nama'];
    $telepon = $_POST['telepon'] ?? null;
    $surel = $_POST['surel'] ?? null;
    $alamat = $_POST['alamat'] ?? null;
    $kota = $_POST['kota'] ?? null;
    $aktif = $_POST['aktif'] ?? 1;
    $poin = max(0, intval($_POST['poin'] ?? 0));
    $level_id = $resolveValidLevelId($_POST['level_id'] ?? 0);
    
    $stmt = $conn->prepare("UPDATE pelanggan SET nama = ?, level_id = ?, telepon = ?, surel = ?, alamat = ?, kota = ?, aktif = ?, poin = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmt->bind_param("sissssiiiii", $nama, $level_id, $telepon, $surel, $alamat, $kota, $aktif, $poin, $id, $tenantId, $storeId);
    
    if ($stmt->execute()) {
        // Log aktivitas
        $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        if ($user_id) {
            logActivity($conn, $user_id, "Edit pelanggan - $nama", "pelanggan", $id);
        }
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Data pelanggan berhasil diupdate'];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Gagal mengupdate pelanggan: ' . $conn->error];
    }
    
    $stmt->close();
    header("Location: pelanggan.php");
    exit;
}

if ($action === 'sync_contacts_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    
    $contacts_json = $_POST['contacts'] ?? '[]';
    $contacts = json_decode($contacts_json, true);
    
    if (!is_array($contacts) || empty($contacts)) {
        echo json_encode(['success' => false, 'message' => 'Tidak ada data kontak yang dikirim.']);
        exit;
    }
    
    $imported = 0;
    $updated = 0;
    $skipped = 0;
    
    // Cari nomor terakhir untuk kode pelanggan PLGxxxx di toko aktif
    $last_number = 0;
    $res_code = $conn->query("SELECT kode FROM pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND kode LIKE 'PLG%' ORDER BY id DESC LIMIT 100");
    if ($res_code) {
        while ($r = $res_code->fetch_assoc()) {
            if (preg_match('/PLG(\d{4})/', $r['kode'], $m)) {
                $num = intval($m[1]);
                if ($num > $last_number) $last_number = $num;
            }
        }
    }
    
    $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
    
    foreach ($contacts as $c) {
        $nama = trim($c['nama'] ?? '');
        $raw_tel = trim($c['telepon'] ?? '');
        $surel = trim($c['surel'] ?? $c['email'] ?? '');
        $alamat = trim($c['alamat'] ?? '');
        $kota = trim($c['kota'] ?? '');
        
        if (empty($nama)) continue;
        
        // Bersihkan nomor telepon
        $clean_phone = preg_replace('/[^0-9]/', '', $raw_tel);
        if (strpos($clean_phone, '62') === 0) {
            $clean_phone = '0' . substr($clean_phone, 2);
        }
        
        $existing = null;
        if (!empty($clean_phone)) {
            $phone_esc = $conn->real_escape_string($clean_phone);
            $raw_phone_esc = $conn->real_escape_string($raw_tel);
            $q = $conn->query("SELECT id, nama, telepon FROM pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND (telepon = '$phone_esc' OR telepon = '$raw_phone_esc') LIMIT 1");
            if ($q && $q->num_rows > 0) {
                $existing = $q->fetch_assoc();
            }
        }
        
        if (!$existing) {
            $nama_esc = $conn->real_escape_string($nama);
            $q = $conn->query("SELECT id, nama, telepon FROM pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND LOWER(nama) = LOWER('$nama_esc') LIMIT 1");
            if ($q && $q->num_rows > 0) {
                $existing = $q->fetch_assoc();
            }
        }
        
        if ($existing) {
            // Update nomor jika sebelumnya kosong
            if (empty($existing['telepon']) && !empty($clean_phone)) {
                $upd_phone = $conn->real_escape_string($clean_phone);
                $conn->query("UPDATE pelanggan SET telepon = '$upd_phone' WHERE id = " . (int)$existing['id'] . " AND tenant_id = {$tenantId} AND store_id = {$storeId}");
                $updated++;
            } else {
                $skipped++;
            }
        } else {
            $last_number++;
            $kode = 'PLG' . str_pad($last_number, 4, '0', STR_PAD_LEFT);
            $stmt = $conn->prepare("INSERT INTO pelanggan (tenant_id, store_id, kode, nama, telepon, surel, alamat, kota, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
            $stmt->bind_param("iissssss", $tenantId, $storeId, $kode, $nama, $clean_phone, $surel, $alamat, $kota);
            if ($stmt->execute()) {
                $imported++;
                if ($user_id) {
                    logActivity($conn, $user_id, "Sync kontak HP - [$kode] $nama", "pelanggan", $conn->insert_id);
                }
            }
            $stmt->close();
        }
    }
    
    echo json_encode([
        'success' => true,
        'message' => "Sinkronisasi berhasil! {$imported} kontak baru ditambahkan, {$updated} diperbarui, {$skipped} dilewati (sudah ada).",
        'imported' => $imported,
        'updated' => $updated,
        'skipped' => $skipped
    ]);
    exit;
}
?>