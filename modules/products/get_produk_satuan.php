<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo "<div class='alert alert-danger'>Unauthorized</div>";
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
enforceMenuAccess($conn, 'products');

// Pastikan tabel dan kolom yang diperlukan tersedia agar query tidak gagal
try {
    $conn->query("CREATE TABLE IF NOT EXISTS produk_satuan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        produk_id INT NOT NULL,
        satuan_id INT NOT NULL,
        harga_jual DECIMAL(10,2) NOT NULL DEFAULT 0,
        is_default BOOLEAN DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
        FOREIGN KEY (satuan_id) REFERENCES satuan(id) ON DELETE CASCADE,
        UNIQUE KEY unique_produk_satuan (produk_id, satuan_id)
    )");

    $colHarga = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'harga_jual'");
    if (!$colHarga || $colHarga->num_rows === 0) {
        $conn->query("ALTER TABLE produk_satuan ADD COLUMN harga_jual DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER satuan_id");
    }

    $colDefault = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'is_default'");
    if (!$colDefault || $colDefault->num_rows === 0) {
        $conn->query("ALTER TABLE produk_satuan ADD COLUMN is_default BOOLEAN DEFAULT FALSE AFTER harga_jual");
    }
} catch (Exception $e) {
    // Biarkan lanjut; error akan terlihat saat query utama jika masih gagal
}

if (isset($_GET['produk_id'])) {
    $produk_id = $_GET['produk_id'];

    $sql = "SELECT ps.id, s.nama_satuan, s.konversi, ps.harga_jual, ps.is_default
            FROM produk_satuan ps
            JOIN satuan s ON ps.satuan_id = s.id
            WHERE ps.produk_id = ?
            ORDER BY s.nama_satuan";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $produk_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        echo "<div class='table-responsive mt-3'>";
        echo "<table class='table table-sm table-bordered mb-0'>";
        echo "<thead><tr><th>Satuan</th><th>Berat (kg)</th><th>Harga Jual</th><th>Default</th><th>Aksi</th></tr></thead>";
        echo "<tbody>";
        
        while ($row = $result->fetch_assoc()) {
            $defaultBadge = $row['is_default'] ? '<span class="badge bg-primary">Default</span>' : '';
            
            // Format berat: hapus trailing zeros
            $berat = (float)$row['konversi'];
            $beratDisplay = ($berat == floor($berat)) ? (string)intval($berat) : rtrim(rtrim(number_format($berat, 3, '.', ''), '0'), '.');
            
            echo "<tr>";
            echo "<td data-label='Satuan'><strong>" . htmlspecialchars($row['nama_satuan']) . "</strong></td>";
            echo "<td data-label='Konversi / Berat'>" . $beratDisplay . "</td>";
            echo "<td data-label='Harga Jual'>Rp " . number_format($row['harga_jual'], 0, ',', '.') . "</td>";
            echo "<td data-label='Status Default'>" . ($defaultBadge ?: '-') . "</td>";
            echo "<td data-label='Aksi'>";
            echo "<div class='btn-group'>";
            echo "<button class='btn btn-sm btn-outline-primary btn-set-default' data-id='" . intval($row['id']) . "' title='Set Default'><i class='fas fa-star" . ($row['is_default'] ? '' : '-half-alt') . "'></i> Default</button>";
            echo "<button class='btn btn-sm btn-danger btn-delete-product-unit' data-id='" . intval($row['id']) . "' title='Hapus'><i class='fas fa-trash'></i></button>";
            echo "</div>";
            echo "</td>";
            echo "</tr>";
        }
        echo "</tbody></table></div>";
    } else {
        echo "<p class='text-muted mt-3'>Belum ada satuan yang dikonfigurasi untuk produk ini.</p>";
    }

    $stmt->close();
}

$conn->close();
?>