<?php
require __DIR__ . '/../../config/db.php';

echo "=== transaksi_detail (mie) ===\n";
$q1 = "SELECT nomor_struk,tanggal_transaksi,nama_produk,satuan_digunakan,jumlah,berat_kg_satuan,
        (jumlah*CASE WHEN berat_kg_satuan IS NULL OR berat_kg_satuan<=0 THEN 1 ELSE berat_kg_satuan END) AS qty_konversi,
        subtotal
       FROM transaksi_detail
       WHERE nama_produk LIKE '%mie%'
       ORDER BY tanggal_transaksi DESC
       LIMIT 15";
$r1 = $conn->query($q1);
if ($r1) {
    while ($row = $r1->fetch_assoc()) {
        echo json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

echo "\n=== produk_satuan (mie) ===\n";
$q2 = "SELECT p.id,p.kode,p.nama,s.nama_satuan,
              COALESCE(ps.konversi_override,s.konversi) AS konversi,
              ps.harga_jual,ps.is_default
       FROM produk p
       LEFT JOIN produk_satuan ps ON ps.produk_id=p.id
       LEFT JOIN satuan s ON s.id=ps.satuan_id
       WHERE p.nama LIKE '%mie%'
       ORDER BY p.id, konversi";
$r2 = $conn->query($q2);
if ($r2) {
    while ($row = $r2->fetch_assoc()) {
        echo json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
    }
}
