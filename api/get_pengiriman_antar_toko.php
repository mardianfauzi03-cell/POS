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

$pengiriman_id = intval($_GET['id'] ?? 0);
if ($pengiriman_id <= 0) {
    http_response_code(400);
    exit(json_encode(['success' => false, 'message' => 'ID pengiriman tidak valid']));
}

try {
    $hasPriceShipCols = false;
    try {
        $chkCol = $conn->query("SHOW COLUMNS FROM pengiriman_antar_toko LIKE 'metode_harga'");
        $hasPriceShipCols = ($chkCol && $chkCol->num_rows > 0);
    } catch (Throwable $e) {}
    $extraCols = $hasPriceShipCols
        ? "COALESCE(NULLIF(pg.metode_harga, ''), 'harga_modal') AS metode_harga, COALESCE(pg.ongkos_kirim, 0) AS ongkos_kirim,"
        : "'harga_modal' AS metode_harga, 0 AS ongkos_kirim,";

    $get_pengiriman = "SELECT pg.id, pg.nomor_pengiriman, pg.toko_asal, pg.toko_tujuan, pg.tanggal_pengiriman, pg.total_jumlah, {$extraCols} pg.keterangan, pg.status,
                             COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama
                      FROM pengiriman_antar_toko pg
                      LEFT JOIN pengguna u ON pg.dibuat_oleh = u.id
                      WHERE pg.id = ? AND pg.tenant_id = ? AND (pg.store_id = ? OR pg.source_store_id = ? OR pg.target_store_id = ?) LIMIT 1";
    $stmt = $conn->prepare($get_pengiriman);
    $stmt->bind_param("iiiii", $pengiriman_id, $tenantId, $storeId, $storeId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $pengiriman_data = $result->fetch_assoc();

    if (!$pengiriman_data) {
        http_response_code(404);
        exit(json_encode(['success' => false, 'message' => 'Pengiriman tidak ditemukan']));
    }

    $detail_items = [];
        $get_detail = "SELECT pd.produk_id, 
                  COALESCE(pd.nama_produk, pr.nama) as nama_produk,
                  pr.kode, pr.harga_beli, pd.jumlah, pd.satuan, 
                  pd.satuan as satuan_display,
                  pd.harga_per_unit, pd.subtotal
              FROM pengiriman_antar_toko_detail pd
              LEFT JOIN produk pr ON pd.produk_id = pr.id AND pr.tenant_id = pd.tenant_id AND pr.store_id = pd.store_id
              WHERE pd.pengiriman_id = ? AND pd.tenant_id = ?";
    $stmt = $conn->prepare($get_detail);
    $stmt->bind_param("ii", $pengiriman_id, $tenantId);
    $stmt->execute();
    $detail_result = $stmt->get_result();
    while ($row = $detail_result->fetch_assoc()) {
        $detail_items[] = $row;
    }

    echo json_encode([
        'success' => true,
        'pengiriman' => $pengiriman_data,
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
