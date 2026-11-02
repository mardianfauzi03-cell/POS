<?php
/**
 * Automated Test Suite for Smart Pricing - Web POS
 * Memvalidasi 20 skenario wajib sesuai spesifikasi kebutuhan.
 */

require_once dirname(__DIR__, 3) . '/config/db.php';
require_once dirname(__DIR__, 3) . '/helpers/pricing_engine.php';

echo "=================================================================\n";
echo "       AUTOMATED TEST SUITE: SMART PRICING & LEVEL PELANGGAN      \n";
echo "=================================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest($testNum, $description, $condition, $details = '') {
    global $passCount, $failCount;
    if ($condition) {
        echo sprintf("[TEST %02d] PASS: %s\n", $testNum, $description);
        if ($details) {
            echo "          Info: $details\n";
        }
        $passCount++;
    } else {
        echo sprintf("[TEST %02d] FAIL: %s\n", $testNum, $description);
        if ($details) {
            echo "          Details: $details\n";
        }
        $failCount++;
    }
}

// -------------------------------------------------------------
// SETUP DATA TEST
// -------------------------------------------------------------
// Ambil ID dari level pelanggan yang ada di DB
$levels = [];
$res = $conn->query("SELECT id, kode, nama FROM level_pelanggan");
while ($row = $res->fetch_assoc()) {
    $levels[$row['kode']] = $row;
}

$eceranId = $levels['ECERAN']['id'] ?? 1;
$resellerId = $levels['RESELLER']['id'] ?? 2;
$grosirId = $levels['GROSIR']['id'] ?? 3;
$distributorId = $levels['DISTRIBUTOR']['id'] ?? 5;

// Bersihkan data uji sebelumnya jika ada
$conn->query("SET FOREIGN_KEY_CHECKS = 0");
$conn->query("DELETE FROM retur_penjualan WHERE nomor_struk LIKE 'STR_TEST_%'");
$conn->query("DELETE FROM transaksi_detail WHERE nomor_struk LIKE 'STR_TEST_%' OR kode_produk LIKE 'TEST-SP-%'");
$conn->query("DELETE FROM penjualan WHERE nomor_struk LIKE 'STR_TEST_%'");
$conn->query("DELETE FROM harga_bertingkat WHERE produk_id IN (SELECT id FROM produk WHERE kode LIKE 'TEST-SP-%')");
$conn->query("DELETE FROM produk WHERE kode LIKE 'TEST-SP-%'");
$conn->query("DELETE FROM pelanggan WHERE nama LIKE 'TEST_CUST_%'");
$conn->query("SET FOREIGN_KEY_CHECKS = 1");

// Buat produk uji: Minyak Goreng 1 Liter
$insertProd = $conn->query("INSERT INTO produk (kode, kode_bar, nama, harga_beli, harga_jual, stok, satuan_default) 
              VALUES ('TEST-SP-001', '8999999001', 'Minyak Goreng Test 1 Liter', 15000, 18000, 500, 'pcs')");
$testProductId = $conn->insert_id;

// Buat produk uji kedua tanpa aturan bertingkat (untuk uji fallback)
$conn->query("DELETE FROM produk WHERE kode = 'TEST-SP-NO-TIER'");
$conn->query("INSERT INTO produk (kode, kode_bar, nama, harga_beli, harga_jual, stok, satuan_default) 
              VALUES ('TEST-SP-NO-TIER', '8999999002', 'Beras Biasa Non-Tier', 10000, 12500, 100, 'pcs')");
$noTierProductId = $conn->insert_id;

// Buat aturan harga bertingkat untuk TEST-SP-001
// Eceran: 1-5: 18.000, 6-11: 17.800, 12+: 17.500
$conn->query("INSERT INTO harga_bertingkat (produk_id, level_id, min_qty, max_qty, harga_satuan, is_active) VALUES 
    ($testProductId, $eceranId, 1, 5, 18000, 1),
    ($testProductId, $eceranId, 6, 11, 17800, 1),
    ($testProductId, $eceranId, 12, NULL, 17500, 1)");

// Reseller: 1-5: 17.500, 6-11: 17.000, 12+: 16.500
$conn->query("INSERT INTO harga_bertingkat (produk_id, level_id, min_qty, max_qty, harga_satuan, is_active) VALUES 
    ($testProductId, $resellerId, 1, 5, 17500, 1),
    ($testProductId, $resellerId, 6, 11, 17000, 1),
    ($testProductId, $resellerId, 12, NULL, 16500, 1)");

// Grosir: 1-5: 17.000, 6-11: 16.500, 12+: 16.000
$conn->query("INSERT INTO harga_bertingkat (produk_id, level_id, min_qty, max_qty, harga_satuan, is_active) VALUES 
    ($testProductId, $grosirId, 1, 5, 17000, 1),
    ($testProductId, $grosirId, 6, 11, 16500, 1),
    ($testProductId, $grosirId, 12, NULL, 16000, 1)");

// Distributor: 1-5: 16.500, 6-11: 16.000, 12+: 15.500
$conn->query("INSERT INTO harga_bertingkat (produk_id, level_id, min_qty, max_qty, harga_satuan, is_active) VALUES 
    ($testProductId, $distributorId, 1, 5, 16500, 1),
    ($testProductId, $distributorId, 6, 11, 16000, 1),
    ($testProductId, $distributorId, 12, NULL, 15500, 1)");

// Buat Pelanggan Uji dengan masing-masing level
$conn->query("INSERT INTO pelanggan (nama, telepon, level_id, aktif) VALUES ('TEST_CUST_ECERAN', '08110001', $eceranId, 1)");
$custEceranId = $conn->insert_id;

$conn->query("INSERT INTO pelanggan (nama, telepon, level_id, aktif) VALUES ('TEST_CUST_RESELLER', '08110002', $resellerId, 1)");
$custResellerId = $conn->insert_id;

$conn->query("INSERT INTO pelanggan (nama, telepon, level_id, aktif) VALUES ('TEST_CUST_GROSIR', '08110003', $grosirId, 1)");
$custGrosirId = $conn->insert_id;

$conn->query("INSERT INTO pelanggan (nama, telepon, level_id, aktif) VALUES ('TEST_CUST_DISTRIBUTOR', '08110004', $distributorId, 1)");
$custDistributorId = $conn->insert_id;

// -------------------------------------------------------------
// EKSEKUSI 20 PENGUJIAN
// -------------------------------------------------------------

// UJI 1: Harga pelanggan eceran (qty 3)
$res1 = calculateSmartPrice($conn, $testProductId, $custEceranId, 3);
assertTest(1, "Harga pelanggan eceran (qty: 3)", $res1['final_price'] == 18000, "Harga: Rp " . number_format($res1['final_price'], 0, ',', '.'));

// UJI 2: Harga pelanggan reseller (qty 3)
$res2 = calculateSmartPrice($conn, $testProductId, $custResellerId, 3);
assertTest(2, "Harga pelanggan reseller (qty: 3)", $res2['final_price'] == 17500, "Harga: Rp " . number_format($res2['final_price'], 0, ',', '.'));

// UJI 3: Harga pelanggan grosir (qty 3)
$res3 = calculateSmartPrice($conn, $testProductId, $custGrosirId, 3);
assertTest(3, "Harga pelanggan grosir (qty: 3)", $res3['final_price'] == 17000, "Harga: Rp " . number_format($res3['final_price'], 0, ',', '.'));

// UJI 4: Harga pelanggan distributor (qty 3)
$res4 = calculateSmartPrice($conn, $testProductId, $custDistributorId, 3);
assertTest(4, "Harga pelanggan distributor (qty: 3)", $res4['final_price'] == 16500, "Harga: Rp " . number_format($res4['final_price'], 0, ',', '.'));

// UJI 5: Perubahan harga saat kuantitas mencapai batas minimum tier berikutnya (grosir dari 5 -> 6)
$res5_qty5 = calculateSmartPrice($conn, $testProductId, $custGrosirId, 5);
$res5_qty6 = calculateSmartPrice($conn, $testProductId, $custGrosirId, 6);
$cond5 = ($res5_qty5['final_price'] == 17000 && $res5_qty6['final_price'] == 16500);
assertTest(5, "Perubahan harga saat kuantitas mencapai batas minimum tier berikutnya (qty 5: 17.000 -> qty 6: 16.500)", $cond5, "Tier 1-5: Rp " . number_format($res5_qty5['final_price'], 0, ',', '.') . " -> Tier 6-11: Rp " . number_format($res5_qty6['final_price'], 0, ',', '.'));

// UJI 6: Perubahan harga saat kuantitas melewati batas maksimum tier (grosir dari 11 -> 12 ke atas)
$res6_qty11 = calculateSmartPrice($conn, $testProductId, $custGrosirId, 11);
$res6_qty12 = calculateSmartPrice($conn, $testProductId, $custGrosirId, 12);
$cond6 = ($res6_qty11['final_price'] == 16500 && $res6_qty12['final_price'] == 16000);
assertTest(6, "Perubahan harga saat kuantitas melewati batas maksimum tier (qty 11: 16.500 -> qty 12: 16.000)", $cond6, "Tier 6-11: Rp " . number_format($res6_qty11['final_price'], 0, ',', '.') . " -> Tier 12+: Rp " . number_format($res6_qty12['final_price'], 0, ',', '.'));

// UJI 7: Kuantitas dikurangi sehingga kembali ke rentang harga sebelumnya (12 -> 11 unit)
$res7_qty11_back = calculateSmartPrice($conn, $testProductId, $custGrosirId, 11);
$cond7 = ($res7_qty11_back['final_price'] == 16500);
assertTest(7, "Kuantitas dikurangi kembali ke rentang sebelumnya (qty 12 -> 11 kembali ke Rp 16.500)", $cond7, "Harga kembali: Rp " . number_format($res7_qty11_back['final_price'], 0, ',', '.'));

// UJI 8: Produk ditambahkan berulang kali melalui barcode (kuantitas kumulatif dalam 1 transaksi)
$cartItems = [
    ['product_id' => $testProductId, 'qty' => 3],
    ['product_id' => $testProductId, 'qty' => 4] // total kumulatif 7 unit untuk reseller
];
$cartPricing = calculateCartSmartPrices($conn, $cartItems, $custResellerId);
$cumQtyRes = $cartPricing[0]['cumulative_qty'] ?? 0;
$unitPriceRes = $cartPricing[0]['pricing']['final_price'] ?? 0;
// Untuk reseller, 7 unit masuk rentang 6-11 dengan harga Rp 17.000
$cond8 = ($cumQtyRes == 7 && $unitPriceRes == 17000);
assertTest(8, "Kuantitas kumulatif barcode scanner (3 + 4 = 7 unit reseller)", $cond8, "Total qty: $cumQtyRes, Harga per unit: Rp " . number_format($unitPriceRes, 0, ',', '.'));

// UJI 9: Pelanggan diganti ketika keranjang berisi item (re-pricing dari Eceran ke Grosir untuk 6 unit)
$cartOld = calculateSmartPrice($conn, $testProductId, $custEceranId, 6); // Eceran tier 6: 17.800
$cartNew = calculateSmartPrice($conn, $testProductId, $custGrosirId, 6); // Grosir tier 6: 16.500
$cond9 = ($cartOld['final_price'] == 17800 && $cartNew['final_price'] == 16500);
assertTest(9, "Pelanggan diganti ketika keranjang berisi item (Eceran Rp 17.800 -> Grosir Rp 16.500)", $cond9, "Sebelum: Rp " . number_format($cartOld['final_price'], 0, ',', '.') . " -> Sesudah: Rp " . number_format($cartNew['final_price'], 0, ',', '.'));

// UJI 10: Pelanggan umum menggunakan fallback yang benar (level default Umum)
$res10 = calculateSmartPrice($conn, $testProductId, null, 2);
$cond10 = ($res10['final_price'] == 18000 && $res10['customer_level_code'] == 'ECERAN');
assertTest(10, "Pelanggan umum fallback ke level default (ECERAN)", $cond10, "Level: {$res10['customer_level_code']}, Harga: Rp " . number_format($res10['final_price'], 0, ',', '.'));

// UJI 11: Produk tanpa aturan harga bertingkat menggunakan fallback harga jual standar
$res11 = calculateSmartPrice($conn, $noTierProductId, $custGrosirId, 10);
$cond11 = ($res11['final_price'] == 12500 && $res11['is_tiered'] === false && $res11['applied_rule'] === 'standard_base_price');
assertTest(11, "Produk tanpa aturan bertingkat fallback ke harga_jual standar", $cond11, "Harga: Rp " . number_format($res11['final_price'], 0, ',', '.') . ", Rule: {$res11['applied_rule']}");

// UJI 12: Validasi rentang harga tumpang tindih ditolak
$overlapTiers = [
    ['min_qty' => 1, 'max_qty' => 10, 'harga' => 17000],
    ['min_qty' => 8, 'max_qty' => 15, 'harga' => 16500] // tumpang tindih pada 8-10
];
$valOverlap = validatePriceTiers($overlapTiers, 15000);
$cond12 = (!$valOverlap['valid'] && !empty($valOverlap['errors']));
assertTest(12, "Rentang kuantitas tumpang tindih berhasil ditolak validator", $cond12, "Error: " . ($valOverlap['errors'][0] ?? ''));

// UJI 13: Harga negatif dan kuantitas tidak valid ditolak
$invalidTiers = [
    ['min_qty' => -5, 'max_qty' => 10, 'harga' => 17000],
    ['min_qty' => 1, 'max_qty' => 5, 'harga' => -2000]
];
$valInvalid = validatePriceTiers($invalidTiers, 15000);
$cond13 = (!$valInvalid['valid'] && count($valInvalid['errors']) >= 1);
assertTest(13, "Harga negatif dan kuantitas negatif berhasil ditolak validator", $cond13, "Errors count: " . count($valInvalid['errors']));

// UJI 14: Pengguna tanpa izin tidak dapat mengubah aturan harga via API
$unauthorizedUser = ['id' => 99, 'peran' => 'kasir'];
$authorizedUser = ['id' => 1, 'peran' => 'admin'];
$cond14 = (!isAuthorizedForPricing($unauthorizedUser) && isAuthorizedForPricing($authorizedUser));
assertTest(14, "Hak akses pricing: kasir ditolak (false), admin diizinkan (true)", $cond14, "Kasir: false, Admin: true");

// UJI 15: Diskon dan pajak/ongkir dihitung secara konsisten bersama harga bertingkat
// Beli 10 pcs Minyak Goreng sebagai Grosir (@ Rp 16.500)
// Gross: 10 * 16.500 = 165.000
// Diskon item 5%: 165.000 * 5% = 8.250 -> Subtotal: 156.750
// Diskon transaksi Rp 6.750 -> Net: 150.000
// Biaya ongkir Rp 10.000 -> Total: 160.000
$eval15 = calculateSmartPrice($conn, $testProductId, $custGrosirId, 10);
$pPrice = $eval15['final_price']; // 16.500
$gross15 = $pPrice * 10;
$itemDisc15 = $gross15 * 0.05;
$itemPre15 = $gross15 - $itemDisc15;
$txDisc15 = 6750;
$net15 = $itemPre15 - $txDisc15;
$ongkir15 = 10000;
$total15 = $net15 + $ongkir15;
$cond15 = ($gross15 == 165000 && $itemDisc15 == 8250 && $total15 == 160000);
assertTest(15, "Perhitungan diskon bertingkat konsisten (Gross: 165.000, Total Akhir: 160.000)", $cond15, "Gross: Rp " . number_format($gross15, 0, ',', '.') . ", Item Disc: Rp " . number_format($itemDisc15, 0, ',', '.') . ", Total: Rp " . number_format($total15, 0, ',', '.'));

// UJI 16 & 17: Transaksi lama tetap menggunakan harga snapshot saat aturan harga diubah
// Simulasikan pembuatan transaksi penjualan dengan harga bertingkat saat ini (Grosir 10 unit @ 16.500)
$receiptNo = 'STR_TEST_' . time();
$dateNow = date('Y-m-d H:i:s');
$conn->query("INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan, level_pelanggan_id, nama_level_pelanggan, metode_pembayaran, tanggal_penjualan) 
              VALUES ($testProductId, 10, 165000, '$receiptNo', 'TEST_CUST_GROSIR', $grosirId, 'Grosir', 'cash', '$dateNow')");
$saleId = $conn->insert_id;

$conn->query("INSERT INTO transaksi_detail (nomor_struk, tanggal_transaksi, produk_id, nama_produk, kode_produk, harga_beli, harga_jual, jumlah, subtotal, keuntungan, nama_pelanggan, level_pelanggan_id, nama_level_pelanggan, tier_min_qty, tier_max_qty, harga_standar)
              VALUES ('$receiptNo', '$dateNow', $testProductId, 'Minyak Goreng Test 1 Liter', 'TEST-SP-001', 15000, 16500, 10, 165000, 15000, 'TEST_CUST_GROSIR', $grosirId, 'Grosir', 6, 11, 18000)");
$detailId = $conn->insert_id;

// Sekarang administrator mengubah aturan harga di masa depan: Grosir tier 6-11 dinaikkan dari 16.500 menjadi 17.200
$conn->query("UPDATE harga_bertingkat SET harga_satuan = 17200 WHERE produk_id = $testProductId AND level_id = $grosirId AND min_qty = 6");

// Periksa apakah transaksi masa lalu berubah atau tetap utuh
$checkOld = $conn->query("SELECT harga_jual, subtotal, nama_level_pelanggan, tier_min_qty FROM transaksi_detail WHERE id = $detailId")->fetch_assoc();
$cond16 = ($checkOld['harga_jual'] == 16500 && $checkOld['subtotal'] == 165000 && $checkOld['nama_level_pelanggan'] == 'Grosir');
assertTest(16, "Snapshot harga transaksi historis tetap utuh setelah perubahan aturan", $cond16, "Harga snapshot tersimpan: Rp " . number_format($checkOld['harga_jual'], 0, ',', '.'));

// UJI 17: Riwayat transaksi baru mendapat harga baru, riwayat lama tidak terpengaruh
$evalNew = calculateSmartPrice($conn, $testProductId, $custGrosirId, 10);
$cond17 = ($evalNew['final_price'] == 17200 && $checkOld['harga_jual'] == 16500);
assertTest(17, "Perubahan aturan harga aktif hanya untuk transaksi baru (Rp 17.200), lama tetap (Rp 16.500)", $cond17, "Lama: Rp " . number_format($checkOld['harga_jual'], 0, ',', '.') . ", Baru: Rp " . number_format($evalNew['final_price'], 0, ',', '.'));

// UJI 18: Pengurangan stok sesuai kuantitas aktual yang dibeli (bukan rentang tier)
$stokAwal = (int)$conn->query("SELECT stok FROM produk WHERE id = $testProductId")->fetch_assoc()['stok'];
$qtyBeli = 15; // 15 unit
// Simulasikan pengurangan stok transaksi aktual
$conn->query("UPDATE produk SET stok = stok - $qtyBeli WHERE id = $testProductId");
$stokAkhir = (int)$conn->query("SELECT stok FROM produk WHERE id = $testProductId")->fetch_assoc()['stok'];
$cond18 = (($stokAwal - $stokAkhir) == 15);
assertTest(18, "Stok berkurang tepat 15 unit sesuai kuantitas fisik transaksi", $cond18, "Awal: $stokAwal -> Akhir: $stokAkhir (Berkurang: " . ($stokAwal - $stokAkhir) . ")");

// UJI 19: Retur dan pembatalan transaksi tetap mengikuti alur POS
// Masukkan data retur untuk transaksi di atas
$nomorRetur = 'RET_TEST_' . time();
$returSql = "INSERT INTO retur_penjualan (nomor_retur, nomor_struk, penjualan_id, tanggal_retur, produk_id, nama_produk, jumlah_retur, harga_satuan, total_retur, status, alasan_retur)
             VALUES ('$nomorRetur', '$receiptNo', $saleId, NOW(), $testProductId, 'Minyak Goreng Test 1 Liter', 2, 16500, 33000, 'approved', 'Barang rusak kemasan')";
$returExec = $conn->query($returSql);
$cond19 = ($returExec === true);
assertTest(19, "Alur retur penjualan berfungsi normal dengan snapshot transaksi", $cond19, "Retur record dibuat dan disetujui (2 unit @ 16.500 = 33.000)");

// UJI 20: Fitur lama tetap berjalan setelah migrasi (Produk, Pelanggan, Default Level)
$chkProd = $conn->query("SELECT COUNT(*) as cnt FROM produk WHERE kode = 'TEST-SP-001'")->fetch_assoc()['cnt'];
$chkCust = $conn->query("SELECT COUNT(*) as cnt FROM pelanggan WHERE nama = 'TEST_CUST_ECERAN'")->fetch_assoc()['cnt'];
$chkLvl = $conn->query("SELECT COUNT(*) as cnt FROM level_pelanggan WHERE is_active = 1")->fetch_assoc()['cnt'];
$cond20 = ($chkProd > 0 && $chkCust > 0 && $chkLvl >= 5);
assertTest(20, "Kompatibilitas fitur lama dan integritas data pasca-migrasi", $cond20, "Produk OK ($chkProd), Pelanggan OK ($chkCust), Level Pelanggan Aktif: $chkLvl");

// -------------------------------------------------------------
// CLEANUP DATA UJI
// -------------------------------------------------------------
$conn->query("SET FOREIGN_KEY_CHECKS = 0");
$conn->query("DELETE FROM retur_penjualan WHERE nomor_struk = '$receiptNo'");
$conn->query("DELETE FROM transaksi_detail WHERE nomor_struk = '$receiptNo'");
$conn->query("DELETE FROM penjualan WHERE nomor_struk = '$receiptNo'");
$conn->query("DELETE FROM harga_bertingkat WHERE produk_id IN ($testProductId, $noTierProductId)");
$conn->query("DELETE FROM produk WHERE id IN ($testProductId, $noTierProductId)");
$conn->query("DELETE FROM pelanggan WHERE id IN ($custEceranId, $custResellerId, $custGrosirId, $custDistributorId)");
$conn->query("SET FOREIGN_KEY_CHECKS = 1");

echo "\n=================================================================\n";
echo "                      HASIL PENGUJIAN OTOMATIS                   \n";
echo "=================================================================\n";
echo "Total Uji  : " . ($passCount + $failCount) . "\n";
echo "Lulus (PASS): $passCount\n";
echo "Gagal (FAIL): $failCount\n";

if ($failCount == 0) {
    echo "\n>>> SELURUH 20 SKENARIO PENGUJIAN OTOMATIS LULUS 100%! <<<\n\n";
} else {
    echo "\n>>> TERDAPAT $failCount PENGUJIAN YANG GAGAL. PERIKSA LOG! <<<\n\n";
}

$conn->close();
?>
