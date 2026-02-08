<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');
require_once '../config/db.php';

try {
    $produk_id = intval($_GET['id'] ?? 0);
    
    if ($produk_id <= 0) {
        throw new Exception("ID produk tidak valid");
    }
    
    // Get detail produk
    $query = "SELECT id, nama, kode, stok, harga_jual, harga_beli FROM produk WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $produk_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $produk = $result->fetch_assoc();
    
    if (!$produk) {
        throw new Exception("Produk tidak ditemukan");
    }
    
    // Get satuan dari tabel produk_satuan
    // Catatan: konversi di tabel satuan adalah faktor konversi (berat dalam satuan unit terkecil)
    // Contoh: karung=50.000 berarti 1 karung = 50kg
    $satuan_query = "SELECT s.nama_satuan, s.konversi FROM produk_satuan ps 
                     JOIN satuan s ON ps.satuan_id = s.id 
                     WHERE ps.produk_id = ? AND ps.is_default = 1 LIMIT 1";
    $satuan_stmt = $conn->prepare($satuan_query);
    $satuan_stmt->bind_param("i", $produk_id);
    $satuan_stmt->execute();
    $satuan_result = $satuan_stmt->get_result();
    $satuan_row = $satuan_result->fetch_assoc();
    
    $nama_satuan = $satuan_row['nama_satuan'] ?? 'kg';
    // konversi adalah berat dalam kg (dari tabel satuan)
    $berat_kg = floatval($satuan_row['konversi'] ?? 1);
    
    // Hitung harga modal per kg
    $harga_modal_per_kg = $berat_kg > 0 ? floatval($produk['harga_beli']) / $berat_kg : floatval($produk['harga_beli']);
    
    echo json_encode([
        'id' => intval($produk['id']),
        'nama' => $produk['nama'],
        'kode' => $produk['kode'],
        'satuan' => $nama_satuan,
        'berat_kg' => $berat_kg,
        'stok' => floatval($produk['stok']),
        'harga' => floatval($produk['harga_jual'] ?? 0),
        'harga_modal' => floatval($produk['harga_beli'] ?? 0),
        'harga_modal_per_kg' => $harga_modal_per_kg
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
