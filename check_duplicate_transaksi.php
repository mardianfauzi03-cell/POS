<?php
require_once 'config/db.php';

echo "=== Checking Transaksi Detail for Duplicates ===\n\n";

// Get latest struk
$query = "SELECT DISTINCT nomor_struk FROM transaksi_detail ORDER BY tanggal_transaksi DESC LIMIT 5";
$result = $conn->query($query);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $nomor_struk = $row['nomor_struk'];
        echo "Nomor Struk: $nomor_struk\n";
        echo str_repeat("-", 80) . "\n";
        
        // Get all items for this struk
        $detail_query = "SELECT 
            nama_produk, 
            satuan_digunakan, 
            jumlah, 
            harga_jual, 
            subtotal,
            COUNT(*) as count_rows
            FROM transaksi_detail 
            WHERE nomor_struk = '$nomor_struk'
            GROUP BY nama_produk, satuan_digunakan, jumlah, harga_jual, subtotal";
        
        $detail_result = $conn->query($detail_query);
        
        if ($detail_result && $detail_result->num_rows > 0) {
            while ($item = $detail_result->fetch_assoc()) {
                echo sprintf(
                    "  - %s (%s) | Qty: %d | @Rp %s | Sub: Rp %s | Rows: %d\n",
                    $item['nama_produk'],
                    $item['satuan_digunakan'] ?? 'null',
                    $item['jumlah'],
                    number_format($item['harga_jual'], 0, ',', '.'),
                    number_format($item['subtotal'], 0, ',', '.'),
                    $item['count_rows']
                );
            }
        }
        
        echo "\n";
    }
}

echo "\n=== Checking Penjualan Table ===\n\n";

// Check penjualan table for same struk
$penjualan_query = "SELECT nomor_struk, COUNT(*) as count_items FROM penjualan GROUP BY nomor_struk ORDER BY tanggal_penjualan DESC LIMIT 5";
$penjualan_result = $conn->query($penjualan_query);

if ($penjualan_result && $penjualan_result->num_rows > 0) {
    while ($row = $penjualan_result->fetch_assoc()) {
        echo sprintf("Nomor Struk: %s | Items in penjualan: %d\n", $row['nomor_struk'], $row['count_items']);
    }
}

$conn->close();
?>
