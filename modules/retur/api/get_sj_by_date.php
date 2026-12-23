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
$tanggal = $_GET['tanggal'] ?? '';

if (empty($type) || !in_array($type, ['penjualan', 'pembelian'])) {
    echo json_encode(['error' => 'Tipe transaksi tidak valid']);
    exit;
}

if (empty($tanggal)) {
    echo json_encode(['error' => 'Tanggal harus dipilih']);
    exit;
}

$sjList = [];

if ($type === 'penjualan') {
    $sql = "SELECT MIN(id) as id, nomor_struk, MIN(nama_pelanggan) as nama_pelanggan, 
                   SUM(total) as total, DATE(tanggal_penjualan) as tanggal_penjualan
            FROM penjualan 
            WHERE tenant_id = ? AND store_id = ? AND DATE(tanggal_penjualan) = ? 
            GROUP BY nomor_struk, DATE(tanggal_penjualan)
            ORDER BY nomor_struk DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iis', $tenantId, $storeId, $tanggal);
} else {
    $sql = "SELECT MIN(p.id) as id, p.nomor_pembelian, pm.nama as nama_suplier, 
                   SUM(p.total_biaya) as total, p.tanggal_pembelian
            FROM pembelian p 
            LEFT JOIN pemasok pm ON p.pemasok_id = pm.id
            WHERE p.tenant_id = ? AND p.store_id = ? AND DATE(p.tanggal_pembelian) = ? 
            GROUP BY p.nomor_pembelian, p.pemasok_id, pm.id, p.tanggal_pembelian
            ORDER BY p.nomor_pembelian DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iis', $tenantId, $storeId, $tanggal);
}

$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    error_log("Query error in get_sj_by_date.php for type=$type: " . $conn->error);
    http_response_code(500);
    echo json_encode(['sj_list' => [], 'error' => 'Database query failed']);
    $stmt->close();
    exit;
}

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if ($type === 'penjualan') {
            $sjList[] = [
                'id' => $row['id'],
                'nomor_sj' => $row['nomor_struk'],
                'pihak_lain' => $row['nama_pelanggan'],
                'total' => $row['total'],
                'tanggal' => $row['tanggal_penjualan']
            ];
        } else {
            $sjList[] = [
                'id' => $row['id'],
                'nomor_sj' => $row['nomor_pembelian'],
                'pihak_lain' => $row['nama_suplier'] ?? 'Unknown Supplier',
                'total' => $row['total'],
                'tanggal' => $row['tanggal_pembelian']
            ];
        }
    }
}

$stmt->close();

echo json_encode(['sj_list' => $sjList]);
?>
