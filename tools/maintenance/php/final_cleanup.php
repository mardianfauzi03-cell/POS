<?php
include 'db.php';

echo "=== FINAL CLEANUP OF REMAINING DUPLICATE COLUMNS ===\n\n";

// Drop remaining English timestamp columns that duplicate Indonesian ones
$cleanup_statements = [
    "ALTER TABLE pengguna DROP COLUMN created_at;",
    "ALTER TABLE pengguna DROP COLUMN updated_at;",
    "ALTER TABLE kategori DROP COLUMN nama_kategori;", // Keep 'nama' as it's the standard Indonesian column name
    "ALTER TABLE kategori DROP COLUMN status;", // Keep 'is_active' as it's more standard
    "ALTER TABLE satuan DROP COLUMN konversi;", // Keep 'berat_kg' as it's more descriptive
    "ALTER TABLE produk_satuan DROP COLUMN barcode;", // Keep existing barcode logic in produk table
    "ALTER TABLE penyesuaian_stok CHANGE COLUMN product_id produk_id INT DEFAULT NULL;",
    "ALTER TABLE penyesuaian_stok CHANGE COLUMN quantity jumlah INT NOT NULL;",
    "ALTER TABLE penyesuaian_stok CHANGE COLUMN user_id pengguna_id INT DEFAULT NULL;",
    "ALTER TABLE penyesuaian_stok CHANGE COLUMN adjustment_date tanggal_penyesuaian TIMESTAMP DEFAULT CURRENT_TIMESTAMP;",
    "ALTER TABLE pengeluaran CHANGE COLUMN expense_number nomor_pengeluaran VARCHAR(20) DEFAULT NULL;",
    "ALTER TABLE pengeluaran CHANGE COLUMN category kategori VARCHAR(100) DEFAULT NULL;",
    "ALTER TABLE pengeluaran CHANGE COLUMN amount jumlah DECIMAL(10,2) NOT NULL;",
    "ALTER TABLE pengeluaran CHANGE COLUMN payment_method metode_pembayaran ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash';",
    "ALTER TABLE pengeluaran CHANGE COLUMN expense_date tanggal_pengeluaran DATE DEFAULT NULL;",
    "ALTER TABLE pengeluaran CHANGE COLUMN user_id pengguna_id INT DEFAULT NULL;",
    "ALTER TABLE log_aktivitas CHANGE COLUMN user_id pengguna_id INT DEFAULT NULL;",
    "ALTER TABLE pelanggan DROP COLUMN email;" // Keep 'surel' as it's the Indonesian term used in the codebase
];

echo "Executing cleanup statements:\n\n";

foreach ($cleanup_statements as $stmt) {
    echo "Executing: $stmt\n";
    if ($conn->query($stmt) === TRUE) {
        echo "✓ Success\n";
    } else {
        echo "✗ Error: " . $conn->error . "\n";
    }
    echo "\n";
}

echo "=== FINAL DATABASE STRUCTURE ===\n\n";

$tables = [
    'pengguna',
    'produk',
    'penjualan',
    'pemasok',
    'pembelian',
    'pelanggan',
    'piutang',
    'pembayaran_piutang',
    'penyesuaian_stok',
    'pengeluaran',
    'log_aktivitas',
    'pengaturan',
    'kategori',
    'satuan',
    'produk_satuan',
    'transaksi_detail'
];

foreach ($tables as $table) {
    echo "Table: $table\n";

    $result = $conn->query("DESCRIBE $table");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            echo "  {$row['Field']} - {$row['Type']}\n";
        }
    }
    echo "\n";
}

$conn->close();
?>