<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

if (isset($_GET['produk_id'])) {
    // Pastikan kolom konversi_override ada
    $check_col = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
    if ($check_col && $check_col->num_rows == 0) {
        $conn->query("ALTER TABLE produk_satuan ADD COLUMN konversi_override DECIMAL(10,3) NULL AFTER barcode");
    }
    
    $produk_id = intval($_GET['produk_id']);
    
    // Get product data including harga_jual dan kode_bar
    $product_sql = "SELECT satuan_default, harga_jual, kode_bar FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $product_stmt = $conn->prepare($product_sql);
    $product_stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
    $product_stmt->execute();
    $product_result = $product_stmt->get_result();
    $product = $product_result->fetch_assoc();
    $satuan_terkecil = $product['satuan_default'] ?? 'pcs';
    $harga_jual_utama = $product['harga_jual'] ?? 0; // Get current main price
    $barcode_utama = $product['kode_bar'] ?? ''; // Get barcode produk utama
    $product_stmt->close();
    
    $sql = "SELECT ps.*, s.id as satuan_id, s.nama_satuan, s.konversi, COALESCE(ps.konversi_override, s.konversi) as konversi_aktif
            FROM produk_satuan ps 
            JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
            WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
            ORDER BY ps.is_default DESC, s.nama_satuan";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    $max_konversi = 0;
    while ($row = $result->fetch_assoc()) {
        // Debug log
        error_log("Satuan row: " . json_encode([
            'id' => $row['id'],
            'nama_satuan' => $row['nama_satuan'],
            'konversi' => $row['konversi'],
            'konversi_override' => $row['konversi_override'] ?? 'NULL',
            'konversi_aktif' => $row['konversi_aktif']
        ]));
        $rows[] = $row;
        $konv = isset($row['konversi']) ? (float)$row['konversi'] : 0;
        if ($konv > $max_konversi) {
            $max_konversi = $konv;
        }
    }
    
    if (count($rows) > 0) {
        foreach ($rows as $row) {
            $debug_info = "id={$row['id']}, satuan={$row['nama_satuan']}, konversi={$row['konversi']}, override=" . ($row['konversi_override'] ?? 'NULL') . ", aktif={$row['konversi_aktif']}";
            error_log("Display row: $debug_info");
            echo "<!-- DEBUG: $debug_info -->";
            echo "<tr>";
            echo "<td><strong>" . htmlspecialchars($row['nama_satuan']) . "</strong></td>";
            // Format konversi aktif - support decimal, remove trailing zeros
            $konversi_display = rtrim(rtrim(number_format($row['konversi_aktif'], 3, '.', ''), '0'), '.');
            echo "<td>" . $konversi_display . " " . htmlspecialchars($satuan_terkecil) . "</td>";
            echo "<td>";
            if (!empty($row['is_default'])) {
                // For default unit, display current product harga_jual
                echo "Rp " . number_format($harga_jual_utama, 0, ',', '.');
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
                echo "<button type='button' class='btn btn-sm btn-warning me-1' onclick='editHargaSatuanModal(" . $row['id'] . ", " . $produk_id . ", " . $row['satuan_id'] . ", " . $row['harga_jual'] . ", " . $row['konversi_aktif'] . ", \"" . htmlspecialchars($row['nama_satuan']) . "\")' title='Edit harga, barcode & isi per unit'><i class='fas fa-edit'></i></button>";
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
