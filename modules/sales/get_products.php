<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit;
}
require_once __DIR__ . '/../../config/db.php';

$query = "SELECT id, kode, nama, harga_jual, harga_beli, stok FROM produk ORDER BY nama";
$result = $conn->query($query);

$products = [];
if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $product_id = $row['id'];
        
        // Get satuan (units) for this product
        $satuan_query = "SELECT ps.id as ps_id, s.id as satuan_id, s.nama_satuan, s.konversi, ps.harga_jual as satuan_harga, ps.is_default
                         FROM produk_satuan ps
                         JOIN satuan s ON ps.satuan_id = s.id
                         WHERE ps.produk_id = ?
                         ORDER BY s.konversi ASC";
        $satuan_stmt = $conn->prepare($satuan_query);
        $satuan_stmt->bind_param("i", $product_id);
        $satuan_stmt->execute();
        $satuan_result = $satuan_stmt->get_result();
        
        $satuan_list = [];
        $default_satuan = null;
        $smallest_satuan = null;
        
        while ($satuan_row = $satuan_result->fetch_assoc()) {
            $satuan_list[] = $satuan_row;
            if (!$smallest_satuan) {
                $smallest_satuan = $satuan_row;
            }
            if ($satuan_row['is_default']) {
                $default_satuan = $satuan_row;
            }
        }
        $satuan_stmt->close();
        
        // If there's no satuan defined, add a default one
        if (empty($satuan_list)) {
            $satuan_list = array(array(
                'ps_id' => null,
                'satuan_id' => null,
                'nama_satuan' => '',
                'konversi' => 0,
                'satuan_harga' => $row['harga_jual'],
                'is_default' => true
            ));
            $default_satuan = $satuan_list[0];
            $smallest_satuan = $satuan_list[0];
        }
        
        $row['satuan_list'] = $satuan_list;
        $row['default_satuan'] = $default_satuan ?? $smallest_satuan;
        $row['smallest_satuan'] = $smallest_satuan;
        $products[] = $row;
    }
}

header('Content-Type: application/json');
echo json_encode($products);
?>
