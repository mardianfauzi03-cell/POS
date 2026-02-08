<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$nomor_struk = isset($_GET['nomor_struk']) ? $_GET['nomor_struk'] : '';

if (empty($nomor_struk)) {
    echo json_encode(['error' => 'Nomor struk tidak diberikan']);
    exit;
}

$nomor_struk = $conn->real_escape_string($nomor_struk);

// Query untuk mengambil semua detail transaksi dengan nomor struk yang sama
// Tidak perlu JOIN dengan penjualan karena dapat menyebabkan duplikasi
// Metode pembayaran diambil dari salah satu row penjualan terpisah
$query = "SELECT 
            td.nomor_struk,
            td.tanggal_transaksi,
            td.nama_kasir,
            td.nama_produk,
            td.satuan_digunakan,
            td.harga_jual,
            td.harga_beli,
            td.jumlah,
            td.subtotal,
            td.nama_pelanggan
            FROM transaksi_detail td
            WHERE td.nomor_struk = '$nomor_struk'
            ORDER BY td.tanggal_transaksi ASC";

$result = $conn->query($query);

if (!$result || $result->num_rows === 0) {
    echo json_encode(['error' => 'Struk tidak ditemukan']);
    exit;
}

// Get payment method separately to avoid join duplication
$payment_query = "SELECT metode_pembayaran FROM penjualan WHERE nomor_struk = '$nomor_struk' LIMIT 1";
$payment_result = $conn->query($payment_query);
$payment_method = 'cash';
if ($payment_result && $payment_result->num_rows > 0) {
    $payment_row = $payment_result->fetch_assoc();
    $payment_method = $payment_row['metode_pembayaran'] ?? 'cash';
}

// Fetch all items for this receipt
$items = [];
$tanggal_transaksi = '';
$nama_kasir = '';
$nama_pelanggan = '';

while ($row = $result->fetch_assoc()) {
    // Aggregate items by product name, price, and unit
    $key = $row['nama_produk'] . '|' . $row['harga_jual'] . '|' . ($row['satuan_digunakan'] ?? '');
    if (!isset($items[$key])) {
        $items[$key] = [
            'nama_produk' => $row['nama_produk'],
            'satuan_digunakan' => $row['satuan_digunakan'],
            'harga_jual' => $row['harga_jual'],
            'jumlah' => (int)$row['jumlah'],
            'subtotal' => (float)$row['subtotal']
        ];
    } else {
        $items[$key]['jumlah'] += (int)$row['jumlah'];
        $items[$key]['subtotal'] += (float)$row['subtotal'];
    }
    
    if (empty($tanggal_transaksi)) {
        $tanggal_transaksi = $row['tanggal_transaksi'];
        $nama_kasir = $row['nama_kasir'];
        $nama_pelanggan = $row['nama_pelanggan'];
    }
}

// Return as JSON
echo json_encode([
    'nomor_struk' => $nomor_struk,
    'tanggal_transaksi' => $tanggal_transaksi,
    'nama_kasir' => $nama_kasir,
    'nama_pelanggan' => $nama_pelanggan,
    'metode_pembayaran' => $payment_method,
    'items' => array_values($items)
]);
?>
