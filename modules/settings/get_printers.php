<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'Unauthorized']));
}

header('Content-Type: application/json');

require_once dirname(__DIR__, 2) . '/helpers/printer_helper.php';

try {
    $printers = getWindowsInstalledPrintersList();
    $winDefault = getWindowsDefaultPrinterName();

    if (!empty($printers)) {
        $_SESSION['printer_list'] = $printers;
        $_SESSION['printer_list_ts'] = time();

        echo json_encode([
            'success' => true,
            'printers' => $printers,
            'default_printer' => $winDefault
        ]);
        exit;
    }

    // Fallback if no printer found
    $fallback = [
        'Microsoft Print to PDF',
        'EPSON TM-T82',
        'EPSON TM-U220',
        'EPSON LX-310',
        'Star TSP143',
        'Xprinter XP-58',
        'Canon PIXMA',
        'HP LaserJet',
        'Brother'
    ];
    echo json_encode([
        'success' => true,
        'printers' => $fallback,
        'default_printer' => $winDefault,
        'fallback' => true
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'printers' => []
    ]);
}
