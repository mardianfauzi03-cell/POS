<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once dirname(__DIR__) . '/config/db.php';

// Query untuk mengambil pengaturan toko
$query = "SELECT nama_toko, alamat_toko, no_tlp_toko, footer_struk, mode_pembulatan 
          FROM pengaturan 
          WHERE id = 1";

$result = $conn->query($query);

if (!$result || $result->num_rows === 0) {
    // Return default values
    echo json_encode([
        'nama_toko' => 'POS Toko Beras',
        'alamat_toko' => '',
        'no_tlp_toko' => '',
        'footer_struk' => 'Terima Kasih Atas Kunjungannya',
        'mode_pembulatan' => 'none'
    ]);
    exit;
}

$settings = $result->fetch_assoc();
echo json_encode($settings);
?>
