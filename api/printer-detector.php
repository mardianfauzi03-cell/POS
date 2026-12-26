<?php
/**
 * Printer Detector - Detect installed printers on system
 * Support Windows & Linux
 */

// Clean output buffer and set headers
if (ob_get_level()) {
    ob_clean();
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Suppress PHP warnings/notices
error_reporting(E_ERROR);
ini_set('display_errors', '0');

@session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/tenant_helper.php';
require_once __DIR__ . '/../helpers/menu_access_helper.php';
$__pdAuthed = false;
$__pdTenantId = 0;
$__pdStoreId = 0;
if (!empty($_SESSION['loggedin'])) {
    $__pdTenantId = requireValidTenantContext(true);
    $__pdStoreId = (int)getCurrentStoreId();
    if ($__pdTenantId > 0 && $__pdStoreId > 0) {
        $__pdRole = strtolower((string)($_SESSION['role'] ?? ''));
        $__pdUid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
        if ($__pdRole === 'admin') {
            $__pdAuthed = true;
        } else {
            ensureUserMenuAccessTable($conn);
            $__pdMap = getUserAllowedMenuMap($conn, $__pdUid, $__pdRole);
            if (!canUserAccessMenu($__pdMap, 'settings', $__pdRole)) {
                http_response_code(403);
                die(json_encode(['success' => false, 'error' => 'Akses pengaturan printer ditolak']));
            }
            $__pdAuthed = true;
        }
    }
}
if (!$__pdAuthed) {
    $__hdrTok = trim((string)($_SERVER['HTTP_X_POS_PRINT_TOKEN'] ?? ($_POST['print_token'] ?? '')));
    if ($__hdrTok !== '') {
        $__tokStmt = @$conn->prepare("SELECT tenant_id, store_id, print_api_token FROM pengaturan WHERE print_api_token = ? AND tenant_id > 0 AND store_id > 0 LIMIT 1");
        if ($__tokStmt) {
            $__tokStmt->bind_param('s', $__hdrTok);
            $__tokStmt->execute();
            $__r = $__tokStmt->get_result()->fetch_assoc();
            $__tokStmt->close();
            if ($__r && hash_equals((string)$__r['print_api_token'], $__hdrTok)) {
                $__pdAuthed = true;
                $__pdTenantId = (int)$__r['tenant_id'];
                $__pdStoreId = (int)$__r['store_id'];
            }
        }
    }
}
if (!$__pdAuthed) {
    http_response_code(401);
    die(json_encode(['success' => false, 'error' => 'Unauthorized']));
}

$osType = strtolower(php_uname('s'));
$isWindows = strpos($osType, 'windows') !== false;
$isLinux = strpos($osType, 'linux') !== false;

$printers = [];
$error = '';

try {
    if ($isWindows) {
        $printers = detectWindowsPrinters();
    } elseif ($isLinux) {
        $printers = detectLinuxPrinters();
    } else {
        $error = 'Unsupported operating system: ' . $osType;
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}

// Add fallback printers if none found
if (empty($printers) && empty($error)) {
    $printers = [
        'Microsoft Print to PDF',
        'EPSON TM-T82',
        'EPSON TM-U220',
        'Brother',
        'Canon PIXMA',
        'HP LaserJet'
    ];
}

// Output JSON and exit immediately
die(json_encode([
    'success' => empty($error),
    'printers' => $printers,
    'os' => $osType,
    'error' => $error ?: null
]));

/**
 * Detect printers on Windows
 */
function detectWindowsPrinters() {
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (!function_exists('exec') || in_array('exec', $disabled, true)) {
        return [];
    }
    $printers = [];
    
    // Method 1: WMI Query (PowerShell)
    $psCommand = 'powershell -Command "Get-WmiObject Win32_Printer | Select-Object -ExpandProperty Name"';
    $output = [];
    @exec($psCommand, $output);
    
    if (!empty($output)) {
        foreach ($output as $printer) {
            $printer = trim($printer);
            if (!empty($printer)) {
                $printers[] = $printer;
            }
        }
    }
    
    // Method 2: Registry Query (fallback)
    if (empty($printers)) {
        $regCommand = 'reg query "HKEY_CURRENT_USER\\Printers\\Connections" /s';
        $output = [];
        @exec($regCommand, $output);
        
        foreach ($output as $line) {
            if (preg_match('/PrinterName\s*REG_SZ\s*(.+)/', $line, $matches)) {
                $printer = trim($matches[1]);
                if (!empty($printer) && !in_array($printer, $printers)) {
                    $printers[] = $printer;
                }
            }
        }
    }
    
    return array_values(array_unique($printers));
}

/**
 * Detect printers on Linux
 */
function detectLinuxPrinters() {
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (!function_exists('exec') || in_array('exec', $disabled, true)) {
        return [];
    }
    $printers = [];
    
    // Method 1: CUPS lpstat
    $output = [];
    @exec('lpstat -p -d 2>/dev/null', $output);
    
    foreach ($output as $line) {
        // Parse "printer printer-name is idle..."
        if (preg_match('/printer\s+([^\s]+)/', $line, $matches)) {
            $printer = trim($matches[1]);
            if (!empty($printer) && !in_array($printer, $printers)) {
                $printers[] = $printer;
            }
        }
    }
    
    // Method 2: /etc/cups/printers.conf
    if (empty($printers) && file_exists('/etc/cups/printers.conf')) {
        $content = file_get_contents('/etc/cups/printers.conf');
        if (preg_match_all('/<Printer\s+([^\s>]+)/', $content, $matches)) {
            foreach ($matches[1] as $printer) {
                $printer = trim($printer);
                if (!empty($printer) && !in_array($printer, $printers)) {
                    $printers[] = $printer;
                }
            }
        }
    }
    
    return array_values(array_unique($printers));
}
?>
