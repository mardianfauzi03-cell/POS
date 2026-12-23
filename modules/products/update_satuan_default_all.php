<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit('Unauthorized');
}
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Ensure satuan_default column exists
$col_check = $conn->query("SHOW COLUMNS FROM produk LIKE 'satuan_default'");
if (!$col_check || $col_check->num_rows === 0) {
    $conn->query("ALTER TABLE produk ADD COLUMN satuan_default VARCHAR(50) DEFAULT 'pcs'");
    echo "✓ Kolom satuan_default berhasil ditambahkan<br>";
}

// Get all products for active store
$result = $conn->query("SELECT id, kode, nama, satuan_default FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY id");

$updated = 0;
$skipped = 0;
$errors = [];

echo "<h3>Update Satuan Default untuk Semua Produk</h3>";
echo "<table border='1' cellpadding='5' style='border-collapse: collapse; font-family: Arial; font-size: 12px;'>";
echo "<tr><th>ID</th><th>Kode</th><th>Nama Produk</th><th>Satuan Lama</th><th>Satuan Baru</th><th>Status</th></tr>";

while ($product = $result->fetch_assoc()) {
    $produk_id = $product['id'];
    $current_satuan = $product['satuan_default'];
    $new_satuan = null;
    
    // Cari satuan terkecil dari produk_satuan (konversi = 1 atau yang paling kecil)
    $satuan_query = "SELECT s.nama_satuan, COALESCE(ps.konversi_override, s.konversi, 1) AS konversi_aktif 
                     FROM produk_satuan ps 
                     JOIN satuan s ON ps.satuan_id = s.id 
                     WHERE ps.produk_id = ? 
                     ORDER BY COALESCE(ps.konversi_override, s.konversi, 1) ASC, ps.is_default DESC 
                     LIMIT 1";
    
    $stmt = $conn->prepare($satuan_query);
    $stmt->bind_param("i", $produk_id);
    $stmt->execute();
    $satuan_result = $stmt->get_result();
    
    if ($satuan_result->num_rows > 0) {
        $satuan_row = $satuan_result->fetch_assoc();
        $new_satuan = $satuan_row['nama_satuan'];
    } else {
        // Jika tidak ada di produk_satuan, gunakan default 'pcs'
        $new_satuan = !empty($current_satuan) ? $current_satuan : 'pcs';
    }
    $stmt->close();
    
    // Update jika berbeda atau kosong
    if ($current_satuan != $new_satuan || empty($current_satuan)) {
        $update_stmt = $conn->prepare("UPDATE produk SET satuan_default = ? WHERE id = ?");
        $update_stmt->bind_param("si", $new_satuan, $produk_id);
        
        if ($update_stmt->execute()) {
            echo "<tr>";
            echo "<td>" . $produk_id . "</td>";
            echo "<td>" . htmlspecialchars($product['kode']) . "</td>";
            echo "<td>" . htmlspecialchars($product['nama']) . "</td>";
            echo "<td>" . htmlspecialchars($current_satuan ?: '-') . "</td>";
            echo "<td><strong>" . htmlspecialchars($new_satuan) . "</strong></td>";
            echo "<td style='color: green;'>✓ Updated</td>";
            echo "</tr>";
            $updated++;
        } else {
            $errors[] = "Produk ID $produk_id: " . $update_stmt->error;
            echo "<tr>";
            echo "<td>" . $produk_id . "</td>";
            echo "<td>" . htmlspecialchars($product['kode']) . "</td>";
            echo "<td>" . htmlspecialchars($product['nama']) . "</td>";
            echo "<td>" . htmlspecialchars($current_satuan ?: '-') . "</td>";
            echo "<td>" . htmlspecialchars($new_satuan) . "</td>";
            echo "<td style='color: red;'>✗ Error</td>";
            echo "</tr>";
        }
        $update_stmt->close();
    } else {
        $skipped++;
    }
}

echo "</table>";
echo "<br>";
echo "<h4>Ringkasan:</h4>";
echo "<ul>";
echo "<li><strong>Total Produk:</strong> " . ($updated + $skipped) . "</li>";
echo "<li style='color: green;'><strong>Berhasil Diupdate:</strong> " . $updated . "</li>";
echo "<li style='color: gray;'><strong>Dilewati (sudah benar):</strong> " . $skipped . "</li>";
echo "<li style='color: red;'><strong>Error:</strong> " . count($errors) . "</li>";
echo "</ul>";

if (count($errors) > 0) {
    echo "<h4 style='color: red;'>Error Detail:</h4><ul>";
    foreach ($errors as $error) {
        echo "<li>" . htmlspecialchars($error) . "</li>";
    }
    echo "</ul>";
}

echo "<br><a href='products.php' style='padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px;'>← Kembali ke Produk</a>";

$conn->close();
?>
