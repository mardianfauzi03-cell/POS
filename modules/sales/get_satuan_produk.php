<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

// Ambil satuan yang tersedia untuk produk tertentu
if (isset($_GET['produk_id'])) {
    $produk_id = (int)$_GET['produk_id'];

    $sql = "SELECT ps.id, s.id as satuan_id, s.nama_satuan,
                   COALESCE(ps.konversi_override, s.konversi, 1) AS konversi,
                   ps.harga_jual, ps.is_default
            FROM produk_satuan ps
            JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
            WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ? AND ps.harga_jual > 0
            ORDER BY COALESCE(ps.konversi_override, s.konversi, 1) ASC, s.nama_satuan ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['error' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();

    $satuan = [];
    $defaultSatuan = null;

    while ($row = $result->fetch_assoc()) {
        $unit = [
            'produk_satuan_id' => $row['id'],
            'satuan_id' => $row['satuan_id'],
            'nama_satuan' => $row['nama_satuan'],
            'konversi' => (float)($row['konversi'] ?? 1),
            'harga_jual' => (float)$row['harga_jual'],
            'is_default' => (bool)$row['is_default']
        ];
        $satuan[] = $unit;

        // PRIORITAS DEFAULT:
        // 1. Yang pertama ditemukan (satuan terkecil karena ORDER BY s.konversi ASC)
        // 2. Tapi jika ada yang is_default = 1, kita tetap simpan tapi nanti bisa dioverride jika user mau benar-benar terkecil.
        // Berdasarkan permintaan user: "default pertama ke satuan terkecil".
        // Maka kita set defaultSatuan ke unit pertama yang ditemukan.
        if ($defaultSatuan === null) {
            $defaultSatuan = $unit;
        }
        
        // Opsional: Jika tetap ingin menghargai is_default dari database jika ada, 
        // tapi user minta default TERKECIL, maka kita biarkan $defaultSatuan adalah yang pertama (terkecil).
    }

    // Jika tidak ada satuan terkonfigurasi, gunakan harga dasar produk
    if (empty($satuan)) {
        $produkSql = "SELECT id, harga_jual FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?";
        $produkStmt = $conn->prepare($produkSql);
        if ($produkStmt) {
            $produkStmt->bind_param("iii", $produk_id, $tenantId, $storeId);
            $produkStmt->execute();
            $produkResult = $produkStmt->get_result();

            if ($produkResult->num_rows > 0) {
                $produk = $produkResult->fetch_assoc();
                $satuan[] = [
                    'produk_satuan_id' => 0,
                    'satuan_id' => 0,
                    'nama_satuan' => 'Default (per kg)',
                    'konversi' => 1,
                    'harga_jual' => (float)$produk['harga_jual'],
                    'is_default' => true
                ];
                $defaultSatuan = $satuan[0];
            }
            $produkStmt->close();
        }
    }

    echo json_encode([
        'satuan' => $satuan,
        'default' => $defaultSatuan
    ]);

    $stmt->close();
} else {
    echo json_encode(['error' => 'produk_id not provided']);
}

$conn->close();
?>
