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
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Pastikan tabel dan kolom yang diperlukan tersedia (sekali per sesi agar tidak membebani request AJAX)
if (empty($_SESSION['_ps_schema_checked'])) {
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
        $colOverride = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
        if (!$colOverride || $colOverride->num_rows === 0) {
            $conn->query("ALTER TABLE produk_satuan ADD COLUMN konversi_override DECIMAL(10,3) NULL AFTER barcode");
        }
        $_SESSION['_ps_schema_checked'] = true;
    } catch (Exception $e) {
        // Biarkan lanjut; error akan terlihat saat query utama jika masih gagal
    }
}

if (isset($_GET['produk_id'])) {
    $produk_id = intval($_GET['produk_id']);

    $prodStmt = $conn->prepare("SELECT satuan_default, harga_jual, kode_bar FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $prodStmt->bind_param("iii", $produk_id, $tenantId, $storeId);
    $prodStmt->execute();
    $prodRow = $prodStmt->get_result()->fetch_assoc() ?: [];
    $prodStmt->close();
    $satuan_terkecil = $prodRow['satuan_default'] ?? 'pcs';
    $harga_jual_utama = (float)($prodRow['harga_jual'] ?? 0);
    $barcode_utama = (string)($prodRow['kode_bar'] ?? '');

    $sql = "SELECT ps.id, ps.satuan_id, s.nama_satuan, s.konversi, ps.konversi_override,
                   COALESCE(ps.konversi_override, s.konversi, 1) AS konversi_aktif,
                   ps.harga_jual, ps.barcode, ps.is_default
            FROM produk_satuan ps
            JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
            WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
            ORDER BY ps.is_default DESC, COALESCE(ps.konversi_override, s.konversi, 1) ASC, s.nama_satuan ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        echo "<div class='table-responsive mt-3'>";
        echo "<table class='table table-sm table-bordered mb-0'>";
        echo "<thead><tr><th>Satuan</th><th>Konversi / Isi</th><th>Harga Jual</th><th>Barcode</th><th>Default</th><th>Aksi</th></tr></thead>";
        echo "<tbody>";

        while ($row = $result->fetch_assoc()) {
            $isDefault = !empty($row['is_default']);
            $defaultBadge = $isDefault ? '<span class="badge bg-primary">Default</span>' : '-';

            $konvAktif = (float)($row['konversi_aktif'] ?? 1);
            if ($konvAktif <= 0) $konvAktif = 1.0;
            $konvDisplay = ($konvAktif == floor($konvAktif)) ? (string)intval($konvAktif) : rtrim(rtrim(number_format($konvAktif, 3, '.', ''), '0'), '.');
            $hasOverride = ($row['konversi_override'] !== null && abs((float)$row['konversi_override'] - (float)$row['konversi']) > 0.0001);
            $overrideBadge = $hasOverride ? ' <span class="badge bg-info text-dark" title="Konversi khusus produk ini">Khusus</span>' : '';

            $hargaShow = $isDefault && $harga_jual_utama > 0 ? $harga_jual_utama : (float)$row['harga_jual'];
            $barcodeShow = ($isDefault && $barcode_utama !== '') ? $barcode_utama : ((string)($row['barcode'] ?? ''));

            echo "<tr>";
            echo "<td data-label='Satuan'><strong>" . htmlspecialchars($row['nama_satuan']) . "</strong></td>";
            echo "<td data-label='Konversi / Isi'>" . $konvDisplay . " " . htmlspecialchars($satuan_terkecil) . $overrideBadge . "</td>";
            echo "<td data-label='Harga Jual'>Rp " . number_format($hargaShow, 0, ',', '.') . "</td>";
            echo "<td data-label='Barcode'><code>" . ($barcodeShow !== '' ? htmlspecialchars($barcodeShow) : '-') . "</code></td>";
            echo "<td data-label='Status Default'>" . $defaultBadge . "</td>";
            echo "<td data-label='Aksi'>";
            echo "<div class='btn-group'>";
            if (!$isDefault) {
                echo "<button type='button' class='btn btn-sm btn-warning btn-edit-product-unit'"
                    . " data-ps-id='" . intval($row['id']) . "'"
                    . " data-produk-id='" . intval($produk_id) . "'"
                    . " data-satuan-id='" . intval($row['satuan_id']) . "'"
                    . " data-nama-satuan='" . htmlspecialchars($row['nama_satuan'], ENT_QUOTES, 'UTF-8') . "'"
                    . " data-harga='" . htmlspecialchars((string)$hargaShow, ENT_QUOTES, 'UTF-8') . "'"
                    . " data-konversi='" . htmlspecialchars((string)$konvAktif, ENT_QUOTES, 'UTF-8') . "'"
                    . " data-barcode='" . htmlspecialchars($barcodeShow, ENT_QUOTES, 'UTF-8') . "'"
                    . " title='Edit harga, isi per satuan & barcode'><i class='fas fa-edit'></i></button>";
            }
            echo "<button type='button' class='btn btn-sm btn-outline-primary btn-set-default' data-id='" . intval($row['id']) . "' title='Set Default'><i class='fas fa-star" . ($isDefault ? '' : '-half-alt') . "'></i> Default</button>";
            echo "<button type='button' class='btn btn-sm btn-danger btn-delete-product-unit' data-id='" . intval($row['id']) . "' title='Hapus'><i class='fas fa-trash'></i></button>";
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