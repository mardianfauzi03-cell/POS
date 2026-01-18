<?php
session_start();
require_once dirname(__DIR__, 2) . '/db.php';

// Pastikan kolom gunakan_berat ada di tabel pengaturan
try {
    $colCheck = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'gunakan_berat'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN gunakan_berat TINYINT(1) DEFAULT 0 AFTER footer_struk");
    }
    $colCheck2 = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'mode_pembulatan'");
    if (!$colCheck2 || $colCheck2->num_rows === 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN mode_pembulatan VARCHAR(20) DEFAULT 'none' AFTER gunakan_berat");
    }
} catch (Exception $e) {
    // silently ignore
}

// Cek apakah perhitungan berat dan mode pembulatan diaktifkan
$useWeight = false;
$modePembulatan = 'none';
$weightSetting = $conn->query("SELECT gunakan_berat, mode_pembulatan FROM pengaturan WHERE id = 1 LIMIT 1");
if ($weightSetting && $weightSetting->num_rows > 0) {
    $settingRow = $weightSetting->fetch_assoc();
    $useWeight = (bool)($settingRow['gunakan_berat'] ?? false);
    $modePembulatan = $settingRow['mode_pembulatan'] ?? 'none';
}

// Helper function untuk pembulatan otomatis
function roundTransaction($amount, $mode) {
    $amount = (float)$amount;
    if ($mode === 'none') {
        return $amount;
    }
    $divisor = (int)$mode;
    if ($divisor <= 0) {
        return $amount;
    }
    return round($amount / $divisor) * $divisor;
}

// Pastikan kolom total_berat_kg ada di tabel pembelian
try {
    $colBerat = $conn->query("SHOW COLUMNS FROM pembelian LIKE 'total_berat_kg'");
    if (!$colBerat || $colBerat->num_rows === 0) {
        $conn->query("ALTER TABLE pembelian ADD COLUMN total_berat_kg DECIMAL(12,3) DEFAULT 0 AFTER total_biaya");
    }
} catch (Exception $e) {
    // silently ignore
}

function getDefaultUnitWeightKg(mysqli $conn, int $productId): float {
    $sql = "SELECT s.berat_kg 
            FROM produk_satuan ps 
            JOIN satuan s ON ps.satuan_id = s.id 
            WHERE ps.produk_id = ? 
            ORDER BY ps.is_default DESC, s.konversi ASC 
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row ? (float)($row['berat_kg'] ?? 0) : 0;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Ambil input (nama field form mengikuti halaman purchases.php)
    $supplier_id = (int)($_POST['supplier_id'] ?? 0);
    $product_id  = (int)($_POST['product_id'] ?? 0);
    $quantity    = (int)($_POST['quantity'] ?? 0);
    $cost        = (float)($_POST['cost'] ?? 0);
    $action      = $_POST['action'] ?? 'save';

    // Validasi sederhana
    if ($supplier_id <= 0 || $product_id <= 0 || $quantity <= 0 || $cost < 0) {
        echo "<script>alert('Data tidak valid'); window.location='purchases.php';</script>";
        exit;
    }

    $unitWeightKg = $useWeight ? getDefaultUnitWeightKg($conn, $product_id) : 0;
    $totalWeightKg = $useWeight ? ($unitWeightKg * $quantity) : 0;

    // 1) Insert ke tabel pembelian dengan kolom yang benar (pemasok_id, produk_id, jumlah, biaya, total_biaya, total_berat_kg)
    $stmt = $conn->prepare("INSERT INTO pembelian (pemasok_id, produk_id, jumlah, biaya, total_biaya, total_berat_kg) VALUES (?, ?, ?, ?, (? * ?), ?)");
    if ($stmt) {
        $stmt->bind_param('iiididd', $supplier_id, $product_id, $quantity, $cost, $quantity, $cost, $totalWeightKg);
        $ok = $stmt->execute();
        $insertId = $stmt->insert_id;
        $stmt->close();
    } else {
        echo "Error: " . $conn->error;
        exit;
    }

    if ($ok) {
        // 2) Update stok produk (kolom yang benar adalah 'stok')
        $stmt2 = $conn->prepare("UPDATE produk SET stok = stok + ? , harga_beli = ? WHERE id = ?");
        if ($stmt2) {
            $stmt2->bind_param('idi', $quantity, $cost, $product_id);
            $stmt2->execute();
            $stmt2->close();
        }

        // 3) Jika perlu simpan data untuk cetak struk
        if ($action === 'save_print') {
            $supplier_name = '';
            $product_name  = '';
            if ($res = $conn->query("SELECT nama FROM suppliers WHERE id = {$supplier_id} LIMIT 1")) {
                if ($r = $res->fetch_assoc()) { $supplier_name = $r['nama'] ?? ''; }
                $res->close();
            }
            if ($res = $conn->query("SELECT nama FROM produk WHERE id = {$product_id} LIMIT 1")) {
                if ($r = $res->fetch_assoc()) { $product_name = $r['nama'] ?? ''; }
                $res->close();
            }
            $_SESSION['last_purchase'] = [
                'id'       => $insertId,
                'supplier' => $supplier_name,
                'product'  => $product_name,
                'quantity' => $quantity,
                'cost'     => $cost,
                'total'    => $quantity * $cost,
                'total_rounded' => roundTransaction($quantity * $cost, $modePembulatan),
                'total_weight_kg' => $totalWeightKg,
                'date'     => date('Y-m-d H:i:s')
            ];
        }

        $message = ($action === 'save_print') ? 'Pembelian berhasil! Struk siap dicetak.' : 'Pembelian berhasil disimpan.';
        echo "<script>alert('$message'); window.location='purchases.php';</script>";
    } else {
        echo "Error saat menyimpan pembelian.";
    }
}
?>