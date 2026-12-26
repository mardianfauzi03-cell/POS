<?php
/**
 * Print Service - Server-Side Print Handler
 * Cetak otomatis ke printer tanpa dialog
 * Support Windows & Linux
 */

// CRITICAL: Prevent any output from breaking JSON
error_reporting(0);
ini_set('display_errors', '0');

// Buffer and discard any output from session/db includes
ob_start();
@session_start();
@require_once __DIR__ . '/../config/db.php';
if (ob_get_level() > 0) {
    ob_end_clean();
}

// Now set JSON headers
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

$__print_service_responded = false;

register_shutdown_function(function() use (&$__print_service_responded) {
    $error = error_get_last();
    if (!$error || $__print_service_responded) {
        return;
    }

    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
    if (!in_array($error['type'], $fatalTypes, true)) {
        return;
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode([
        'success' => false,
        'error' => 'Fatal error: ' . $error['message']
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
});

function send_json($payload, $status = 200) {
    global $__print_service_responded;
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($status);
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        $json = '{"success":false,"error":"JSON encode failed"}';
    }

    echo $json;
    $__print_service_responded = true;
    exit;
}

// Validate session + tenant/store context
if (!isset($_SESSION['loggedin']) || !$_SESSION['loggedin']) {
    send_json(['success' => false, 'error' => 'Unauthorized access'], 401);
}
require_once __DIR__ . '/../helpers/tenant_helper.php';
$__psTenantId = requireValidTenantContext(true);
$__psStoreId = (int)getCurrentStoreId();
if ($__psTenantId <= 0 || $__psStoreId <= 0) {
    send_json(['success' => false, 'error' => 'Konteks toko aktif tidak valid'], 403);
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['printer_name']) || !isset($input['html_content'])) {
    send_json(['success' => false, 'error' => 'Missing printer_name or html_content'], 400);
}

try {
    $requestedPrinterName = trim($input['printer_name']);
    $printerName = $requestedPrinterName;
    $htmlContent = $input['html_content'];
    $printerType = $input['printer_type'] ?? 'large'; // small or large

    // Validate printer name (prevent injection)
    if (!preg_match('/^[a-zA-Z0-9\s\-_\.:()]+$/', $printerName)) {
        send_json(['success' => false, 'error' => 'Invalid printer name'], 400);
    }

    // Detect OS
    $osType = strtolower(php_uname('s'));
    $isWindows = strpos($osType, 'windows') !== false;
    $isLinux = strpos($osType, 'linux') !== false;

    if ($isWindows) {
        $resolvedPrinterName = resolveWindowsPrinterName($printerName);
        if ($resolvedPrinterName === null) {
            send_json([
                'success' => false,
                'error' => 'Printer target tidak ditemukan di Windows: ' . $printerName
            ], 400);
        }

        $printerName = $resolvedPrinterName;
    }

    // Create temporary file with content
    $tempDir = sys_get_temp_dir();
    $tempFile = $tempDir . DIRECTORY_SEPARATOR . 'pos_print_' . time() . '_' . uniqid() . '.html';

    // Wrap HTML dengan styling khusus untuk print
    $printHTML = generatePrintableHTML($htmlContent, $printerType);

    if (!file_put_contents($tempFile, $printHTML)) {
        send_json(['success' => false, 'error' => 'Failed to create temporary file'], 500);
    }

    // Execute print command based on OS (ASYNC - non-blocking)
    $printStarted = false;
    $printError = '';

    try {
        if ($isWindows) {
            $printStarted = printOnWindowsAsync($printerName, $tempFile);
        } elseif ($isLinux) {
            $printStarted = printOnLinuxAsync($printerName, $tempFile);
        } else {
            $printError = 'Unsupported operating system: ' . $osType;
        }
    } catch (Throwable $e) {
        $printError = $e->getMessage();
    }

    // Log print action (assume success if command started)
    logPrintAction($printerName, $printerType, $printStarted, $printError);

    // Return response IMMEDIATELY (don't wait for print to complete)
    if ($printStarted) {
        send_json([
            'success' => true,
            'message' => 'Dokumen berhasil dikirim ke printer: ' . $printerName,
            'printer' => $printerName,
            'requested_printer' => $requestedPrinterName,
            'timestamp' => date('Y-m-d H:i:s')
        ], 200);
    }

    send_json([
        'success' => false,
        'error' => $printError ?: 'Unknown error during printing'
    ], 500);
} catch (Throwable $e) {
    send_json([
        'success' => false,
        'error' => 'Exception: ' . $e->getMessage()
    ], 500);
}

function windowsPrinterExists($printerName) {
    return resolveWindowsPrinterName($printerName) !== null;
}

function normalizePrinterKey($name) {
    $name = strtolower(trim((string)$name));
    return preg_replace('/[^a-z0-9]+/', '', $name);
}

function getWindowsInstalledPrinters() {
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (stripos(PHP_OS_FAMILY, 'Windows') !== 0 || !function_exists('exec') || in_array('exec', $disabled, true)) {
        return [];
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

/**
 * Generate printable HTML with proper formatting
 */
function generatePrintableHTML($content, $printerType) {
    $paperWidth = ($printerType === 'small') ? '58mm' : '210mm';
    // Sanitasi tag script & event handler berbahaya tanpa merusak markup struk HTML
    $safeContent = preg_replace('#<script\b[^>]*>.*?</script>#is', '', (string)$content);
    $safeContent = preg_replace('/\bon[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', (string)$safeContent);
    
    return "<!DOCTYPE html>
<html lang=\"id\">
<head>
    <meta charset=\"UTF-8\">
    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">
    <title>Print Document</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Courier New', monospace; padding: 0; margin: 0; }
        .receipt { width: " . $paperWidth . "; margin: 0 auto; padding: 5mm; background: white; }
        @media print { body { margin: 0; padding: 0; } .receipt { width: 100%; margin: 0; padding: 5mm; } }
    </style>
</head>
<body>
    <div class=\"receipt\">" . $safeContent . "</div>
</body>
</html>";
}

/**
 * Print on Windows (Async - Non-blocking)  
 * Method 1: rundll32 printui.dll (queues job to printer, works even offline)
 * Method 2: Firefox print dialog (UI-based fallback)
 */
function printOnWindowsAsync($printerName, $filePath) {
    $windowsPath = str_replace('/', '\\', realpath($filePath));
    $logFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pos_print_log_' . time() . '.txt';
    
    // METHOD 1: Use rundll32 with printui.dll + mshtml.dll
    // This directly queues to printer without UI, works with offline printers
    $psScript = <<<'PSCODE'
param($PrinterName, $FilePath)

# Test if file exists
if (-not (Test-Path $FilePath)) {
    Write-Error "File tidak ditemukan: $FilePath"
    exit 1
}

# Method 1: Set default printer & print with mshtml
try {
    $net = New-Object -ComObject WScript.Network
    $oldDefault = $null
    
    # Get current default printer
    try {
        $oldDefault = (Get-CimInstance Win32_Printer | Where-Object { $_.Default -eq $true }).Name
    } catch {}
    
    # Set target printer as default
    if ($PrinterName) {
        try {
            $net.SetDefaultPrinter($PrinterName)
            Start-Sleep -Milliseconds 500
        } catch {
            Write-Error "Gagal set default printer ke $PrinterName"
        }
    }
    
    # Try mshtml print with printer name now set as default
    $proc = Start-Process -FilePath "rundll32.exe" `
        -ArgumentList "mshtml.dll,PrintHTML `"$FilePath`"" `
        -Wait -PassThru -WindowStyle Hidden 2>$null
    
    Start-Sleep -Milliseconds 1000
    
    # Restore old default printer
    if ($oldDefault -and $oldDefault -ne $PrinterName) {
        try {
            $net.SetDefaultPrinter($oldDefault)
        } catch {}
    }
    
    if ($proc.ExitCode -eq 0 -or $proc.ExitCode -eq $null) {
        Write-Host "Success"
        exit 0
    }
} catch {
    # Continue to Firefox fallback
}

# Method 2: Use rundll32 printui.dll /pt (Print To printer)
try {
    $proc = Start-Process -FilePath "rundll32.exe" `
        -ArgumentList "printui.dll,PrintUIEntry /pt /n`"$PrinterName`" `"$FilePath`" `"", `
        -Wait -PassThru -WindowStyle Hidden 2>$null
    
    Start-Sleep -Milliseconds 1000
    
    if ($proc.ExitCode -eq 0 -or $proc.ExitCode -eq 259) {
        # 259 = Still running (async)
        Write-Host "Success"
        exit 0
    }
} catch {    # Continue to fallback
}

# METHOD 3: Use file association via "print" action (most compatible)
try {
    # First set default printer
    $net = New-Object -ComObject WScript.Network
    $oldDefault = $null
    
    try {
        $oldDefault = (Get-CimInstance Win32_Printer | Where-Object { $_.Default -eq $true }).Name
    } catch {}
    
    if ($PrinterName) {
        try {
            $net.SetDefaultPrinter($PrinterName)
            Start-Sleep -Milliseconds 300
        } catch {}
    }
    
    # Use file association "print" verb
    $proc = Start-Process -FilePath "$FilePath" -Verb print -WindowStyle Hidden -PassThru
    Start-Sleep -Milliseconds 2000
    
    # Restore old default
    if ($oldDefault -and $oldDefault -ne $PrinterName) {
        try {
            $net.SetDefaultPrinter($oldDefault)
        } catch {}
    }
    
    Write-Host "Success"
    exit 0
} catch {    # Continue to Firefox fallback
}

# METHOD 3: Fallback to Firefox print dialog
$firefoxPaths = @(
    "C:\Program Files\Mozilla Firefox\firefox.exe",
    "C:\Program Files (x86)\Mozilla Firefox\firefox.exe"  
)

$firefoxPath = $null
foreach ($path in $firefoxPaths) {
    if (Test-Path $path) {
        $firefoxPath = $path
        break
    }
}

if (-not $firefoxPath) {
    Write-Error "Firefox tidak ditemukan"
    exit 1
}

try {
    # METHOD 4: Firefox print dialog (last fallback)
    # Set default printer first so Firefox will default to correct printer
    $net = New-Object -ComObject WScript.Network
    $oldDefault = $null
    
    try {
        $oldDefault = (Get-CimInstance Win32_Printer | Where-Object { $_.Default -eq $true }).Name
    } catch {}
    
    if ($PrinterName) {
        try {
            $net.SetDefaultPrinter($PrinterName)
            Start-Sleep -Milliseconds 500
        } catch {}
    }
    
    # Open file in Firefox
    $fileUri = "file:///$($FilePath -replace '\\', '/')"
    $process = Start-Process -FilePath $firefoxPath -ArgumentList $fileUri, "-new-window" -PassThru
    
    # Wait for Firefox to start
    Start-Sleep -Seconds 5
    
    # Create WScript shell for keyboard automation
    $shell = New-Object -ComObject WScript.Shell
    
    # Activate Firefox window
    try {
        $shell.AppActivate("Mozilla Firefox")
        Start-Sleep -Milliseconds 500
    } catch {}
    
    # Send Ctrl+P to open print dialog
    $shell.SendKeys("^p")
    Start-Sleep -Seconds 3
    
    # Don't type printer name - it should already be selected as default
    # Just press Tab to reach Print/OK button and Enter
    $shell.SendKeys("{TAB}")
    Start-Sleep -Milliseconds 300
    $shell.SendKeys("{ENTER}")
    Start-Sleep -Seconds 3
    
    # Close Firefox
    $process.Kill() -ErrorAction SilentlyContinue
    
    # Restore old default
    if ($oldDefault -and $oldDefault -ne $PrinterName) {
        try {
            $net.SetDefaultPrinter($oldDefault)
        } catch {}
    }
    
    Write-Host "Success"
    exit 0
    
} catch {
    Write-Error $_.Exception.Message
    exit 1
}
PSCODE;

    // Save PowerShell script
    $tempPS1 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pos_print_' . time() . '_' . uniqid() . '.ps1';
    
    // Write script with UTF-8 BOM for PowerShell
    if (!file_put_contents($tempPS1, $psScript)) {
        error_log("Failed to create PS1 file: $tempPS1");
        return false;
    }
    
    // Build PowerShell command
    $psCommand = sprintf(
        'powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%s" -PrinterName "%s" -FilePath "%s"',
        $tempPS1,
        addslashes($printerName),
        $windowsPath
    );
    
    // Run in background - non-blocking
    $handle = @popen('start /B /MIN ' . $psCommand, 'r');
    if ($handle) {
        @pclose($handle);
        
        // Schedule async cleanup after 30 seconds
        $cleanupCmd = sprintf(
            'timeout /t 30 >nul 2>&1 & del /f /q "%s" 2>nul',
            $tempPS1
        );
        @popen('start /B /MIN cmd /c "' . $cleanupCmd . '"', 'r');
        
        error_log("Print job queued to '$printerName' via rundll32+PowerShell");
        return true;
    }
    
    error_log("Failed to execute PowerShell print command");
    return false;
}

/**
 * Fallback method jika Chrome/Edge tidak tersedia
 */
function printOnWindowsFallback($printerName, $filePath) {
    // Set default printer dan print file langsung
    $windowsPath = str_replace('/', '\\', $filePath);
    
    $cmd = sprintf(
        'rundll32 printui.dll,PrintUIEntry /y /n "%s" & timeout /t 1 /nobreak > nul & rundll32 mshtml.dll,PrintHTML "%s"',
        $printerName,
        $windowsPath
    );
    
    $handle = @popen('start /B cmd /c "' . $cmd . '"', 'r');
    if ($handle) {
        @pclose($handle);
        return true;
    }
    
    return false;
}

/**
 * Print on Linux (Async - Non-blocking)
 */
function printOnLinuxAsync($printerName, $filePath) {
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (!function_exists('exec') || in_array('exec', $disabled, true)) {
        return false;
    }
    // Try lp command (CUPS - common on Linux)
    // lp is 'line printer' command
    $lpCommand = sprintf(
        'lp -d "%s" "%s" 2>&1',
        escapeshellarg($printerName),
        escapeshellarg($filePath)
    );
    
    $output = null;
    $exitCode = -1;
    @exec($lpCommand, $output, $exitCode);
    
    if ($exitCode === 0) {
        return true;
    }
    
    // Fallback: Try lpr command
    $lprCommand = sprintf(
        'lpr -P "%s" "%s" 2>&1',
        escapeshellarg($printerName),
        escapeshellarg($filePath)
    );
    
    @exec($lprCommand, $output, $exitCode);
    return $exitCode === 0;
}

/**
 * Log print action to database for audit trail
 */
function logPrintAction($printerName, $printerType, $success, $error) {
    global $conn; // Access global database connection
    
    try {
        // Check if table exists first
        $tableCheck = $conn->query("SHOW TABLES LIKE 'print_logs'");
        if (!$tableCheck || $tableCheck->num_rows == 0) {
            // Table doesn't exist - create it
            $createSQL = <<<SQL
            CREATE TABLE IF NOT EXISTS `print_logs` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `tenant_id` INT NOT NULL,
                `store_id` INT NOT NULL,
                `username` VARCHAR(100) NOT NULL,
                `printer_name` VARCHAR(255) NOT NULL,
                `printer_type` VARCHAR(20) NOT NULL COMMENT 'small or large',
                `success` TINYINT(1) DEFAULT 1,
                `error_message` TEXT,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_pl_tenant_store` (`tenant_id`, `store_id`),
                INDEX `idx_username` (`username`),
                INDEX `idx_printer` (`printer_name`),
                INDEX `idx_date` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL;
            
            @$conn->query($createSQL);
        }
        
        if (!function_exists('getCurrentTenantId')) {
            @require_once __DIR__ . '/../helpers/tenant_helper.php';
        }
        $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
        $sid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0;
        if ($tid <= 0 || $sid <= 0) {
            return;
        }

        // Log the print action
        $stmt = $conn->prepare(
            "INSERT INTO print_logs (tenant_id, store_id, username, printer_name, printer_type, success, error_message, created_at) 
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        
        if ($stmt) {
            $username = $_SESSION['username'] ?? 'anonymous';
            $success_int = $success ? 1 : 0;
            $errorMsg = $error ?: NULL;
            
            $stmt->bind_param('iisssis', $tid, $sid, $username, $printerName, $printerType, $success_int, $errorMsg);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Exception $e) {
        // Silently fail logging - don't break main functionality
        error_log('Print log error: ' . $e->getMessage());
    }
}
?>
