<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit(json_encode(['success' => false, 'message' => 'Unauthorized']));
}

header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$po_id = intval($_GET['id'] ?? 0);
if ($po_id <= 0) {
    http_response_code(400);
    exit(json_encode(['success' => false, 'message' => 'ID PO tidak valid']));
}

try {
    $get_po = "SELECT pb.id, pb.nomor_po, pb.supplier_id, pb.tanggal_po, pb.total_harga, pb.keterangan,
                      pb.biaya_sopir, pb.biaya_kuli, pb.dp, pb.status,
                      pm.nama as nama_supplier,
                      COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama
               FROM po_barang pb
               LEFT JOIN pemasok pm ON pb.supplier_id = pm.id AND pm.tenant_id = pb.tenant_id AND pm.store_id = pb.store_id
               LEFT JOIN pengguna u ON pb.dibuat_oleh = u.id
               WHERE pb.id = ? AND pb.tenant_id = ? AND pb.store_id = ? LIMIT 1";
    $stmt = $conn->prepare($get_po);
    $stmt->bind_param("iii", $po_id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $po_data = $result->fetch_assoc();

    if (!$po_data) {
        http_response_code(404);
        exit(json_encode(['success' => false, 'message' => 'PO tidak ditemukan']));
    }

    $detail_items = [];
        $get_detail = "SELECT pbd.produk_id, 
                  COALESCE(pbd.nama_produk, pr.nama) as nama_produk,
                  pr.kode, pr.harga_beli, pbd.jumlah, pbd.satuan,
                  pbd.satuan as satuan_display,
                  pbd.harga_satuan, pbd.subtotal
              FROM po_barang_detail pbd
              LEFT JOIN produk pr ON pbd.produk_id = pr.id AND pr.tenant_id = pbd.tenant_id AND pr.store_id = pbd.store_id
              WHERE pbd.po_id = ? AND pbd.tenant_id = ? AND pbd.store_id = ?";
    $stmt = $conn->prepare($get_detail);
    $stmt->bind_param("iii", $po_id, $tenantId, $storeId);
    $stmt->execute();
    $detail_result = $stmt->get_result();
    while ($row = $detail_result->fetch_assoc()) {
        $detail_items[] = $row;
    }

    echo json_encode([
        'success' => true,
        'po' => $po_data,
        'items' => $detail_items
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
