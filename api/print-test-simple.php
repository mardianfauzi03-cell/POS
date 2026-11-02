<?php
// Ultra simple test - no dependencies
ob_start();
error_reporting(0);
ini_set('display_errors', '0');

// Clear output
if (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=utf-8');

// Simple response
echo json_encode([
    'success' => true,
    'message' => 'Endpoint working',
    'timestamp' => date('Y-m-d H:i:s'),
    'php_version' => phpversion(),
    'post_data_received' => !empty($_POST) || !empty(file_get_contents('php://input'))
], JSON_UNESCAPED_UNICODE);

exit;
?>
