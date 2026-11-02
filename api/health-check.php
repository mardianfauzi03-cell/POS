<?php
/**
 * Health Check Endpoint - untuk memonitor koneksi
 */
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    // Try to connect to database
    require_once __DIR__ . '/../config/db.php';
    
    // Simple query to verify connection
    $result = $conn->query("SELECT 1");
    
    if ($result) {
        http_response_code(200);
        echo json_encode([
            'status' => 'ok',
            'timestamp' => date('Y-m-d H:i:s'),
            'online' => true
        ]);
    } else {
        http_response_code(503);
        echo json_encode([
            'status' => 'error',
            'message' => 'Database connection failed',
            'online' => false
        ]);
    }
} catch (Exception $e) {
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Service unavailable',
        'online' => false
    ]);
}
?>
