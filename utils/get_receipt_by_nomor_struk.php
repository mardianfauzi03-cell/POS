<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

function column_exists($conn, $table_name, $column_name) {
    $table = $conn->real_escape_string($table_name);
    $column = $conn->real_escape_string($column_name);
    $result = $conn->query("SHOW COLUMNS FROM {$table} LIKE '{$column}'");
    return $result && $result->num_rows > 0;
}

function ensure_transaksi_detail_diskon_column($conn) {
    if (column_exists($conn, 'transaksi_detail', 'diskon')) {
        return true;
    }

    $alter = "ALTER TABLE transaksi_detail ADD COLUMN diskon DECIMAL(15,2) DEFAULT 0 AFTER subtotal";
    if ($conn->query($alter)) {
        return true;
    }

    return false;
}

$nomor_struk = isset($_GET['nomor_struk']) ? $_GET['nomor_struk'] : '';

if (empty($nomor_struk)) {
    echo json_encode(['error' => 'Nomor struk tidak diberikan']);
    exit;
}

$has_diskon_column = ensure_transaksi_detail_diskon_column($conn);
$diskon_select = $has_diskon_column ? 'COALESCE(td.diskon, 0)' : '0';

// Query untuk mengambil semua detail transaksi dengan nomor struk yang sama
$query = "SELECT 
            td.nomor_struk,
            td.tanggal_transaksi,
            td.nama_kasir,
            td.nama_produk,
            td.satuan_digunakan,
            td.harga_jual,
            td.harga_beli,
            td.jumlah,
            td.subtotal,
            {$diskon_select} as diskon,
            td.nama_pelanggan
            FROM transaksi_detail td
            WHERE td.nomor_struk = ? AND td.tenant_id = ? AND td.store_id = ?
            ORDER BY td.tanggal_transaksi ASC";

$stmtTd = $conn->prepare($query);
$stmtTd->bind_param('sii', $nomor_struk, $tenantId, $storeId);
$stmtTd->execute();
$result = $stmtTd->get_result();

if (!$result || $result->num_rows === 0) {
    $stmtTd->close();
    echo json_encode(['error' => 'Struk tidak ditemukan']);
    exit;
}

// Get payment method, biaya ongkir, and diskon_transaksi separately to avoid join duplication
$payment_query = "SELECT metode_pembayaran, biaya_ongkir, COALESCE(diskon_transaksi, 0) as diskon_transaksi FROM penjualan WHERE nomor_struk = ? AND tenant_id = ? AND store_id = ? LIMIT 1";
$stmtPay = $conn->prepare($payment_query);
$stmtPay->bind_param('sii', $nomor_struk, $tenantId, $storeId);
$stmtPay->execute();
$payment_result = $stmtPay->get_result();
$payment_method = 'cash';
$biaya_ongkir = 0;
$diskon_transaksi = 0;
if ($payment_result && $payment_result->num_rows > 0) {
    $payment_row = $payment_result->fetch_assoc();
    $payment_method = $payment_row['metode_pembayaran'] ?? 'cash';
    $biaya_ongkir = floatval($payment_row['biaya_ongkir'] ?? 0);
    $diskon_transaksi = floatval($payment_row['diskon_transaksi'] ?? 0);
}
$stmtPay->close();

// Fetch all items for this receipt
$items = [];
$tanggal_transaksi = '';
$nama_kasir = '';
$nama_pelanggan = '';

while ($row = $result->fetch_assoc()) {
    // Aggregate items by product name, price, and unit
    $key = $row['nama_produk'] . '|' . $row['harga_jual'] . '|' . ($row['satuan_digunakan'] ?? '');
    if (!isset($items[$key])) {
        $items[$key] = [
            'nama_produk' => $row['nama_produk'],
            'satuan_digunakan' => $row['satuan_digunakan'],
            'harga_jual' => $row['harga_jual'],
            'jumlah' => (int)$row['jumlah'],
            'subtotal' => (float)$row['subtotal'],
            'diskon' => (float)($row['diskon'] ?? 0)
        ];
    } else {
        $items[$key]['jumlah'] += (int)$row['jumlah'];
        $items[$key]['subtotal'] += (float)$row['subtotal'];
        $items[$key]['diskon'] += (float)($row['diskon'] ?? 0);
    }
    
    if (empty($tanggal_transaksi)) {
        $tanggal_transaksi = $row['tanggal_transaksi'];
        $nama_kasir = $row['nama_kasir'];
        $nama_pelanggan = $row['nama_pelanggan'];
    }
}

// Return as JSON
echo json_encode([
    'nomor_struk' => $nomor_struk,
    'tanggal_transaksi' => $tanggal_transaksi,
    'nama_kasir' => $nama_kasir,
    'nama_pelanggan' => $nama_pelanggan,
    'metode_pembayaran' => $payment_method,
    'biaya_ongkir' => $biaya_ongkir,
    'diskon_transaksi' => $diskon_transaksi,
    'items' => array_values($items)
]);
?>
