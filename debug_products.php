<?php
require_once 'db.php';

echo "<h2>Debug: Daftar Produk</h2>";
echo "<style>
body { font-family: Arial; padding: 20px; }
table { border-collapse: collapse; width: 100%; margin: 20px 0; }
th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
th { background: #4CAF50; color: white; }
tr:hover { background: #f5f5f5; }
.btn { padding: 5px 10px; margin: 2px; cursor: pointer; text-decoration: none; color: white; border-radius: 3px; display: inline-block; }
.btn-edit { background: #17a2b8; }
.btn-delete { background: #dc3545; }
</style>";

$sql = "SELECT id, kode, kode_bar, nama, harga_beli, harga_jual, stok FROM produk ORDER BY id DESC";
$result = $conn->query($sql);

if ($result === false) {
    echo "<p style='color:red;'>Error: " . $conn->error . "</p>";
} else {
    echo "<p><strong>Total produk: " . $result->num_rows . "</strong></p>";
    
    if ($result->num_rows > 0) {
        echo "<table>";
        echo "<tr><th>ID</th><th>Kode</th><th>Barcode</th><th>Nama</th><th>Harga Beli</th><th>Harga Jual</th><th>Stok</th><th>Aksi</th></tr>";
        
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['kode']) . "</td>";
            echo "<td>" . htmlspecialchars($row['kode_bar'] ?? '-') . "</td>";
            echo "<td>" . htmlspecialchars($row['nama']) . "</td>";
            echo "<td>Rp " . number_format($row['harga_beli'], 0, ',', '.') . "</td>";
            echo "<td>Rp " . number_format($row['harga_jual'], 0, ',', '.') . "</td>";
            echo "<td>" . $row['stok'] . "</td>";
            echo "<td>";
            echo "<a href='modules/products/delete_product.php?id=" . $row['id'] . "' class='btn btn-delete' onclick='return confirm(\"Hapus produk?\")'>Hapus</a>";
            echo "</td>";
            echo "</tr>";
        }
        
        echo "</table>";
    } else {
        echo "<p>Tidak ada data produk.</p>";
    }
}

echo "<hr>";
echo "<h3>Test Links:</h3>";
echo "<ul>";
echo "<li><a href='modules/products/products.php'>Halaman Produk Asli</a></li>";
echo "<li><a href='test_fungsi_produk.html'>Halaman Test</a></li>";
echo "</ul>";
?>
