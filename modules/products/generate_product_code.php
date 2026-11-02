<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized'
    ]);
    exit;
}

require_once __DIR__ . '/../../config/db.php';

try {
    $excludeId = isset($_GET['exclude_id']) ? (int)$_GET['exclude_id'] : 0;

    if ($excludeId > 0) {
        $stmt = $conn->prepare("SELECT kode FROM produk WHERE id <> ? AND kode REGEXP '^BR[0-9]+$' ORDER BY CAST(SUBSTRING(kode, 3) AS UNSIGNED) DESC LIMIT 1");
        $stmt->bind_param('i', $excludeId);
    } else {
        $stmt = $conn->prepare("SELECT kode FROM produk WHERE kode REGEXP '^BR[0-9]+$' ORDER BY CAST(SUBSTRING(kode, 3) AS UNSIGNED) DESC LIMIT 1");
    }

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan query generator kode.');
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $lastNumber = 0;
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $lastCode = trim((string)($row['kode'] ?? ''));
        if (preg_match('/^BR(\d+)$/', $lastCode, $matches)) {
            $lastNumber = (int)$matches[1];
        }
    }
    $stmt->close();

    $nextNumber = $lastNumber + 1;
    $maxLoop = 100000;

    while ($maxLoop-- > 0) {
        $candidate = 'BR' . str_pad((string)$nextNumber, 3, '0', STR_PAD_LEFT);

        if ($excludeId > 0) {
            $check = $conn->prepare("SELECT id FROM produk WHERE kode = ? AND id <> ? LIMIT 1");
            $check->bind_param('si', $candidate, $excludeId);
        } else {
            $check = $conn->prepare("SELECT id FROM produk WHERE kode = ? LIMIT 1");
            $check->bind_param('s', $candidate);
        }

        $check->execute();
        $exists = $check->get_result();
        $isUsed = $exists && $exists->num_rows > 0;
        $check->close();

        if (!$isUsed) {
            echo json_encode([
                'success' => true,
                'kode' => $candidate
            ]);
            exit;
        }

        $nextNumber++;
    }

    throw new RuntimeException('Gagal menemukan kode unik.');
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
