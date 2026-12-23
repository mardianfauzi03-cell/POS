<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized'
    ]);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

function has_column(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result && $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

try {
    $hasProdukBarcode = has_column($conn, 'produk', 'kode_bar');
    $hasProdukSatuanBarcode = has_column($conn, 'produk_satuan', 'barcode');

    if (!$hasProdukBarcode) {
        throw new RuntimeException('Kolom barcode produk tidak ditemukan.');
    }

    $maxLoop = 1000;
    while ($maxLoop-- > 0) {
        // Format barcode Code 39 compatible dengan panjang tetap 12 karakter:
        // - hanya huruf besar A-Z dan angka 0-9
        // - tanpa karakter start/stop '*' di value
        // - format: BR + 6digit (YYMMDD) + 4digit (random)
        // Contoh: BR260225XXXX (selalu 12 karakter)
        $datePart = date('ymd');  // YYMMDD (6 digit)
        $randomPart = str_pad(random_int(0, 9999), 4, '0', STR_PAD_LEFT);  // 4 digit random
        $candidate = 'BR' . $datePart . $randomPart;  // BR + 10 digit = 12 karakter total
        $candidate = strtoupper($candidate);

        $used = false;

        $checkProduk = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ? AND kode_bar = ? LIMIT 1");
        if (!$checkProduk) {
            throw new RuntimeException('Gagal memeriksa barcode di tabel produk.');
        }
        $checkProduk->bind_param('iis', $tenantId, $storeId, $candidate);
        $checkProduk->execute();
        $resProduk = $checkProduk->get_result();
        if ($resProduk && $resProduk->num_rows > 0) {
            $used = true;
        }
        $checkProduk->close();

        if (!$used && $hasProdukSatuanBarcode) {
            $checkSatuan = $conn->prepare("SELECT id FROM produk_satuan WHERE barcode = ? LIMIT 1");
            if ($checkSatuan) {
                $checkSatuan->bind_param('s', $candidate);
                $checkSatuan->execute();
                $resSatuan = $checkSatuan->get_result();
                if ($resSatuan && $resSatuan->num_rows > 0) {
                    $used = true;
                }
                $checkSatuan->close();
            }
        }

        if (!$used) {
            echo json_encode([
                'success' => true,
                'barcode' => $candidate
            ]);
            exit;
        }
    }

    throw new RuntimeException('Gagal menemukan barcode unik.');
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
