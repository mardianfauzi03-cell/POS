<?php
/**
 * Script untuk menambahkan kolom biaya_sopir, biaya_kuli, dan dp
 * ke tabel pembelian dan po_barang
 */

require_once 'config/db.php';

echo "<h2>Menambahkan Kolom Biaya ke Database</h2>";

// Array untuk menyimpan hasil
$results = [];

// 1. Tambahkan kolom ke tabel pembelian
$tables = [
    'pembelian' => [
        'biaya_sopir' => "ALTER TABLE pembelian ADD COLUMN biaya_sopir DECIMAL(15,2) DEFAULT 0 AFTER notes",
        'biaya_kuli' => "ALTER TABLE pembelian ADD COLUMN biaya_kuli DECIMAL(15,2) DEFAULT 0 AFTER biaya_sopir",
        'dp' => "ALTER TABLE pembelian ADD COLUMN dp DECIMAL(15,2) DEFAULT 0 AFTER biaya_kuli"
    ],
    'po_barang' => [
        'biaya_sopir' => "ALTER TABLE po_barang ADD COLUMN biaya_sopir DECIMAL(15,2) DEFAULT 0 AFTER keterangan",
        'biaya_kuli' => "ALTER TABLE po_barang ADD COLUMN biaya_kuli DECIMAL(15,2) DEFAULT 0 AFTER biaya_sopir",
        'dp' => "ALTER TABLE po_barang ADD COLUMN dp DECIMAL(15,2) DEFAULT 0 AFTER biaya_kuli"
    ]
];

foreach ($tables as $table => $columns) {
    echo "<h3>Tabel: $table</h3>";
    
    foreach ($columns as $column => $sql) {
        // Cek apakah kolom sudah ada
        $check_query = "SHOW COLUMNS FROM $table LIKE '$column'";
        $result = $conn->query($check_query);
        
        if ($result && $result->num_rows > 0) {
            echo "<p style='color: orange;'>✓ Kolom '$column' sudah ada di tabel '$table'</p>";
            $results[] = ['table' => $table, 'column' => $column, 'status' => 'exists'];
        } else {
            // Kolom belum ada, tambahkan
            if ($conn->query($sql)) {
                echo "<p style='color: green;'><strong>✓ Berhasil menambahkan kolom '$column' ke tabel '$table'</strong></p>";
                $results[] = ['table' => $table, 'column' => $column, 'status' => 'added'];
            } else {
                echo "<p style='color: red;'>✗ Gagal menambahkan kolom '$column' ke tabel '$table': " . $conn->error . "</p>";
                $results[] = ['table' => $table, 'column' => $column, 'status' => 'error', 'message' => $conn->error];
            }
        }
    }
}

echo "<hr>";
echo "<h3>Ringkasan:</h3>";
echo "<ul>";
foreach ($results as $result) {
    $status_text = $result['status'] == 'added' ? '✓ DITAMBAHKAN' : ($result['status'] == 'exists' ? '✓ SUDAH ADA' : '✗ ERROR');
    $color = $result['status'] == 'added' ? 'green' : ($result['status'] == 'exists' ? 'orange' : 'red');
    echo "<li style='color: $color;'><strong>{$result['table']}.{$result['column']}</strong>: $status_text</li>";
}
echo "</ul>";

echo "<hr>";
echo "<p><strong>Selesai!</strong> Silakan cek tabel database Anda.</p>";
echo "<p><a href='modules/purchases/purchases.php'>← Kembali ke Pembelian</a> | <a href='po_barang.php'>← Kembali ke PO Barang</a></p>";

$conn->close();
?>
