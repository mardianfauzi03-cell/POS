<?php
// Quick test untuk cek produk
require_once 'config/db.php';

echo "=== TESTING DATABASE PRODUK ===\n\n";

// 1. Cek total produk
$result = $conn->query('SELECT COUNT(*) as total FROM produk');
$row = $result->fetch_assoc();
echo "Total produk di database: " . $row['total'] . "\n\n";

// 2. Cek produk dengan is_active = 1 jika kolom ada
$check_column = "SHOW COLUMNS FROM produk LIKE 'is_active'";
$column_result = $conn->query($check_column);

if ($column_result && $column_result->num_rows > 0) {
    $result2 = $conn->query('SELECT COUNT(*) as total FROM produk WHERE is_active = 1');
    $row2 = $result2->fetch_assoc();
    echo "Produk aktif (is_active=1): " . $row2['total'] . "\n\n";
} else {
    echo "Kolom 'is_active' tidak ada di tabel produk\n\n";
}

// 3. Tampilkan 5 produk pertama
echo "5 Produk pertama:\n";
$result3 = $conn->query('SELECT id, nama, kode, satuan, stok FROM produk LIMIT 5');
while($r = $result3->fetch_assoc()) {
    echo sprintf("- ID: %d | %s (%s) | Stok: %s %s\n", 
        $r['id'], 
        $r['nama'], 
        $r['kode'],
        $r['stok'],
        $r['satuan']
    );
}

echo "\n=== END TEST ===\n";
?>
