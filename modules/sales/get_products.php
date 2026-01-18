<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';

$query = "SELECT id, kode, nama, harga_jual, stok FROM produk ORDER BY nama";
$result = $conn->query($query);

$products = [];
if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

header('Content-Type: application/json');
echo json_encode($products);
?>
