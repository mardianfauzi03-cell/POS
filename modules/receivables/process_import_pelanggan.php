<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Sesi login tidak sah.']);
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/point_helper.php';

enforceMenuAccess($conn, 'customers');
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(true);
$storeId = (int)getCurrentStoreId();
if ($storeId <= 0) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Konteks toko aktif tidak valid.']);
    exit;
}
ensurePointSchema($conn);

header('Content-Type: application/json; charset=utf-8');

$action = $_POST['action'] ?? '';
$rows_json = $_POST['rows'] ?? '[]';
$rows = json_decode($rows_json, true);

if (!is_array($rows) || empty($rows)) {
    echo json_encode(['success' => false, 'message' => 'Tidak ada baris data yang dikirim untuk diimpor.']);
    exit;
}

$imported = 0;
$updated = 0;
$skipped = 0;

// Cari counter nomor kode pelanggan PLGxxxx
$last_number = 0;
$res_code = $conn->query("SELECT kode FROM pelanggan WHERE kode LIKE 'PLG%' ORDER BY id DESC LIMIT 50");
if ($res_code) {
    while ($r = $res_code->fetch_assoc()) {
        if (preg_match('/PLG(\d{4})/', $r['kode'], $m)) {
            $num = intval($m[1]);
            if ($num > $last_number) {
                $last_number = $num;
            }
        }
    }
}

foreach ($rows as $row) {
    $nama = trim($row['nama'] ?? ($row['Nama'] ?? ($row['nama_pelanggan'] ?? '')));
    if (empty($nama)) {
        $skipped++;
        continue;
    }

    $telepon = trim($row['telepon'] ?? ($row['Telepon'] ?? ($row['no_telepon'] ?? ($row['hp'] ?? ''))));
    $surel = trim($row['surel'] ?? ($row['email'] ?? ($row['Email'] ?? '')));
    $alamat = trim($row['alamat'] ?? ($row['Alamat'] ?? ''));
    $kota = trim($row['kota'] ?? ($row['Kota'] ?? ''));
    $poin = max(0, intval($row['poin'] ?? ($row['Poin'] ?? ($row['total_poin'] ?? 0))));
    
    // Status aktif
    $aktif_raw = strtolower(trim((string)($row['aktif'] ?? ($row['status'] ?? ($row['Status'] ?? '1')))));
    $aktif = ($aktif_raw === '0' || $aktif_raw === 'nonaktif' || $aktif_raw === 'tidak') ? 0 : 1;

    $nama_esc = $conn->real_escape_string($nama);
    $telepon_esc = $conn->real_escape_string($telepon);
    $surel_esc = $conn->real_escape_string($surel);
    $alamat_esc = $conn->real_escape_string($alamat);
    $kota_esc = $conn->real_escape_string($kota);

    // Cek apakah pelanggan sudah ada (berdasarkan nama atau telepon)
    $check = null;
    if (!empty($telepon)) {
        $check = $conn->query("SELECT id, kode, poin FROM pelanggan WHERE telepon = '$telepon_esc' OR LOWER(nama) = LOWER('$nama_esc') LIMIT 1");
    } else {
        $check = $conn->query("SELECT id, kode, poin FROM pelanggan WHERE LOWER(nama) = LOWER('$nama_esc') LIMIT 1");
    }

    if ($check && $check->num_rows > 0) {
        $existing = $check->fetch_assoc();
        $existingId = $existing['id'];
        
        // Update data pelanggan yang ada
        $sql = "UPDATE pelanggan SET 
                nama = '$nama_esc',
                telepon = " . (!empty($telepon) ? "'$telepon_esc'" : "telepon") . ",
                surel = " . (!empty($surel) ? "'$surel_esc'" : "surel") . ",
                alamat = " . (!empty($alamat) ? "'$alamat_esc'" : "alamat") . ",
                kota = " . (!empty($kota) ? "'$kota_esc'" : "kota") . ",
                poin = " . ($poin > 0 ? "poin + $poin" : "poin") . ",
                aktif = $aktif
                WHERE id = $existingId";
        $conn->query($sql);
        $updated++;
    } else {
        // Generate kode baru
        $last_number++;
        $new_kode = 'PLG' . str_pad($last_number, 4, '0', STR_PAD_LEFT);

        // Jika row memiliki kode dan belum terpakai, gunakan kode tersebut
        $custom_kode = trim($row['kode'] ?? ($row['Kode'] ?? ''));
        if (!empty($custom_kode)) {
            $custom_kode_esc = $conn->real_escape_string($custom_kode);
            $chk_c = $conn->query("SELECT id FROM pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND kode = '$custom_kode_esc' LIMIT 1");
            if ($chk_c && $chk_c->num_rows == 0) {
                $new_kode = $custom_kode;
            }
        }

        $sql = "INSERT INTO pelanggan (tenant_id, store_id, kode, nama, telepon, surel, alamat, kota, poin, aktif) 
                VALUES ({$tenantId}, {$storeId}, '$new_kode', '$nama_esc', '$telepon_esc', '$surel_esc', '$alamat_esc', '$kota_esc', $poin, $aktif)";
        if ($conn->query($sql)) {
            $imported++;
        } else {
            $skipped++;
        }
    }
}

// Log aktivitas
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
if ($user_id) {
    logActivity($conn, $user_id, "Import pelanggan dari Excel: $imported baru, $updated diperbarui, $skipped dilewati", "pelanggan");
}

echo json_encode([
    'success' => true,
    'imported' => $imported,
    'updated' => $updated,
    'skipped' => $skipped,
    'total' => count($rows),
    'message' => "Proses import selesai! Ditambahkan: $imported, Diperbarui: $updated, Dilewati: $skipped."
]);
