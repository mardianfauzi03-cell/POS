<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/store_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();
$settings = getStoreSettings($conn, $tenantId, $storeId);

echo json_encode([
    'success' => true,
    'nama_toko' => $settings['nama_toko'] ?? 'Toko Baru',
    'alamat_toko' => $settings['alamat_toko'] ?? '',
    'no_tlp_toko' => $settings['no_tlp_toko'] ?? '',
    'footer_struk' => $settings['footer_struk'] ?? '',
    'mode_pembulatan' => $settings['mode_pembulatan'] ?? 'none'
]);
