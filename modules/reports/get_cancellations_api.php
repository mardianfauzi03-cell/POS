<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';

ensureCancelTransactionSchema($conn);

if (empty($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$typeFilter = trim((string)($_GET['type'] ?? ''));
$allowedTypes = ['penjualan', 'pembelian', 'po', 'delivery'];

$rows = [];
if ($typeFilter !== '' && in_array($typeFilter, $allowedTypes, true)) {
    $stmt = $conn->prepare("SELECT * FROM transaction_cancellations WHERE transaction_type = ? ORDER BY cancelled_at DESC, id DESC LIMIT 100");
    if ($stmt) {
        $stmt->bind_param('s', $typeFilter);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} else {
    $res = $conn->query("SELECT * FROM transaction_cancellations ORDER BY cancelled_at DESC, id DESC LIMIT 100");
    if ($res) {
        $rows = $res->fetch_all(MYSQLI_ASSOC);
    }
}

echo json_encode([
    'success' => true,
    'items' => $rows
], JSON_UNESCAPED_UNICODE);
