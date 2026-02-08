<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'Unauthorized']));
}

header('Content-Type: application/json');

try {
    // Get list of printers from Windows using PowerShell
    $command = 'powershell.exe -Command "Get-Printer | Select-Object -ExpandProperty Name"';
    $output = [];
    $returnVar = 0;
    
    exec($command, $output, $returnVar);
    
    if ($returnVar === 0 && !empty($output)) {
        // Filter out empty lines and return as array
        $printers = array_filter(array_map('trim', $output), function($item) {
            return !empty($item);
        });
        
        echo json_encode([
            'success' => true,
            'printers' => array_values($printers)
        ]);
    } else {
        // Fallback to common printer names if command fails
        echo json_encode([
            'success' => true,
            'printers' => [
                'Microsoft Print to PDF',
                'EPSON TM-T82',
                'EPSON TM-U220',
                'EPSON LX-310',
                'Star TSP143',
                'Xprinter XP-58',
                'Canon PIXMA',
                'HP LaserJet',
                'Brother'
            ],
            'fallback' => true
        ]);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'printers' => []
    ]);
}
?>
