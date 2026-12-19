<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../auth/login.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

$start_date = $_GET['start_date'];
$end_date = $_GET['end_date'];

$sql = "SELECT s.id,
           s.total,
           s.tanggal_penjualan as sale_date,
           s.nama_pelanggan as customer_name,
           s.level_pelanggan_id,
           s.nama_level_pelanggan,
           s.nomor_struk as receipt_number,
           s.metode_pembayaran,
           s.status_pembayaran,
           s.status,
           s.cancelled_at,
           s.cancelled_by_name,
           s.cancel_reason,
           s.biaya_ongkir,
           COALESCE(s.diskon_transaksi, 0) as diskon_transaksi,
           p.nama as product_name,
           s.jumlah as quantity,
           COALESCE(u.username, '') as kasir_name
    FROM penjualan s
    LEFT JOIN produk p ON s.produk_id = p.id
    LEFT JOIN pengguna u ON s.kasir_id = u.id
    WHERE DATE(s.tanggal_penjualan) BETWEEN '$start_date' AND '$end_date'
    ORDER BY s.tanggal_penjualan DESC";

$result = $conn->query($sql);

$transactions = [];
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        // Normalisasi nilai yang diperlukan untuk tampilan
        $row['customer_name'] = $row['customer_name'] ?: 'umum';
        $row['payment_status'] = (
            ($row['metode_pembayaran'] ?? '') === 'piutang' ||
            ($row['status_pembayaran'] ?? '') === 'kredit' ||
            ($row['status_pembayaran'] ?? '') === 'belum_lunas'
        ) ? 'piutang' : 'cash';
        $transactions[] = $row;
    }
}

echo json_encode($transactions);
?>
