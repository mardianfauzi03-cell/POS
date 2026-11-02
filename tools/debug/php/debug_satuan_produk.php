<?php
require_once 'config/db.php';
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Debug Satuan Produk</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #f5f5f5; }
        h2 { color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .section { background: white; padding: 15px; margin: 10px 0; border-radius: 5px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        table { border-collapse: collapse; width: 100%; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background: #007bff; color: white; }
        .default { background: #d4edda; font-weight: bold; }
        .warning { background: #fff3cd; }
        .error { background: #f8d7da; }
    </style>
</head>
<body>
    <h1>🔍 Debug Satuan Produk</h1>
    
<?php
echo "<div class='section'>";
echo "<h2>=== CEK SATUAN PRODUK BR008 (Beras Medium) ===</h2>\n\n";

// Cek produk BR008
$query = "SELECT p.id, p.nama, p.kode, p.stok, p.harga_beli, p.harga_jual 
          FROM produk p 
          WHERE p.kode = 'BR008'";
$result = $conn->query($query);

if ($result && $result->num_rows > 0) {
    $produk = $result->fetch_assoc();
    echo "<h3>PRODUK:</h3>";
    echo "<table>";
    echo "<tr><th>Field</th><th>Value</th></tr>";
    echo "<tr><td>ID</td><td>" . $produk['id'] . "</td></tr>";
    echo "<tr><td>Nama</td><td>" . $produk['nama'] . "</td></tr>";
    echo "<tr><td>Kode</td><td>" . $produk['kode'] . "</td></tr>";
    echo "<tr><td>Stok</td><td>" . $produk['stok'] . "</td></tr>";
    echo "<tr><td>Harga Beli</td><td>Rp " . number_format($produk['harga_beli'], 0, ',', '.') . "</td></tr>";
    echo "<tr><td>Harga Jual</td><td>Rp " . number_format($produk['harga_jual'], 0, ',', '.') . "</td></tr>";
    echo "</table>";
    
    $produk_id = $produk['id'];
    
    echo "<h3>=== SEMUA SATUAN PRODUK INI ===</h3>";
    $satuan_query = "SELECT ps.id as ps_id, ps.produk_id, ps.satuan_id, 
                     s.nama_satuan, s.konversi, ps.konversi_override,
                     COALESCE(ps.konversi_override, s.konversi) as konversi_aktif,
                     ps.is_default, ps.harga_jual as satuan_harga
                     FROM produk_satuan ps 
                     JOIN satuan s ON ps.satuan_id = s.id 
                     WHERE ps.produk_id = ?
                     ORDER BY ps.is_default DESC, COALESCE(ps.konversi_override, s.konversi) DESC";
    $stmt = $conn->prepare($satuan_query);
    $stmt->bind_param("i", $produk_id);
    $stmt->execute();
    $satuan_result = $stmt->get_result();
    
    echo "<table>";
    echo "<tr><th>PS_ID</th><th>Nama Satuan</th><th>Konversi Master</th><th>Override</th><th>Konversi Aktif</th><th>Is Default</th><th>Harga Jual</th></tr>";
    while ($row = $satuan_result->fetch_assoc()) {
        $class = $row['is_default'] ? 'default' : '';
        echo "<tr class='$class'>";
        echo "<td>" . $row['ps_id'] . "</td>";
        echo "<td><strong>" . $row['nama_satuan'] . "</strong></td>";
        echo "<td>" . $row['konversi'] . "</td>";
        echo "<td>" . ($row['konversi_override'] ?? 'NULL') . "</td>";
        echo "<td>" . $row['konversi_aktif'] . "</td>";
        echo "<td>" . ($row['is_default'] ? 'YES ⭐' : 'NO') . "</td>";
        echo "<td>Rp " . number_format($row['satuan_harga'], 0, ',', '.') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<h3>=== QUERY YANG DIGUNAKAN API get_produk_detail.php ===</h3>";
    echo "<p><code>SELECT s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) as konversi_aktif<br>
    FROM produk_satuan ps JOIN satuan s ON ps.satuan_id = s.id<br>
    WHERE ps.produk_id = $produk_id<br>
    ORDER BY ps.is_default DESC, COALESCE(ps.konversi_override, s.konversi) DESC, s.nama_satuan ASC<br>
    LIMIT 1</code></p>";
    
    $api_query = "SELECT s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) as konversi_aktif
                  FROM produk_satuan ps 
                  JOIN satuan s ON ps.satuan_id = s.id 
                  WHERE ps.produk_id = ?
                  ORDER BY ps.is_default DESC, COALESCE(ps.konversi_override, s.konversi) DESC, s.nama_satuan ASC
                  LIMIT 1";
    $api_stmt = $conn->prepare($api_query);
    $api_stmt->bind_param("i", $produk_id);
    $api_stmt->execute();
    $api_result = $api_stmt->get_result();
    
    if ($api_row = $api_result->fetch_assoc()) {
        echo "<table>";
        echo "<tr><th>Field</th><th>Value</th></tr>";
        echo "<tr class='default'><td><strong>Satuan yang dikembalikan API</strong></td><td><strong>" . $api_row['nama_satuan'] . "</strong></td></tr>";
        echo "<tr><td>Konversi</td><td>" . $api_row['konversi_aktif'] . "</td></tr>";
        echo "</table>";
    } else {
        echo "<p class='error'>❌ Tidak ada hasil dari API!</p>";
    }
    echo "</div>";
    
} else {
    echo "<p class='error'>❌ Produk BR008 tidak ditemukan!</p>";
    echo "</div>";
}

echo "<div class='section'>";
echo "<h2>=== CEK SEMUA PRODUK BERAS ===</h2>";
$all_query = "SELECT p.id, p.kode, p.nama, 
              s.nama_satuan, ps.is_default, COALESCE(ps.konversi_override, s.konversi) as konversi
              FROM produk p
              LEFT JOIN produk_satuan ps ON ps.produk_id = p.id AND ps.is_default = 1
              LEFT JOIN satuan s ON s.id = ps.satuan_id
              WHERE p.kode LIKE 'BR%'
              ORDER BY p.kode";
$all_result = $conn->query($all_query);

echo "<table>";
echo "<tr><th>Kode</th><th>Nama Produk</th><th>Satuan Default</th><th>Konversi</th></tr>";
while ($row = $all_result->fetch_assoc()) {
    $class = empty($row['nama_satuan']) ? 'warning' : '';
    echo "<tr class='$class'>";
    echo "<td><strong>" . $row['kode'] . "</strong></td>";
    echo "<td>" . $row['nama'] . "</td>";
    echo "<td>" . ($row['nama_satuan'] ?? '<span style="color:red;">⚠️ TIDAK ADA</span>') . "</td>";
    echo "<td>" . ($row['konversi'] ?? 'N/A') . "</td>";
    echo "</tr>";
}
echo "</table>";
echo "</div>";

$conn->close();
?>
</body>
</html>
