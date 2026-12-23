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

echo "<h3>Memastikan Semua Produk Punya Satuan Terkecil di produk_satuan</h3>";
echo "<table border='1' cellpadding='5' style='border-collapse: collapse; font-family: Arial; font-size: 12px;'>";
echo "<tr><th>ID</th><th>Kode</th><th>Nama Produk</th><th>Satuan Default</th><th>Status</th></tr>";

// Get all products for active store
$result = $conn->query("SELECT id, kode, nama, harga_jual, satuan_default, kode_bar FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY id");

$created = 0;
$skipped = 0;
$errors = [];

while ($product = $result->fetch_assoc()) {
    $produk_id = $product['id'];
    $satuan_default = $product['satuan_default'] ?? 'pcs';
    $harga_jual = $product['harga_jual'];
    $kode_bar = $product['kode_bar'] ?? '';
    
    // Check if product already has satuan in produk_satuan
    $check_query = "SELECT COUNT(*) as count FROM produk_satuan WHERE produk_id = ?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("i", $produk_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $count = $check_result->fetch_assoc()['count'];
    $check_stmt->close();
    
    if ($count == 0) {
        // No satuan exists, create base unit
        // First, get or create satuan_id for satuan_default
        $satuan_id = null;
        
        $find_satuan = $conn->prepare("SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?) AND is_active = 1");
        $find_satuan->bind_param("iis", $tenantId, $storeId, $satuan_default);
        $find_satuan->execute();
        $satuan_result = $find_satuan->get_result();
        
        if ($satuan_result->num_rows > 0) {
            $satuan_id = $satuan_result->fetch_assoc()['id'];
        } else {
            // Create new satuan
            $create_satuan = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, 1, 1)");
            $create_satuan->bind_param("iis", $tenantId, $storeId, $satuan_default);
            if ($create_satuan->execute()) {
                $satuan_id = $create_satuan->insert_id;
            }
            $create_satuan->close();
        }
        $find_satuan->close();
        
        if ($satuan_id) {
            // Insert into produk_satuan as default
            $base_konv = 1.0;
            $insert_ps = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override) VALUES (?, ?, ?, ?, ?, 1, ?, ?)");
            $insert_ps->bind_param("iiiidsd", $tenantId, $storeId, $produk_id, $satuan_id, $harga_jual, $kode_bar, $base_konv);
            
            if ($insert_ps->execute()) {
                echo "<tr>";
                echo "<td>" . $produk_id . "</td>";
                echo "<td>" . htmlspecialchars($product['kode']) . "</td>";
                echo "<td>" . htmlspecialchars($product['nama']) . "</td>";
                echo "<td><strong>" . htmlspecialchars($satuan_default) . "</strong></td>";
                echo "<td style='color: green;'>✓ Base unit created</td>";
                echo "</tr>";
                $created++;
            } else {
                $errors[] = "Produk ID $produk_id: " . $insert_ps->error;
                echo "<tr>";
                echo "<td>" . $produk_id . "</td>";
                echo "<td>" . htmlspecialchars($product['kode']) . "</td>";
                echo "<td>" . htmlspecialchars($product['nama']) . "</td>";
                echo "<td>" . htmlspecialchars($satuan_default) . "</td>";
                echo "<td style='color: red;'>✗ Error: " . htmlspecialchars($insert_ps->error) . "</td>";
                echo "</tr>";
            }
            $insert_ps->close();
        } else {
            $errors[] = "Produk ID $produk_id: Gagal membuat/menemukan satuan";
            echo "<tr>";
            echo "<td>" . $produk_id . "</td>";
            echo "<td>" . htmlspecialchars($product['kode']) . "</td>";
            echo "<td>" . htmlspecialchars($product['nama']) . "</td>";
            echo "<td>" . htmlspecialchars($satuan_default) . "</td>";
            echo "<td style='color: red;'>✗ Gagal create satuan</td>";
            echo "</tr>";
        }
    } else {
        $skipped++;
    }
}

echo "</table>";
echo "<br>";
echo "<h4>Ringkasan:</h4>";
echo "<ul>";
echo "<li><strong>Total Produk:</strong> " . ($created + $skipped) . "</li>";
echo "<li style='color: green;'><strong>Base Unit Created:</strong> " . $created . "</li>";
echo "<li style='color: gray;'><strong>Dilewati (sudah ada satuan):</strong> " . $skipped . "</li>";
echo "<li style='color: red;'><strong>Error:</strong> " . count($errors) . "</li>";
echo "</ul>";

if (count($errors) > 0) {
    echo "<h4 style='color: red;'>Error Detail:</h4><ul>";
    foreach ($errors as $error) {
        echo "<li>" . htmlspecialchars($error) . "</li>";
    }
    echo "</ul>";
}

echo "<br><p><strong>Selesai!</strong> Sekarang semua produk punya satuan terkecil di tabel produk_satuan.</p>";
echo "<p>Satuan terkecil akan muncul di dropdown transaksi penjualan bersama satuan konversi lainnya.</p>";
echo "<br><a href='products.php' style='padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px;'>← Kembali ke Produk</a>";

$conn->close();
?>
