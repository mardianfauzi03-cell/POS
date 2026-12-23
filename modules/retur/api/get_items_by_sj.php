<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}
require_once '../../../config/db.php';
require_once '../../../helpers/tenant_helper.php';

header('Content-Type: application/json');
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$type = $_GET['type'] ?? ''; // 'penjualan' or 'pembelian'
$id = $_GET['id'] ?? '';

if (empty($type) || !in_array($type, ['penjualan', 'pembelian'])) {
    echo json_encode(['error' => 'Tipe transaksi tidak valid']);
    exit;
}

if (empty($id)) {
    echo json_encode(['error' => 'ID transaksi harus dipilih']);
    exit;
}

$items = [];

if ($type === 'penjualan') {
    // For penjualan, get nomor_struk from ID, then fetch all items for that struk
    $stmt_struk = $conn->prepare("SELECT nomor_struk FROM penjualan WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    if (!$stmt_struk) {
        error_log("Prepare error in get_items_by_sj for nomor_struk query: " . $conn->error);
        echo json_encode(['items' => [], 'error' => 'Database prepare failed']);
        exit;
    }
    
    $stmt_struk->bind_param('iii', $id, $tenantId, $storeId);
    $stmt_struk->execute();
    $result_struk = $stmt_struk->get_result();
    $row_struk = $result_struk->fetch_assoc();
    $nomor_struk = $row_struk ? $row_struk['nomor_struk'] : null;
    $stmt_struk->close();
    
    if (!$nomor_struk) {
        echo json_encode(['items' => []]);
        exit;
    }
    
    $sql = "SELECT 
                p.id,
                p.produk_id,
                pd.nama as nama_produk,
                pd.kode as kode_produk,
                CASE 
                    WHEN p.jumlah IS NULL OR p.jumlah = 0 THEN p.total
                    ELSE (p.total / p.jumlah)
                END as harga_satuan,
                p.jumlah,
                p.satuan_digunakan,
                p.total as subtotal
            FROM penjualan p 
            LEFT JOIN produk pd ON p.produk_id = pd.id 
            WHERE p.nomor_struk = ? AND p.tenant_id = ? AND p.store_id = ? 
            ORDER BY p.id";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("Prepare error in get_items_by_sj for items query (penjualan): " . $conn->error);
        echo json_encode(['items' => [], 'error' => 'Database prepare failed']);
        exit;
    }
    $stmt->bind_param('sii', $nomor_struk, $tenantId, $storeId);
} else {
    // For pembelian, get all items for this purchase order (nomor_pembelian)
    // First, find the nomor_pembelian from the ID
    $stmt_nomor = $conn->prepare("SELECT nomor_pembelian FROM pembelian WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    if (!$stmt_nomor) {
        error_log("Prepare error in get_items_by_sj for nomor_pembelian query: " . $conn->error);
        echo json_encode(['items' => [], 'error' => 'Database prepare failed']);
        exit;
    }
    
    $stmt_nomor->bind_param('iii', $id, $tenantId, $storeId);
    $stmt_nomor->execute();
    $result_nomor = $stmt_nomor->get_result();
    $row_nomor = $result_nomor->fetch_assoc();
    $nomor_pembelian = $row_nomor ? $row_nomor['nomor_pembelian'] : null;
    $stmt_nomor->close();
    
    if (!$nomor_pembelian) {
        echo json_encode(['items' => []]);
        exit;
    }
    
    $sql = "SELECT 
                p.id,
                p.produk_id,
                pd.nama as nama_produk,
                pd.kode as kode_produk,
                CASE 
                    WHEN p.biaya IS NOT NULL AND p.biaya > 0 THEN p.biaya
                    WHEN p.jumlah IS NOT NULL AND p.jumlah > 0 THEN (p.total_biaya / p.jumlah)
                    ELSE p.total_biaya
                END as harga_satuan,
                p.jumlah,
                p.satuan_digunakan,
                CASE 
                    WHEN p.biaya IS NOT NULL AND p.biaya > 0 THEN (p.biaya * p.jumlah)
                    ELSE p.total_biaya
                END as subtotal
            FROM pembelian p 
            LEFT JOIN produk pd ON p.produk_id = pd.id 
            WHERE p.nomor_pembelian = ? AND p.tenant_id = ? AND p.store_id = ? 
            ORDER BY p.id";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("Prepare error in get_items_by_sj for items query (pembelian): " . $conn->error);
        echo json_encode(['items' => [], 'error' => 'Database prepare failed']);
        exit;
    }
    $stmt->bind_param('sii', $nomor_pembelian, $tenantId, $storeId);
}

if (!$stmt->execute()) {
    error_log("Execute error in get_items_by_sj: " . $stmt->error);
    echo json_encode(['items' => [], 'error' => 'Database execute failed']);
    $stmt->close();
    exit;
}

$result = $stmt->get_result();

if (!$result) {
    error_log("Get result error in get_items_by_sj: " . $stmt->error);
    echo json_encode(['items' => [], 'error' => 'Database get result failed']);
    $stmt->close();
    exit;
}

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $items[] = [
            'id' => $row['id'],
            'produk_id' => $row['produk_id'],
            'kode_produk' => $row['kode_produk'],
            'nama_produk' => $row['nama_produk'],
            'jumlah' => $row['jumlah'],
            'satuan_digunakan' => $row['satuan_digunakan'],
            'harga_satuan' => $row['harga_satuan'],
            'subtotal' => $row['subtotal']
        ];
    }
}

$stmt->close();

echo json_encode(['items' => $items]);
?>
