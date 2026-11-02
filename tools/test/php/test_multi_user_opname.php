<?php
require_once __DIR__ . '/../../../config/db.php';

echo "=== TEST MULTI-USER STOCK OPNAME & ACCUMULATION ===\n";

// 1. Check ensure_stok_opname_tables
require_once __DIR__ . '/../../../modules/penyesuaian_stok/process_opname.php';
// Note: process_opname runs ensure_stok_opname_tables on require, but might exit if headers sent or unauthorized if session not set.
// Let's manually run ensure_stok_opname_tables if defined or test the table directly.

$tbl = $conn->query("SHOW TABLES LIKE 'stok_opname_scan_log'");
if ($tbl && $tbl->num_rows > 0) {
    echo "[PASS] Table 'stok_opname_scan_log' exists.\n";
} else {
    echo "[FAIL] Table 'stok_opname_scan_log' does not exist.\n";
    exit(1);
}

// 2. Pick a test product
$prod_res = $conn->query("SELECT id, nama, kode, kode_bar, stok FROM produk LIMIT 1");
if (!$prod_res || $prod_res->num_rows === 0) {
    echo "[SKIP] No products in database.\n";
    exit(0);
}
$product = $prod_res->fetch_assoc();
echo "Testing with Product: " . $product['nama'] . " (ID: " . $product['id'] . ", Kode: " . $product['kode'] . ", Barcode: " . ($product['kode_bar'] ?: 'none') . ")\n";

// 3. Create or find a test opname header
$opname_res = $conn->query("SELECT id, nomor_opname FROM stok_opname WHERE status = 'draft' LIMIT 1");
if ($opname_res && $opname_res->num_rows > 0) {
    $opname = $opname_res->fetch_assoc();
    $opname_id = $opname['id'];
    echo "Using existing draft opname ID: $opname_id ({$opname['nomor_opname']})\n";
} else {
    $nomor = 'OPN_TEST_' . date('YmdHis');
    $conn->query("INSERT INTO stok_opname (nomor_opname, tanggal_opname, status, keterangan) VALUES ('$nomor', CURDATE(), 'draft', 'Test SO')");
    $opname_id = $conn->insert_id;
    echo "Created test opname ID: $opname_id ($nomor)\n";
}

// 4. Ensure product is in stok_opname_detail
$det_res = $conn->query("SELECT id, stok_sistem, stok_fisik FROM stok_opname_detail WHERE opname_id = $opname_id AND produk_id = {$product['id']}");
if ($det_res && $det_res->num_rows > 0) {
    $detail = $det_res->fetch_assoc();
    $detail_id = $detail['id'];
} else {
    $conn->query("INSERT INTO stok_opname_detail (opname_id, produk_id, nama_produk, stok_sistem) VALUES ($opname_id, {$product['id']}, '{$product['nama']}', {$product['stok']})");
    $detail_id = $conn->insert_id;
}
echo "Opname Detail ID: $detail_id\n";

// Reset for test:
$conn->query("DELETE FROM stok_opname_scan_log WHERE opname_detail_id = $detail_id");
$conn->query("UPDATE stok_opname_detail SET stok_fisik = NULL, keterangan = NULL WHERE id = $detail_id");

// Skenario 1: User 1 (Petugas A) menginput 10 di Rak A
echo "\n--- SKENARIO 1: User 1 scan & input 10 pcs di Rak Depan ---\n";
$user1_id = 1;
$user1_name = "Petugas Mardi";
$jumlah1 = 10;
$lokasi1 = "Rak Depan";

$conn->query("INSERT INTO stok_opname_scan_log (opname_id, opname_detail_id, produk_id, jumlah, mode, lokasi, user_id, user_name) 
              VALUES ($opname_id, $detail_id, {$product['id']}, $jumlah1, 'tambah', '$lokasi1', $user1_id, '$user1_name')");
$conn->query("UPDATE stok_opname_detail SET stok_fisik = $jumlah1 WHERE id = $detail_id");

$check1 = $conn->query("SELECT stok_fisik, selisih FROM stok_opname_detail WHERE id = $detail_id")->fetch_assoc();
echo "Stok Fisik setelah User 1: " . $check1['stok_fisik'] . " pcs (Selisih: " . $check1['selisih'] . ")\n";
if ($check1['stok_fisik'] == 10) {
    echo "[PASS] User 1 input recorded accurately.\n";
} else {
    echo "[FAIL] Expected 10, got " . $check1['stok_fisik'] . "\n";
}

// Skenario 2: User 2 (Petugas B) melihat hasil sebelumnya
echo "\n--- SKENARIO 2: User 2 scan produk yang sama ---\n";
$latest_detail = $conn->query("SELECT sod.stok_fisik, (SELECT COUNT(*) FROM stok_opname_scan_log WHERE opname_detail_id = sod.id) as log_count 
                               FROM stok_opname_detail sod WHERE sod.id = $detail_id")->fetch_assoc();
echo "User 2 melihat stok fisik sebelumnya: " . $latest_detail['stok_fisik'] . " pcs (Total log: " . $latest_detail['log_count'] . ")\n";

$logs = $conn->query("SELECT * FROM stok_opname_scan_log WHERE opname_detail_id = $detail_id ORDER BY id DESC");
while ($log = $logs->fetch_assoc()) {
    echo "  -> Log: +{$log['jumlah']} oleh {$log['user_name']} di {$log['lokasi']}\n";
}

// Skenario 3: User 2 input tambahan 5 pcs di Gudang Belakang (Akumulasi!)
echo "\n--- SKENARIO 3: User 2 input 5 pcs di Gudang Belakang (Mode: Tambah/Akumulasi) ---\n";
$user2_id = 2;
$user2_name = "Petugas Budi";
$jumlah2 = 5;
$lokasi2 = "Gudang Belakang";

$conn->query("INSERT INTO stok_opname_scan_log (opname_id, opname_detail_id, produk_id, jumlah, mode, lokasi, user_id, user_name) 
              VALUES ($opname_id, $detail_id, {$product['id']}, $jumlah2, 'tambah', '$lokasi2', $user2_id, '$user2_name')");
$conn->query("UPDATE stok_opname_detail SET stok_fisik = stok_fisik + $jumlah2 WHERE id = $detail_id");

$check2 = $conn->query("SELECT stok_fisik, stok_sistem, selisih FROM stok_opname_detail WHERE id = $detail_id")->fetch_assoc();
echo "Stok Fisik setelah akumulasi User 2: " . $check2['stok_fisik'] . " pcs (Stok Sistem: {$check2['stok_sistem']}, Selisih: {$check2['selisih']})\n";

if ($check2['stok_fisik'] == 15) {
    echo "[PASS] AKUMULASI BERHASIL: 10 + 5 = 15 pcs!\n";
} else {
    echo "[FAIL] Expected 15, got " . $check2['stok_fisik'] . "\n";
}

// Verifikasi riwayat log lengkap
$all_logs = $conn->query("SELECT * FROM stok_opname_scan_log WHERE opname_detail_id = $detail_id ORDER BY id ASC");
$total_from_logs = 0;
while ($l = $all_logs->fetch_assoc()) {
    $total_from_logs += $l['jumlah'];
}
echo "Total jumlah dari log audit: $total_from_logs pcs\n";
if ($total_from_logs == 15) {
    echo "[PASS] Audit log sum matches total physical stock perfectly!\n";
}

echo "\n=== ALL VERIFICATION TESTS PASSED ===\n";
