<?php
include 'db.php';

echo "<h2>Menambahkan Kolom Barcode ke Tabel Produk</h2>";

// Cek apakah kolom barcode sudah ada
$check = $conn->query("SHOW COLUMNS FROM produk LIKE 'barcode'");
if ($check && $check->num_rows > 0) {
    echo "<p style='color: orange;'>✓ Kolom barcode sudah ada di tabel produk</p>";
} else {
    // Tambahkan kolom barcode
    $sql = "ALTER TABLE produk ADD COLUMN barcode VARCHAR(100) UNIQUE AFTER kode";
    if ($conn->query($sql) === TRUE) {
        echo "<p style='color: green;'>✓ Kolom barcode berhasil ditambahkan ke tabel produk</p>";
    } else {
        echo "<p style='color: red;'>✗ Error: " . $conn->error . "</p>";
    }
}

echo "<br><a href='products.php' class='btn btn-primary'>Kembali ke Halaman Produk</a>";
echo "<style>.btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin-top: 10px; }</style>";
?>
