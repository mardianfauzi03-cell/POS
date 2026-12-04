<?php
/**
 * SIMPLE PRINT SERVICE - Direct Windows Printing
 * Fokus: Set default printer dulu, baru print
 */

header('Content-Type: application/json');

// Enable error logging
error_reporting(E_ALL);
ini_set('display_errors', 0);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['loggedin']) || !$_SESSION['loggedin']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit;
}

// Log file for debugging (rotated at 2MB)
$log_file = dirname(__DIR__) . '/debug_print.log';
require_once dirname(__DIR__) . '/helpers/printer_helper.php';

// Get input
$input = json_decode(file_get_contents('php://input'), true);

// Rotate log if larger than 2MB
if (file_exists($log_file) && filesize($log_file) > 2097152) {
    @file_put_contents($log_file, date('Y-m-d H:i:s') . " - Log rotated.\n");
}

// Log request summary instead of full HTML body
$log_summary = [
    'time' => date('Y-m-d H:i:s'),
    'printer' => $input['printer_name'] ?? null,
    'type' => $input['printer_type'] ?? null,
    'user' => $_SESSION['username'] ?? 'unknown'
];
@file_put_contents($log_file, date('Y-m-d H:i:s') . " - REQUEST: " . json_encode($log_summary) . PHP_EOL, FILE_APPEND);

if (!$input || !isset($input['printer_name']) || !isset($input['html_content'])) {
    http_response_code(400);
    $error = ['success' => false, 'error' => 'Missing parameters'];
    @file_put_contents($log_file, date('Y-m-d H:i:s') . " - ERROR: " . json_encode($error) . PHP_EOL, FILE_APPEND);
    echo json_encode($error);
    exit;
}

$requestedPrinterName = trim($input['printer_name']);
$printerName = $requestedPrinterName;
$htmlContent = $input['html_content'];
$printerType = $input['printer_type'] ?? 'large';
$autoCut = (isset($input['auto_cut']) && (bool)$input['auto_cut']) ? 1 : 0;

function normalizeShellOutput($rawOutput) {
    $output = (string)$rawOutput;

    if ($output === '') {
        return '';
    }

    if (strpos($output, "\0") !== false) {
        $converted = false;

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-16LE', 'UTF-8//IGNORE', $output);
        }

        if ($converted !== false && $converted !== '') {
            $output = $converted;
        } else {
            $output = str_replace("\0", '', $output);
        }
    }

    $output = str_replace("\xEF\xBB\xBF", '', $output);
    return trim($output);
}

function executePrintScript($engine, $scriptPath, $printerName, $filePath, $logFile, $autoCut) {
    if (!canExecuteShellCommand('shell_exec')) {
        return ['command' => '', 'output' => 'shell_exec disabled on server'];
    }
    $command = sprintf(
        '"%s" -NoLogo -NoProfile -NonInteractive -ExecutionPolicy Bypass -File "%s" -PrinterName "%s" -FilePath "%s" -LogFile "%s" -AutoCut %d 2>&1',
        $engine,
        $scriptPath,
        str_replace('"', '\\"', $printerName),
        $filePath,
        str_replace('"', '\\"', $logFile),
        (int)$autoCut
    );

    $rawOutput = @shell_exec($command);
    $output = normalizeShellOutput($rawOutput);

    return [
        'command' => $command,
        'output' => $output
    ];
}

function normalizePrinterKey($name) {
    $name = strtolower(trim((string)$name));
    return preg_replace('/[^a-z0-9]+/', '', $name);
}

function getWindowsInstalledPrinters() {
    $printers = getWindowsInstalledPrintersList();
    if (!empty($printers) || !isWindowsOs() || !canExecuteShellCommand('exec')) {
        return $printers;
    }
    $cmd = 'powershell.exe -NoProfile -Command "Get-Printer | Select-Object -ExpandProperty Name"';
    $output = [];
    $exitCode = 1;
    @exec($cmd, $output, $exitCode);

    if ($exitCode !== 0 || empty($output)) {
        return [];
    }

    $printers = [];
    foreach ($output as $line) {
        $line = trim((string)$line);
        if ($line !== '') {
            $printers[] = $line;
        }
    }

    return array_values(array_unique($printers));
}

function resolveWindowsPrinterName($requestedName) {
    $requestedName = trim((string)$requestedName);
    if ($requestedName === '') {
        return null;
    }

    $printers = getWindowsInstalledPrinters();
    if (empty($printers)) {
        return null;
    }

    foreach ($printers as $printer) {
        if (strcasecmp($printer, $requestedName) === 0) {
            return $printer;
        }
    }

    $requestedKey = normalizePrinterKey($requestedName);
    if ($requestedKey === '') {
        return null;
    }

    foreach ($printers as $printer) {
        if (normalizePrinterKey($printer) === $requestedKey) {
            return $printer;
        }
    }

    foreach ($printers as $printer) {
        $printerKey = normalizePrinterKey($printer);
        if ($printerKey !== '' && (strpos($printerKey, $requestedKey) !== false || strpos($requestedKey, $printerKey) !== false)) {
            return $printer;
        }
    }

    return null;
}

// Validate
if (!preg_match('/^[a-zA-Z0-9\s\-_\.:()]+$/', $printerName)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid printer name']);
    exit;
}

$resolvedPrinterName = resolveWindowsPrinterName($printerName);
if ($resolvedPrinterName === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Printer target tidak ditemukan di Windows: ' . $printerName]);
    exit;
}

$printerName = $resolvedPrinterName;

// Create temporary HTML file
$tempDir = sys_get_temp_dir();
$tempHtml = $tempDir . DIRECTORY_SEPARATOR . 'print_' . time() . '_' . uniqid() . '.html';

$paperWidth = ($printerType === 'small') ? '58mm' : '210mm';
$fullHtml = "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <title>Print</title>
    <style>
        * { margin: 0; padding: 0; }
        body { font-family: 'Courier New', monospace; }
        .receipt { width: {$paperWidth}; padding: 5mm; }
        @media print { body { margin: 0; padding: 0; } }
    </style>
</head>
<body>
    <div class='receipt'>" . $htmlContent . "</div>
</body>
</html>";

if (!file_put_contents($tempHtml, $fullHtml)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to create temp file']);
    exit;
}

// PowerShell script - gunakan metode Windows klasik yang lebih stabil
$psScript = <<<'PSCODE'
param($PrinterName, $FilePath, $LogFile, [int]$AutoCut = 0)

function Write-Log {
    param([string]$Message)
    if ($LogFile) {
        try {
            $ts = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
            Add-Content -Path $LogFile -Value "$ts - PS: $Message" -ErrorAction Stop
        } catch {
            # Abaikan error logging (mis. file lock) agar proses print tetap lanjut
        }
    }
}

try {
    Add-Type -Language CSharp -TypeDefinition @"
using System;
using System.Runtime.InteropServices;

public static class RawPrinterHelper {
    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Ansi)]
    public class DOCINFOA {
        [MarshalAs(UnmanagedType.LPStr)]
        public string pDocName;
        [MarshalAs(UnmanagedType.LPStr)]
        public string pOutputFile;
        [MarshalAs(UnmanagedType.LPStr)]
        public string pDataType;
    }

    [DllImport("winspool.Drv", EntryPoint = "OpenPrinterA", SetLastError = true, CharSet = CharSet.Ansi)]
    public static extern bool OpenPrinter(string szPrinter, out IntPtr hPrinter, IntPtr pd);

    [DllImport("winspool.Drv", EntryPoint = "ClosePrinter", SetLastError = true)]
    public static extern bool ClosePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "StartDocPrinterA", SetLastError = true, CharSet = CharSet.Ansi)]
    public static extern bool StartDocPrinter(IntPtr hPrinter, int level, [In, MarshalAs(UnmanagedType.LPStruct)] DOCINFOA di);

    [DllImport("winspool.Drv", EntryPoint = "EndDocPrinter", SetLastError = true)]
    public static extern bool EndDocPrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "StartPagePrinter", SetLastError = true)]
    public static extern bool StartPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "EndPagePrinter", SetLastError = true)]
    public static extern bool EndPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "WritePrinter", SetLastError = true)]
    public static extern bool WritePrinter(IntPtr hPrinter, byte[] pBytes, int dwCount, out int dwWritten);
}
"@

    function Send-RawBytes {
        param(
            [string]$TargetPrinter,
            [byte[]]$Bytes
        )

        $hPrinter = [IntPtr]::Zero
        $docInfo = New-Object RawPrinterHelper+DOCINFOA
        $docInfo.pDocName = "POS Auto Cut"
        $docInfo.pDataType = "RAW"

        if (-not [RawPrinterHelper]::OpenPrinter($TargetPrinter, [ref]$hPrinter, [IntPtr]::Zero)) {
            throw "OpenPrinter gagal"
        }

        try {
            if (-not [RawPrinterHelper]::StartDocPrinter($hPrinter, 1, $docInfo)) {
                throw "StartDocPrinter gagal"
            }
            try {
                if (-not [RawPrinterHelper]::StartPagePrinter($hPrinter)) {
                    throw "StartPagePrinter gagal"
                }
                try {
                    $written = 0
                    if (-not [RawPrinterHelper]::WritePrinter($hPrinter, $Bytes, $Bytes.Length, [ref]$written)) {
                        throw "WritePrinter gagal"
                    }
                } finally {
                    [RawPrinterHelper]::EndPagePrinter($hPrinter) | Out-Null
                }
            } finally {
                [RawPrinterHelper]::EndDocPrinter($hPrinter) | Out-Null
            }
        } finally {
            [RawPrinterHelper]::ClosePrinter($hPrinter) | Out-Null
        }
    }

    $net = New-Object -ComObject WScript.Network

    # Load printers and resolve target name (case-insensitive)
    $allPrinters = Get-CimInstance Win32_Printer
    $targetPrinter = $allPrinters | Where-Object { $_.Name -ieq $PrinterName } | Select-Object -First 1
    $resolvedPrinter = if ($targetPrinter) { $targetPrinter.Name } else { $PrinterName }

    # Get current default printer
    $currentDefault = ($allPrinters | Where-Object { $_.Default -eq $true } | Select-Object -First 1)
    $oldDefault = if ($currentDefault) { $currentDefault.Name } else { $null }

    Write-Log "Requested printer='$PrinterName', resolved='$resolvedPrinter', found=$([bool]$targetPrinter)"
    Write-Log "Default before='$oldDefault'"

    # Set default ke printer target sebelum print
    if ($resolvedPrinter) {
        $net.SetDefaultPrinter($resolvedPrinter)
        for ($i = 0; $i -lt 15; $i++) {
            $current = (Get-CimInstance Win32_Printer | Where-Object { $_.Default -eq $true } | Select-Object -First 1).Name
            if ($current -eq $resolvedPrinter) { break }
            Start-Sleep -Milliseconds 300
        }
        $newDefault = (Get-CimInstance Win32_Printer | Where-Object { $_.Default -eq $true } | Select-Object -First 1).Name
        Write-Log "Default after='$newDefault'"
    }

    if (-not $targetPrinter) {
        throw "Printer target tidak ditemukan: $PrinterName"
    }

    # Kirim job print HTML secara cepat (tanpa fallback text agar layout tidak rusak)
    try {
        $rundllProc = Start-Process -FilePath "rundll32.exe" `
            -ArgumentList "mshtml.dll,PrintHTML `"$FilePath`"" `
            -WindowStyle Hidden `
            -PassThru

        if (-not $rundllProc) {
            throw "Gagal menjalankan rundll32 PrintHTML"
        }

        # Tunggu singkat untuk memastikan proses berhasil start, lalu anggap sukses.
        Start-Sleep -Milliseconds 700
        Write-Log "rundll32 PrintHTML queued"

        if ($AutoCut -eq 1) {
            try {
                # ESC/POS full cut command: GS V 0
                Send-RawBytes -TargetPrinter $resolvedPrinter -Bytes ([byte[]](0x1D, 0x56, 0x00))
                Write-Log "Auto cut command terkirim"
            } catch {
                Write-Log "Auto cut gagal: $($_.Exception.Message)"
            }
        }

        Write-Host "SUCCESS"
        exit 0
    } catch {
        $printError = $_.Exception.Message
        Write-Log "rundll32 PrintHTML gagal: $printError"
        throw "rundll32 PrintHTML gagal: $printError"
    }

} catch {
    Write-Host "ERROR: $_"
    exit 1
}
PSCODE;

// Write PowerShell script
$tempPs1 = $tempDir . DIRECTORY_SEPARATOR . 'print_' . time() . '_' . uniqid() . '.ps1';
file_put_contents($tempPs1, $psScript);

// Execute PowerShell (sync singkat agar bisa baca status sukses/gagal)
$windowsPath = str_replace('/', '\\', $tempHtml);
$psOutput = '';
$engineUsed = '';
$execAttempts = [];
$engines = ['powershell.exe'];

foreach ($engines as $engine) {
    $result = executePrintScript($engine, $tempPs1, $printerName, $windowsPath, $log_file, $autoCut);
    $engineOutput = $result['output'];

    $execAttempts[] = [
        'engine' => $engine,
        'cmd_len' => strlen($result['command']),
        'output' => $engineOutput !== '' ? $engineOutput : '(empty)'
    ];

    if (stripos($engineOutput, 'SUCCESS') !== false && stripos($engineOutput, 'ERROR:') === false) {
        $psOutput = $engineOutput;
        $engineUsed = $engine;
        break;
    }

    $psOutput = $engineOutput;
}

@unlink($tempPs1);
@unlink($tempHtml);

@file_put_contents(
    $log_file,
    date('Y-m-d H:i:s') . " - EXEC_ATTEMPTS: " . json_encode([
        'printer' => $printerName,
        'type' => $printerType,
        'auto_cut' => (int)$autoCut,
        'attempts' => $execAttempts,
        'engine_used' => $engineUsed
    ]) . PHP_EOL,
    FILE_APPEND
);

@file_put_contents(
    $log_file,
    date('Y-m-d H:i:s') . " - PS_OUTPUT: " . ($psOutput !== '' ? $psOutput : '(empty)') . PHP_EOL,
    FILE_APPEND
);

$hasSuccessMarker = preg_match('/(^|\R)\s*SUCCESS\s*(\R|$)/i', $psOutput) === 1;
$hasErrorMarker = preg_match('/(^|\R)\s*ERROR\s*:/i', $psOutput) === 1;

$isSuccess = $hasSuccessMarker && !$hasErrorMarker;

if ($isSuccess) {
    http_response_code(200);
    $response = [
        'success' => true,
        'message' => 'Dokumen berhasil dikirim ke printer: ' . $printerName,
        'printer' => $printerName,
        'requested_printer' => $requestedPrinterName,
        'timestamp' => date('Y-m-d H:i:s'),
        'debug' => [
            'printer_name' => $printerName,
            'printer_type' => $printerType,
            'auto_cut' => (int)$autoCut,
            'ps_output' => $psOutput,
            'engine' => $engineUsed !== '' ? $engineUsed : 'unknown'
        ]
    ];
} else {
    http_response_code(500);
    $errorMessage = 'Gagal mengirim dokumen ke printer.';

    if ($hasErrorMarker) {
        $parts = preg_split('/ERROR:\s*/i', $psOutput);
        $errorText = trim(end($parts));
        if ($errorText !== '') {
            $errorMessage = $errorText;
        }
    } elseif ($psOutput !== '') {
        $errorMessage = $psOutput;
    }

    $response = [
        'success' => false,
        'error' => $errorMessage,
        'printer' => $printerName,
        'timestamp' => date('Y-m-d H:i:s')
    ];
}

@file_put_contents($log_file, date('Y-m-d H:i:s') . " - RESPONSE: " . json_encode($response) . PHP_EOL, FILE_APPEND);

echo json_encode($response);
