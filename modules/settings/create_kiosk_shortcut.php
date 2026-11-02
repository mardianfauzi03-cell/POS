<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$scriptPath = dirname(__DIR__, 2) . '/tools/scripts/ps1/create_kiosk_shortcuts.ps1';
$scriptPath = str_replace('/', '\\', $scriptPath);

if (!file_exists($scriptPath)) {
    echo json_encode(['success' => false, 'error' => 'Script PowerShell tidak ditemukan']);
    exit;
}

$cmd = 'powershell.exe -NoProfile -ExecutionPolicy Bypass -File "' . $scriptPath . '" 2>&1';
$output = [];
$exitCode = 1;
@exec($cmd, $output, $exitCode);

$outStr = implode("\n", $output);
$isSuccess = ($exitCode === 0) && (strpos($outStr, 'Shortcut berhasil dibuat') !== false);

if ($isSuccess) {
    echo json_encode([
        'success' => true,
        'message' => 'Shortcut Kiosk Printing Chrome & Edge berhasil dibuat di Desktop Anda!',
        'output' => $outStr
    ]);
} else {
    echo json_encode([
        'success' => false,
        'error' => 'Gagal membuat shortcut: ' . $outStr
    ]);
}
