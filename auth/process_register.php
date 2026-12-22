<?php
http_response_code(403);
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => false,
    'message' => 'Endpoint registrasi publik telah dinonaktifkan.'
]);
exit;
