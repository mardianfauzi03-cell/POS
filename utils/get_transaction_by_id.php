<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: login.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    echo json_encode(["error" => "Invalid id"]);
    exit;
}

$sql = "SELECT s.id, s.total, s.tanggal_penjualan as sale_date, s.nama_pelanggan as customer_name, s.nomor_struk as receipt_number,
               p.nama as product_name, s.jumlah as quantity
        FROM penjualan s
        LEFT JOIN produk p ON s.produk_id = p.id
        WHERE s.id = $id
        LIMIT 1";

$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    echo json_encode($result->fetch_assoc());
} else {
    echo json_encode(["error" => "Not found"]);
}
