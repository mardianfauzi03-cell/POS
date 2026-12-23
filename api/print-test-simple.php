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

@session_start();
require_once __DIR__ . '/../config/db.php';
$__ptAuthed = !empty($_SESSION['loggedin']);
if (!$__ptAuthed) {
    $__hdrTok = (string)($_SERVER['HTTP_X_POS_PRINT_TOKEN'] ?? ($_REQUEST['print_token'] ?? ''));
    if ($__hdrTok !== '') {
        $__tokStmt = @$conn->prepare("SELECT print_api_token FROM pengaturan WHERE print_api_token = ? LIMIT 1");
        if ($__tokStmt) {
            $__tokStmt->bind_param('s', $__hdrTok);
            $__tokStmt->execute();
            $__r = $__tokStmt->get_result()->fetch_assoc();
            $__tokStmt->close();
            if ($__r && hash_equals((string)$__r['print_api_token'], $__hdrTok)) {
                $__ptAuthed = true;
            }
        }
    }
}
if (!$__ptAuthed) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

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
