<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../auth/login.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    echo json_encode(["error" => "Invalid id"]);
    exit;
}

$sql = "SELECT s.id, s.total, s.tanggal_penjualan as sale_date, s.nama_pelanggan as customer_name, s.level_pelanggan_id, s.nama_level_pelanggan, s.nomor_struk as receipt_number,
               s.metode_pembayaran, s.status_pembayaran, s.status, s.cancelled_at, s.cancelled_by_name, s.cancel_reason, s.biaya_ongkir,
               COALESCE(s.diskon_transaksi, 0) as diskon_transaksi,
               p.nama as product_name, s.jumlah as quantity,
               COALESCE(u.username, '') as kasir_name
        FROM penjualan s
        LEFT JOIN produk p ON s.produk_id = p.id
        LEFT JOIN pengguna u ON s.kasir_id = u.id
        WHERE s.id = $id
        LIMIT 1";

$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    echo json_encode($result->fetch_assoc());
} else {
    echo json_encode(["error" => "Not found"]);
}
