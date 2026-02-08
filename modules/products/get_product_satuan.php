<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

if (isset($_GET['produk_id'])) {
    $produk_id = intval($_GET['produk_id']);
    
    // Get product data including harga_jual dan kode_bar
    $product_sql = "SELECT satuan_default, harga_jual, kode_bar FROM produk WHERE id = ?";
    $product_stmt = $conn->prepare($product_sql);
    $product_stmt->bind_param("i", $produk_id);
    $product_stmt->execute();
    $product_result = $product_stmt->get_result();
    $product = $product_result->fetch_assoc();
    $satuan_terkecil = $product['satuan_default'] ?? 'pcs';
    $harga_jual_utama = $product['harga_jual'] ?? 0; // Get current main price
    $barcode_utama = $product['kode_bar'] ?? ''; // Get barcode produk utama
    $product_stmt->close();
    
    $sql = "SELECT ps.*, s.id as satuan_id, s.nama_satuan, s.konversi
            FROM produk_satuan ps 
            JOIN satuan s ON ps.satuan_id = s.id 
            WHERE ps.produk_id = ? 
            ORDER BY ps.is_default DESC, s.nama_satuan";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $produk_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    $max_konversi = 0;
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
        $konv = isset($row['konversi']) ? (float)$row['konversi'] : 0;
        if ($konv > $max_konversi) {
            $max_konversi = $konv;
        }
    }
    
    if (count($rows) > 0) {
        foreach ($rows as $row) {
            echo "<tr>";
            echo "<td><strong>" . htmlspecialchars($row['nama_satuan']) . "</strong></td>";
            echo "<td>" . intval($row['konversi']) . " " . htmlspecialchars($satuan_terkecil) . "</td>";
            echo "<td>";
            if (!empty($row['is_default'])) {
                // For default unit, ALWAYS display current product harga_jual, not the stored value
                echo "<input type='number' class='form-control form-control-sm' style='max-width:120px;' value='" . intval($harga_jual_utama) . "' readonly>";
            } else {
                // For non-default units: show price only
                $hargaDisplay = number_format($row['harga_jual'], 0, ',', '.');
                echo "Rp " . $hargaDisplay;
            }
            echo "</td>";
            echo "<td><code>" . ((!empty($row['is_default']) && $barcode_utama) ? htmlspecialchars($barcode_utama) : (($row['barcode']) ? htmlspecialchars($row['barcode']) : '-')) . "</code></td>";
            echo "<td class='text-center'>";
            if (!empty($row['is_default'])) {
                echo "<span class='badge bg-success'>✓ Default</span>";
            } else {
                echo "<button type='button' class='btn btn-sm btn-outline-secondary' onclick='setDefaultSatuanEditKP(" . $row['id'] . ", " . $produk_id . ")'>Set Default</button>";
            }
            echo "</td>";
            echo "<td class='text-center'>";
            if (empty($row['is_default'])) {
                echo "<button type='button' class='btn btn-sm btn-warning me-1' onclick='editHargaSatuanModal(" . $row['id'] . ", " . $produk_id . ", " . $row['satuan_id'] . ", " . $row['harga_jual'] . ")' title='Edit harga & barcode'><i class='fas fa-edit'></i></button>";
            }
            echo "<button type='button' class='btn btn-sm btn-danger' onclick='hapusSatuanEditKP(" . $row['id'] . ", " . $produk_id . ")'><i class='fas fa-trash'></i></button>";
            echo "</td>";
            echo "</tr>";
        }
    } else {
        echo "<tr><td colspan='6' class='text-center text-muted'><em>Belum ada satuan konversi. Satuan terkecil: " . htmlspecialchars($satuan_terkecil) . "</em></td></tr>";
    }
    
    $stmt->close();
}

$conn->close();
?>
