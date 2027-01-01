<?php
/**
 * Print Jobs Queue, Silent Winspool/LAN ESC-POS Dispatcher & Printer Status API
 * Mendukung desktop Windows (Winspool RAW ESC/POS + HTML fallback) dan Android (Scenario A & B).
 */

error_reporting(0);
ini_set('display_errors', '0');

ob_start();
@session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/feature_migration_helper.php';
require_once __DIR__ . '/../helpers/printer_helper.php';
require_once __DIR__ . '/../helpers/receipt_formatter.php';
require_once __DIR__ . '/../helpers/android_printer_helper.php';

ensureTaxBundlePrintSchema($conn);

if (empty($_SESSION['__print_jobs_ext_schema'])) {
    $jtCol = @$conn->query("SHOW COLUMNS FROM print_jobs LIKE 'job_type'");
    if ($jtCol && ($jtRow = $jtCol->fetch_assoc())) {
        if (stripos((string)($jtRow['Type'] ?? ''), 'enum(') !== false) {
            @$conn->query("ALTER TABLE print_jobs MODIFY COLUMN job_type VARCHAR(30) NOT NULL DEFAULT 'receipt'");
        }
    }
    $nsCol = @$conn->query("SHOW COLUMNS FROM print_jobs LIKE 'nomor_struk'");
    if ($nsCol && ($nsRow = $nsCol->fetch_assoc())) {
        if (preg_match('/varchar\((\d+)\)/i', (string)($nsRow['Type'] ?? ''), $m) && (int)$m[1] < 64) {
            @$conn->query("ALTER TABLE print_jobs MODIFY COLUMN nomor_struk VARCHAR(64) NOT NULL DEFAULT ''");
        }
    }
    $_SESSION['__print_jobs_ext_schema'] = true;
}

if (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

function pj_send($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

set_exception_handler(function ($e) {
    pj_send(['success' => false, 'status' => 'failed', 'error' => 'Server print error: ' . $e->getMessage()], 500);
});

// Strict Authentication: Session login OR valid print_api_token (per store)
require_once __DIR__ . '/../helpers/tenant_helper.php';
require_once __DIR__ . '/../helpers/store_helper.php';
$isSessionAuthed = (!empty($_SESSION['loggedin']));
$headerToken = trim((string)($_SERVER['HTTP_X_POS_PRINT_TOKEN'] ?? ($_POST['print_token'] ?? '')));
$isTokenAuthed = false;
$settings = [];
$tenantId = 0;
$storeId = 0;

if ($isSessionAuthed) {
    $tenantId = requireValidTenantContext(true);
    $storeId = (int)getCurrentStoreId();
    if ($storeId <= 0) {
        pj_send(['success' => false, 'error' => 'Konteks toko aktif tidak valid'], 403);
    }
    $settings = getStoreSettings($conn);
} elseif ($headerToken !== '') {
    $tokStmt = @$conn->prepare("SELECT * FROM pengaturan WHERE print_api_token = ? AND tenant_id > 0 AND store_id > 0 LIMIT 1");
    if ($tokStmt) {
        $tokStmt->bind_param('s', $headerToken);
        $tokStmt->execute();
        $tokRow = $tokStmt->get_result()->fetch_assoc();
        $tokStmt->close();
        if ($tokRow && hash_equals((string)$tokRow['print_api_token'], $headerToken)) {
            $settings = $tokRow;
            $tenantId = (int)$tokRow['tenant_id'];
            $storeId = (int)$tokRow['store_id'];
            $isTokenAuthed = true;
        }
    }
}

if ((!$isSessionAuthed && !$isTokenAuthed) || $tenantId <= 0 || $storeId <= 0) {
    pj_send(['success' => false, 'error' => 'Unauthorized: Login atau token print tidak valid'], 401);
}

// Helper: Dispatch raw ESC/POS bytes to Windows Printer via winspool.Drv
function dispatchRawEscPosWindows($printerName, $rawBinary) {
    if (!isWindowsOs() || !canExecuteShellCommand('exec')) {
        return ['ok' => false, 'error' => 'Print Spooler Windows tidak tersedia pada server Linux/cloud hosting. Gunakan Printer LAN/Wi-Fi atau Android Print Bridge.'];
    }
    $printerName = trim((string)$printerName);
    if ($printerName === '') {
        return ['ok' => false, 'error' => 'Nama printer Windows belum dipilih'];
    }
    if (!preg_match('/^[a-zA-Z0-9\s\-_\.:()\/\\\\]+$/', $printerName)) {
        return ['ok' => false, 'error' => 'Nama printer mengandung karakter tidak valid'];
    }

    $tmpDir = sys_get_temp_dir();
    $binFile = $tmpDir . DIRECTORY_SEPARATOR . 'pos_escpos_' . time() . '_' . uniqid() . '.bin';
    $psFile = $tmpDir . DIRECTORY_SEPARATOR . 'pos_raw_' . time() . '_' . uniqid() . '.ps1';

    if (file_put_contents($binFile, $rawBinary) === false) {
        return ['ok' => false, 'error' => 'Gagal menulis file buffer ESC/POS sementara'];
    }

    $psPrinter = str_replace("'", "''", $printerName);
    $psBin = str_replace("'", "''", $binFile);

    $psCode = <<<PS1
\$ErrorActionPreference = 'Stop'
Add-Type -TypeDefinition @"
using System;
using System.IO;
using System.Runtime.InteropServices;

public class PosRawPrinter {
    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Ansi)]
    public class DOCINFOA {
        [MarshalAs(UnmanagedType.LPStr)] public string pDocName;
        [MarshalAs(UnmanagedType.LPStr)] public string pOutputFile;
        [MarshalAs(UnmanagedType.LPStr)] public string pDataType;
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
    public static extern bool WritePrinter(IntPtr hPrinter, IntPtr pBytes, int dwCount, out int dwWritten);

    public static bool SendFile(string printerName, string filePath, out string errMsg) {
        errMsg = "";
        byte[] bytes = File.ReadAllBytes(filePath);
        IntPtr hPrinter = IntPtr.Zero;
        if (!OpenPrinter(printerName, out hPrinter, IntPtr.Zero)) {
            errMsg = "OpenPrinter failed (" + Marshal.GetLastWin32Error() + ") for " + printerName;
            return false;
        }
        try {
            DOCINFOA di = new DOCINFOA();
            di.pDocName = "POS Receipt";
            di.pDataType = "RAW";
            if (!StartDocPrinter(hPrinter, 1, di)) {
                errMsg = "StartDocPrinter failed (" + Marshal.GetLastWin32Error() + ")";
                return false;
            }
            try {
                if (!StartPagePrinter(hPrinter)) {
                    errMsg = "StartPagePrinter failed (" + Marshal.GetLastWin32Error() + ")";
                    return false;
                }
                try {
                    IntPtr pUnmanaged = Marshal.AllocCoTaskMem(bytes.Length);
                    try {
                        Marshal.Copy(bytes, 0, pUnmanaged, bytes.Length);
                        int written = 0;
                        if (!WritePrinter(hPrinter, pUnmanaged, bytes.Length, out written)) {
                            errMsg = "WritePrinter failed (" + Marshal.GetLastWin32Error() + ")";
                            return false;
                        }
                    } finally {
                        Marshal.FreeCoTaskMem(pUnmanaged);
                    }
                } finally {
                    EndPagePrinter(hPrinter);
                }
            } finally {
                EndDocPrinter(hPrinter);
            }
            return true;
        } finally {
            ClosePrinter(hPrinter);
        }
    }
}
"@
\$err = ""
\$ok = [PosRawPrinter]::SendFile('{$psPrinter}', '{$psBin}', [ref]\$err)
if (-not \$ok) {
    Write-Error \$err
    exit 1
}
Write-Output "PRINT_RAW_OK"
PS1;

    file_put_contents($psFile, $psCode);
    $cmd = 'powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File ' . escapeshellarg($psFile) . ' 2>&1';
    $out = [];
    $rc = 1;
    @exec($cmd, $out, $rc);
    @unlink($binFile);
    @unlink($psFile);

    $outText = trim(implode("\n", $out));
    if ($rc === 0 && strpos($outText, 'PRINT_RAW_OK') !== false) {
        return ['ok' => true, 'message' => 'Printed RAW ESC/POS to ' . $printerName];
    }

    return ['ok' => false, 'error' => $outText ?: 'Gagal mengirim data RAW ke printer Windows'];
}

// Helper: Dispatch raw ESC/POS bytes to LAN/Wi-Fi TCP Printer (port 9100)
function dispatchRawEscPosLan($ip, $port, $rawBinary) {
    $ip = trim((string)$ip);
    $port = max(1, min(65535, (int)$port));
    if ($ip === '') {
        return ['ok' => false, 'error' => 'IP Printer LAN/Wi-Fi belum diatur'];
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return ['ok' => false, 'error' => 'Format IP Printer LAN/Wi-Fi tidak valid'];
    }
    // Blokir loopback, link-local (169.254.x.x / fe80::), dan unspecified address untuk mencegah SSRF
    if (
        $ip === '0.0.0.0' ||
        $ip === '::' ||
        $ip === '::1' ||
        strpos($ip, '127.') === 0 ||
        strpos($ip, '169.254.') === 0 ||
        stripos($ip, 'fe80:') === 0
    ) {
        return ['ok' => false, 'error' => 'Alamat IP loopback/link-local tidak diizinkan untuk printer LAN'];
    }
    $errno = 0;
    $errstr = '';
    $fp = @fsockopen($ip, $port, $errno, $errstr, 3.0);
    if (!$fp) {
        return ['ok' => false, 'error' => "Printer jaringan {$ip}:{$port} offline/tidak terjangkau ($errstr)"];
    }
    stream_set_timeout($fp, 3);
    $written = @fwrite($fp, $rawBinary);
    @fclose($fp);
    if ($written === false || $written < strlen($rawBinary)) {
        return ['ok' => false, 'error' => "Gagal mengirim seluruh data cetak ke {$ip}:{$port}"];
    }
    return ['ok' => true, 'message' => "Printed via LAN {$ip}:{$port}"];
}

function logToPrintLogs($conn, $tenantId, $storeId, $username, $printerName, $printerType, $success, $errorMsg) {
    $tid = (int)$tenantId;
    $sid = (int)$storeId;
    if ($tid <= 0 || $sid <= 0) {
        return;
    }
    $sInt = $success ? 1 : 0;
    $stmt = @$conn->prepare("INSERT INTO print_logs (tenant_id, store_id, username, printer_name, printer_type, success, error_message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
    if ($stmt) {
        $stmt->bind_param('iisssis', $tid, $sid, $username, $printerName, $printerType, $sInt, $errorMsg);
        $stmt->execute();
        $stmt->close();
    }
}

$rawInput = json_decode(file_get_contents('php://input'), true);
if (!is_array($rawInput)) {
    $rawInput = [];
}
$action = $_REQUEST['action'] ?? ($rawInput['action'] ?? 'status');
$username = (string)($_SESSION['username'] ?? 'API');
$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

// Expire stale Android Bluetooth leases into uncertain automatically (scoped to active tenant & store)
$staleStmt = @$conn->prepare("UPDATE print_jobs SET status = 'uncertain', uncertain_reason = COALESCE(NULLIF(uncertain_reason,''), 'Waktu konfirmasi cetak habis (koneksi Android terputus saat proses).'), updated_at = NOW() WHERE tenant_id = ? AND store_id = ? AND target_mode = 'android_bluetooth' AND status = 'processing' AND leased_until IS NOT NULL AND leased_until < NOW()");
if ($staleStmt) {
    $staleStmt->bind_param('ii', $tenantId, $storeId);
    @$staleStmt->execute();
    $staleStmt->close();
}

if ($action === 'status') {
    $reqDeviceUid = androidPrinterSanitizeDeviceUid($_REQUEST['device_uid'] ?? ($rawInput['device_uid'] ?? ''));
    $terminalKey = androidPrinterSanitizeTerminalKey($_REQUEST['terminal_key'] ?? ($rawInput['terminal_key'] ?? ''));
    $effective = resolveEffectiveSalesPrinter($settings);
    $installed = getWindowsInstalledPrintersList();
    $printerName = $effective['printer_name'];
    $isInstalled = false;
    foreach ($installed as $inst) {
        if ($printerName !== '' && strcasecmp($inst, $printerName) === 0) {
            $isInstalled = true;
            break;
        }
    }
    $lanIp = trim((string)($settings['lan_printer_ip'] ?? ''));
    $lanPort = (int)($settings['lan_printer_port'] ?? 9100);
    $lanReachable = false;
    if ($lanIp !== '') {
        $fp = @fsockopen($lanIp, $lanPort, $e1, $e2, 1.0);
        if ($fp) {
            $lanReachable = true;
            @fclose($fp);
        }
    }

    $recentJobs = [];
    $jStmt = @$conn->prepare("SELECT id, job_uid, nomor_struk, job_type, status, target_mode, printer_name, printer_address, printer_protocol, device_uid, copies, retry_count, is_reprint, error_message, uncertain_reason, created_at, completed_at FROM print_jobs WHERE tenant_id = ? AND store_id = ? ORDER BY id DESC LIMIT 15");
    if ($jStmt) {
        $jStmt->bind_param('ii', $tenantId, $storeId);
        $jStmt->execute();
        $jRes = $jStmt->get_result();
        while ($jRes && ($jr = $jRes->fetch_assoc())) $recentJobs[] = $jr;
        $jStmt->close();
    }

    $btDevices = [];
    $btStmt = @$conn->prepare("SELECT * FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND pairing_status = 'paired' AND revoked_at IS NULL ORDER BY last_seen_at DESC, id DESC LIMIT 20");
    if ($btStmt) {
        $btStmt->bind_param('ii', $tenantId, $storeId);
        $btStmt->execute();
        $btRes = $btStmt->get_result();
        while ($btRes && ($br = $btRes->fetch_assoc())) {
            $btDevices[] = androidPrinterFormatPublicDevice($br);
        }
        $btStmt->close();
    }
    $btResolved = androidPrinterResolveTargetDevice($conn, $reqDeviceUid, $terminalKey, $userId, $tenantId, $storeId);

    pj_send([
        'success' => true,
        'print_service_online' => true,
        'os' => php_uname('s'),
        'printer_name' => $printerName,
        'printer_installed' => $isInstalled,
        'installed_printers' => $installed,
        'lan_printer_ip' => $lanIp,
        'lan_printer_port' => $lanPort,
        'lan_reachable' => $lanReachable,
        'print_mode' => $settings['print_mode'] ?? 'auto',
        'print_after_sale' => (int)($settings['print_after_sale'] ?? 1),
        'print_copies' => max(1, (int)($settings['print_copies'] ?? 1)),
        'paper_width' => (int)($settings['kertas_print_width'] ?? ($effective['paper_size'] ?? 58)),
        'auto_cut_thermal' => (int)($settings['auto_cut_thermal'] ?? 0),
        'android_print_strategy' => $settings['android_print_strategy'] ?? 'server_bridge',
        'android_bridge_url' => $settings['android_bridge_url'] ?? '',
        'android_bluetooth_device' => $btResolved['ok'] ? androidPrinterFormatPublicDevice($btResolved['device']) : null,
        'android_bluetooth_devices' => $btDevices,
        'android_bluetooth_error' => $btResolved['ok'] ? null : ($btResolved['error'] ?? null),
        'recent_jobs' => $recentJobs
    ]);
}

if ($action === 'job_status') {
    $jobUid = trim((string)($_REQUEST['job_uid'] ?? ($rawInput['job_uid'] ?? '')));
    if ($jobUid === '') {
        pj_send(['success' => false, 'error' => 'job_uid wajib diisi'], 400);
    }
    $jStmt = $conn->prepare("SELECT id, job_uid, nomor_struk, job_type, status, target_mode, printer_name, printer_address, printer_protocol, device_uid, error_message, uncertain_reason, created_at, updated_at, completed_at FROM print_jobs WHERE job_uid = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    $jStmt->bind_param('sii', $jobUid, $tenantId, $storeId);
    $jStmt->execute();
    $job = $jStmt->get_result()->fetch_assoc();
    $jStmt->close();
    if (!$job) {
        pj_send(['success' => false, 'error' => 'Print job tidak ditemukan'], 404);
    }
    pj_send([
        'success' => true,
        'job_uid' => $job['job_uid'],
        'nomor_struk' => $job['nomor_struk'],
        'job_type' => $job['job_type'],
        'status' => $job['status'],
        'target_mode' => $job['target_mode'],
        'printer_name' => $job['printer_name'],
        'printer_address' => $job['printer_address'],
        'printer_protocol' => $job['printer_protocol'],
        'device_uid' => $job['device_uid'],
        'error_message' => $job['error_message'],
        'uncertain_reason' => $job['uncertain_reason'],
        'completed_at' => $job['completed_at']
    ]);
}

if ($action === 'enqueue_and_print') {
    $nomorStruk = trim((string)($rawInput['nomor_struk'] ?? ($_POST['nomor_struk'] ?? '')));
    $docRef = trim((string)($rawInput['doc_ref'] ?? ($rawInput['document_ref'] ?? ($_POST['doc_ref'] ?? $nomorStruk))));
    $docData = is_array($rawInput['doc_data'] ?? null) ? $rawInput['doc_data'] : [];
    $allowedJobTypes = ['receipt', 'test', 'reprint', 'purchase', 'po', 'delivery', 'retur', 'piutang', 'shift', 'setoran', 'report', 'label'];
    $requestedJobType = strtolower(trim((string)($rawInput['job_type'] ?? 'receipt')));
    $jobType = in_array($requestedJobType, $allowedJobTypes, true) ? $requestedJobType : 'receipt';
    if ($nomorStruk === '' && $docRef !== '' && in_array($jobType, ['purchase', 'po', 'delivery', 'retur', 'piutang', 'shift', 'setoran', 'report', 'label'], true)) {
        $nomorStruk = strtoupper($jobType) . '-' . substr(preg_replace('/[^A-Za-z0-9\-_]/', '', $docRef), 0, 40);
    }
    $clientDevice = trim((string)($rawInput['client_device'] ?? 'desktop'));
    $reqDeviceUid = androidPrinterSanitizeDeviceUid($rawInput['device_uid'] ?? '');
    $terminalKey = androidPrinterSanitizeTerminalKey($rawInput['terminal_key'] ?? '');
    $isReprint = ($jobType === 'reprint') ? 1 : 0;

    $effective = resolveEffectiveSalesPrinter($settings);
    $strategy = (string)($settings['android_print_strategy'] ?? 'server_bridge');
    $lanIp = trim((string)($settings['lan_printer_ip'] ?? ''));
    $lanPort = (int)($settings['lan_printer_port'] ?? 9100);

    // Resolve target execution mode
    $requestedMode = trim((string)($rawInput['target_mode'] ?? ''));
    if ($requestedMode === 'android_bluetooth' || $strategy === 'android_bluetooth') {
        $targetMode = 'android_bluetooth';
    } elseif ($clientDevice === 'android' && $strategy === 'android_bridge') {
        $targetMode = 'android_bridge';
    } elseif ($strategy === 'lan_tcp' || $lanIp !== '') {
        $targetMode = 'lan_tcp';
    } else {
        $targetMode = 'server_spooler';
    }

    // Resolve per-device Android Bluetooth printer when targetMode is android_bluetooth
    $btDevice = null;
    if ($targetMode === 'android_bluetooth') {
        $btResolved = androidPrinterResolveTargetDevice($conn, $reqDeviceUid, $terminalKey, $userId, $tenantId, $storeId);
        if (!$btResolved['ok']) {
            pj_send([
                'success' => false,
                'status' => 'failed',
                'target_mode' => 'android_bluetooth',
                'error' => $btResolved['error'] ?? 'Perangkat Android Bluetooth Printer belum terhubung.'
            ], 409);
        }
        $btDevice = $btResolved['device'];
        $btOnline = function_exists('androidPrinterIsDeviceOnline') ? androidPrinterIsDeviceOnline($btDevice, 45) : true;
        if (!$btOnline) {
            pj_send([
                'success' => false,
                'status' => 'failed',
                'target_mode' => 'android_bluetooth',
                'device_uid' => $btDevice['device_uid'],
                'error' => 'Aplikasi Android Bluetooth Printer (' . ($btDevice['device_name'] ?: $btDevice['device_uid']) . ') sedang offline. Buka aplikasi printer di HP Android terlebih dahulu.'
            ], 409);
        }
        if (($btDevice['connection_status'] ?? '') !== 'connected') {
            pj_send([
                'success' => false,
                'status' => 'failed',
                'target_mode' => 'android_bluetooth',
                'device_uid' => $btDevice['device_uid'],
                'error' => 'HP Android (' . ($btDevice['device_name'] ?: $btDevice['device_uid']) . ') belum terhubung ke printer Bluetooth. Buka aplikasi POS Universal Bluetooth Printer lalu hubungkan printer.'
            ], 409);
        }
    }

    $printerName = $btDevice
        ? trim((string)($btDevice['printer_name'] ?: ($btDevice['device_name'] ?: 'Android Bluetooth')))
        : trim((string)($rawInput['printer_name'] ?? $effective['printer_name']));
    $paperWidth = $btDevice
        ? (int)($rawInput['paper_width'] ?? ($btDevice['paper_width'] ?: ($settings['kertas_print_width'] ?? 58)))
        : (int)($rawInput['paper_width'] ?? ($settings['kertas_print_width'] ?? ($effective['paper_size'] ?? 58)));
    $copies = max(1, min(5, (int)($rawInput['copies'] ?? ($settings['print_copies'] ?? 1))));
    $autoCut = $btDevice
        ? ((int)($btDevice['auto_cut'] ?? 0) === 1)
        : ((int)($settings['auto_cut_thermal'] ?? 0) === 1);

    // Deterministic UID scoped to tenant & store prevents accidental double print & cross-tenant collision
    $jobUid = ($jobType === 'receipt' && $nomorStruk !== '')
        ? ("auto_t{$tenantId}_s{$storeId}_" . preg_replace('/[^a-zA-Z0-9_-]/', '', $nomorStruk))
        : ($jobType . "_t{$tenantId}_s{$storeId}_" . ($nomorStruk !== '' ? preg_replace('/[^a-zA-Z0-9_-]/', '', $nomorStruk) : 'test') . '_' . bin2hex(random_bytes(4)));

    if ($jobType === 'receipt' && $nomorStruk !== '') {
        $chk = $conn->prepare("SELECT id, job_uid, status, error_message, uncertain_reason FROM print_jobs WHERE job_uid = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        $chk->bind_param('sii', $jobUid, $tenantId, $storeId);
        $chk->execute();
        $exJob = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($exJob && in_array($exJob['status'], ['queued', 'processing', 'success', 'uncertain'], true)) {
            if ($exJob['status'] === 'uncertain') {
                pj_send([
                    'success' => false,
                    'deduplicated' => true,
                    'uncertain' => true,
                    'job_uid' => $exJob['job_uid'],
                    'status' => 'uncertain',
                    'error' => $exJob['uncertain_reason'] ?: 'Status cetak sebelumnya belum pasti (terputus saat kirim). Periksa struk fisik sebelum menekan Cetak Ulang Manual.'
                ], 409);
            }
            pj_send([
                'success' => true,
                'deduplicated' => true,
                'queued_for_device' => ($targetMode === 'android_bluetooth' && in_array($exJob['status'], ['queued', 'processing'], true)),
                'job_uid' => $exJob['job_uid'],
                'status' => $exJob['status'],
                'message' => 'Cetak otomatis sudah tercatat (' . $exJob['status'] . '), dicegah dari cetak ganda.'
            ]);
        }
    } elseif ($jobType === 'reprint' && $nomorStruk !== '' && empty($rawInput['confirm_reprint_uncertain'])) {
        $uChk = $conn->prepare("SELECT job_uid, uncertain_reason FROM print_jobs WHERE tenant_id = ? AND store_id = ? AND nomor_struk = ? AND status = 'uncertain' ORDER BY id DESC LIMIT 1");
        if ($uChk) {
            $uChk->bind_param('iis', $tenantId, $storeId, $nomorStruk);
            $uChk->execute();
            $uncJob = $uChk->get_result()->fetch_assoc();
            $uChk->close();
            if ($uncJob) {
                pj_send([
                    'success' => false,
                    'uncertain' => true,
                    'job_uid' => $uncJob['job_uid'],
                    'status' => 'uncertain',
                    'error' => $uncJob['uncertain_reason'] ?: 'Terdapat percobaan cetak sebelumnya yang statusnya belum pasti. Periksa kertas struk sebelum mencetak ulang.'
                ], 409);
            }
        }
    }

    if (!in_array((int)$paperWidth, [50, 53, 58, 65, 80], true)) {
        $pw = (int)$paperWidth;
        if ($pw <= 51) { $paperWidth = 50; }
        elseif ($pw <= 55) { $paperWidth = 53; }
        elseif ($pw <= 61) { $paperWidth = 58; }
        elseif ($pw <= 72) { $paperWidth = 65; }
        else { $paperWidth = 80; }
    }

    // Build ESC/POS binary using unified helpers/receipt_formatter.php
    if ($jobType === 'test') {
        $rawEscPos = buildEscPosTestBinary($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'), $printerName ?: ($lanIp ?: 'Default'), $paperWidth, $autoCut);
    } elseif (in_array($jobType, ['purchase', 'po', 'delivery', 'retur', 'piutang', 'shift', 'setoran', 'report', 'label'], true)) {
        $rawEscPos = buildEscPosDocumentBinary($conn, $jobType, $docRef, $settings, $docData, $paperWidth, $copies, $autoCut);
        if (!$rawEscPos) {
            pj_send(['success' => false, 'error' => 'Data dokumen cetak (' . $jobType . ') tidak ditemukan atau kosong'], 404);
        }
    } else {
        if ($nomorStruk === '') {
            pj_send(['success' => false, 'error' => 'Nomor struk wajib diisi'], 400);
        }
        $receiptData = getStructuredReceiptData($conn, $nomorStruk);
        if (!$receiptData) {
            pj_send(['success' => false, 'error' => 'Data transaksi untuk struk ' . $nomorStruk . ' tidak ditemukan'], 404);
        }
        $rawEscPos = buildEscPosReceiptBinary($receiptData, $paperWidth, $copies, $autoCut);
    }

    $escposB64 = base64_encode($rawEscPos);
    $initialStatus = ($targetMode === 'android_bluetooth') ? 'queued' : 'processing';
    $btDeviceId = $btDevice ? (int)$btDevice['id'] : null;
    $btDeviceUid = $btDevice ? (string)$btDevice['device_uid'] : null;
    $btAddr = $btDevice ? (string)($btDevice['printer_address'] ?? '') : null;
    $btProto = $btDevice ? (string)($btDevice['printer_protocol'] ?? 'classic_spp') : null;

    // Insert or update print_job (scoped to tenant_id & store_id)
    $ins = $conn->prepare("INSERT INTO print_jobs
        (tenant_id, store_id, job_uid, nomor_struk, job_type, status, target_mode, printer_name, printer_address, printer_protocol, paper_width, copies, payload_escpos, is_reprint, requested_by, requested_username, client_device, device_id, device_uid)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            status = VALUES(status),
            target_mode = VALUES(target_mode),
            printer_name = VALUES(printer_name),
            printer_address = VALUES(printer_address),
            printer_protocol = VALUES(printer_protocol),
            paper_width = VALUES(paper_width),
            copies = VALUES(copies),
            payload_escpos = VALUES(payload_escpos),
            client_device = VALUES(client_device),
            device_id = VALUES(device_id),
            device_uid = VALUES(device_uid),
            lease_token = NULL,
            leased_until = NULL,
            retry_count = retry_count + 1,
            error_message = NULL,
            uncertain_reason = NULL,
            updated_at = NOW()");
    $pwStr = (string)$paperWidth;
    $ins->bind_param(
        'iisssssssssisiissis',
        $tenantId,
        $storeId,
        $jobUid,
        $nomorStruk,
        $jobType,
        $initialStatus,
        $targetMode,
        $printerName,
        $btAddr,
        $btProto,
        $pwStr,
        $copies,
        $escposB64,
        $isReprint,
        $userId,
        $username,
        $clientDevice,
        $btDeviceId,
        $btDeviceUid
    );
    $ins->execute();
    $ins->close();

    androidPrinterAuditLog($conn, 'job_enqueued', $btDeviceId, $btDeviceUid, $userId, $jobUid, 'mode=' . $targetMode . ' type=' . $jobType, $tenantId, $storeId);

    // If Android Bluetooth Printer mode, queue securely for target phone to claim via HTTPS API
    if ($targetMode === 'android_bluetooth') {
        pj_send([
            'success' => true,
            'queued_for_device' => true,
            'job_uid' => $jobUid,
            'status' => 'queued',
            'target_mode' => 'android_bluetooth',
            'device_uid' => $btDeviceUid,
            'device_name' => (string)($btDevice['device_name'] ?? ''),
            'printer_name' => $printerName,
            'printer_protocol' => $btProto,
            'paper_width' => $paperWidth,
            'copies' => $copies,
            'message' => 'Antrean cetak dikirim ke HP Android (' . ($btDevice['device_name'] ?: $printerName) . ').'
        ]);
    }

    // If Windows QZ Tray mode requested from Windows desktop browser, return Base64 ESC/POS payload to client
    if ($targetMode === 'windows_qz') {
        pj_send([
            'success' => true,
            'dispatch_to_qz_tray' => true,
            'job_uid' => $jobUid,
            'status' => 'processing',
            'target_mode' => 'windows_qz',
            'printer_name' => $printerName,
            'escpos_base64' => $escposB64,
            'paper_width' => $paperWidth,
            'copies' => $copies
        ]);
    }

    // If android_bridge mode requested from Android client, return Base64 payload to client to forward to Android Bridge app
    if ($targetMode === 'android_bridge') {
        pj_send([
            'success' => true,
            'dispatch_to_client_bridge' => true,
            'job_uid' => $jobUid,
            'status' => 'processing',
            'target_mode' => 'android_bridge',
            'bridge_url' => $settings['android_bridge_url'] ?? 'http://127.0.0.1:9191/print',
            'escpos_base64' => $escposB64,
            'paper_width' => $paperWidth,
            'copies' => $copies
        ]);
    }

    // Dispatch server-side directly (Scenario B Windows Spooler OR LAN TCP 9100)
    $dispatch = ($targetMode === 'lan_tcp')
        ? dispatchRawEscPosLan($lanIp, $lanPort, $rawEscPos)
        : dispatchRawEscPosWindows($printerName, $rawEscPos);

    if ($dispatch['ok']) {
        $up = $conn->prepare("UPDATE print_jobs SET status = 'success', error_message = NULL, completed_at = NOW() WHERE job_uid = ? AND tenant_id = ? AND store_id = ?");
        $up->bind_param('sii', $jobUid, $tenantId, $storeId);
        $up->execute();
        $up->close();
        logToPrintLogs($conn, $tenantId, $storeId, $username, $printerName ?: $lanIp, 'small', true, '');

        pj_send([
            'success' => true,
            'job_uid' => $jobUid,
            'status' => 'success',
            'target_mode' => $targetMode,
            'printer' => $printerName ?: ($lanIp . ':' . $lanPort),
            'message' => $dispatch['message']
        ]);
    } else {
        $err = $dispatch['error'] ?? 'Gagal mencetak';
        $up = $conn->prepare("UPDATE print_jobs SET status = 'failed', error_message = ? WHERE job_uid = ? AND tenant_id = ? AND store_id = ?");
        $up->bind_param('ssii', $err, $jobUid, $tenantId, $storeId);
        $up->execute();
        $up->close();
        logToPrintLogs($conn, $tenantId, $storeId, $username, $printerName ?: $lanIp, 'small', false, $err);

        pj_send([
            'success' => false,
            'job_uid' => $jobUid,
            'status' => 'failed',
            'target_mode' => $targetMode,
            'error' => $err
        ], 500);
    }
}

if ($action === 'mark_client_result') {
    $jobUid = trim((string)($rawInput['job_uid'] ?? ''));
    $ok = !empty($rawInput['success']);
    $isUncertain = !$ok && !empty($rawInput['uncertain']);
    $err = trim((string)($rawInput['error'] ?? ''));
    $clientPrinter = trim((string)($rawInput['printer_name'] ?? ''));
    if ($jobUid === '') {
        pj_send(['success' => false, 'error' => 'job_uid missing'], 400);
    }
    $newStatus = $ok ? 'success' : ($isUncertain ? 'uncertain' : 'failed');
    $up = $conn->prepare("UPDATE print_jobs SET status = ?, error_message = ?, uncertain_reason = IF(?='uncertain', ?, uncertain_reason), printer_name = COALESCE(NULLIF(?, ''), printer_name), completed_at = IF(?='success', NOW(), completed_at) WHERE job_uid = ? AND tenant_id = ? AND store_id = ?");
    $up->bind_param('sssssssii', $newStatus, $err, $newStatus, $err, $clientPrinter, $newStatus, $jobUid, $tenantId, $storeId);
    $up->execute();
    $aff = $up->affected_rows;
    $up->close();
    if ($aff <= 0) {
        pj_send(['success' => false, 'error' => 'Print job tidak ditemukan untuk toko aktif'], 404);
    }
    logToPrintLogs($conn, $tenantId, $storeId, $username, $clientPrinter !== '' ? $clientPrinter : 'Client Print Agent', 'small', $ok, $err);
    pj_send(['success' => true, 'job_uid' => $jobUid, 'status' => $newStatus]);
}

if ($action === 'retry_job') {
    $jobUid = trim((string)($rawInput['job_uid'] ?? ''));
    $confirmUncertain = !empty($rawInput['confirm_reprint_uncertain']);
    $jStmt = $conn->prepare("SELECT * FROM print_jobs WHERE job_uid = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    $jStmt->bind_param('sii', $jobUid, $tenantId, $storeId);
    $jStmt->execute();
    $job = $jStmt->get_result()->fetch_assoc();
    $jStmt->close();
    if (!$job || empty($job['payload_escpos'])) {
        pj_send(['success' => false, 'error' => 'Print job tidak ditemukan'], 404);
    }

    if ($job['status'] === 'uncertain' && !$confirmUncertain) {
        pj_send([
            'success' => false,
            'uncertain' => true,
            'status' => 'uncertain',
            'error' => 'Hasil cetak sebelumnya belum pasti (terputus saat kirim). Gunakan tombol Cetak Ulang Manual jika Anda yakin struk belum keluar agar tidak tercetak ganda.'
        ], 409);
    }

    if ($job['target_mode'] === 'android_bluetooth') {
        $reqDeviceUid = androidPrinterSanitizeDeviceUid($rawInput['device_uid'] ?? ($job['device_uid'] ?? ''));
        $terminalKey = androidPrinterSanitizeTerminalKey($rawInput['terminal_key'] ?? '');
        $btResolved = androidPrinterResolveTargetDevice($conn, $reqDeviceUid, $terminalKey, $userId, $tenantId, $storeId);
        if (!$btResolved['ok']) {
            pj_send(['success' => false, 'status' => 'failed', 'error' => $btResolved['error']], 409);
        }
        $btDev = $btResolved['device'];
        $btOnline = function_exists('androidPrinterIsDeviceOnline') ? androidPrinterIsDeviceOnline($btDev, 45) : true;
        if (!$btOnline) {
            pj_send([
                'success' => false,
                'status' => 'failed',
                'target_mode' => 'android_bluetooth',
                'device_uid' => $btDev['device_uid'],
                'error' => 'Aplikasi Android Bluetooth Printer (' . ($btDev['device_name'] ?: $btDev['device_uid']) . ') sedang offline. Buka aplikasi printer di HP Android terlebih dahulu.'
            ], 409);
        }
        if (($btDev['connection_status'] ?? '') !== 'connected') {
            pj_send([
                'success' => false,
                'status' => 'failed',
                'target_mode' => 'android_bluetooth',
                'device_uid' => $btDev['device_uid'],
                'error' => 'HP Android (' . ($btDev['device_name'] ?: $btDev['device_uid']) . ') belum terhubung ke printer Bluetooth.'
            ], 409);
        }
        $up = $conn->prepare("UPDATE print_jobs SET status='queued', device_id=?, device_uid=?, printer_name=?, printer_address=?, printer_protocol=?, lease_token=NULL, leased_until=NULL, retry_count=retry_count+1, error_message=NULL, uncertain_reason=NULL, updated_at=NOW() WHERE job_uid=? AND tenant_id=? AND store_id=?");
        $pName = $btDev['printer_name'] ?: ($btDev['device_name'] ?: 'Android Bluetooth');
        $up->bind_param('isssssii', $btDev['id'], $btDev['device_uid'], $pName, $btDev['printer_address'], $btDev['printer_protocol'], $jobUid, $tenantId, $storeId);
        $up->execute();
        $up->close();

        pj_send([
            'success' => true,
            'queued_for_device' => true,
            'job_uid' => $jobUid,
            'status' => 'queued',
            'target_mode' => 'android_bluetooth',
            'device_uid' => $btDev['device_uid'],
            'message' => 'Job dimasukkan kembali ke antrean printer Android (' . $pName . ').'
        ]);
    }

    if ($job['target_mode'] === 'windows_qz') {
        $up = $conn->prepare("UPDATE print_jobs SET status = 'processing', retry_count = retry_count + 1, error_message = NULL, uncertain_reason = NULL WHERE job_uid = ? AND tenant_id = ? AND store_id = ?");
        $up->bind_param('sii', $jobUid, $tenantId, $storeId);
        $up->execute();
        $up->close();
        pj_send([
            'success' => true,
            'dispatch_to_qz_tray' => true,
            'job_uid' => $jobUid,
            'status' => 'processing',
            'target_mode' => 'windows_qz',
            'printer_name' => $job['printer_name'],
            'escpos_base64' => $job['payload_escpos'],
            'paper_width' => (int)$job['paper_width'],
            'copies' => (int)$job['copies']
        ]);
    }

    if ($job['target_mode'] === 'android_bridge') {
        $up = $conn->prepare("UPDATE print_jobs SET status='processing', retry_count=retry_count+1, error_message=NULL, updated_at=NOW() WHERE job_uid=? AND tenant_id=? AND store_id=?");
        $up->bind_param('sii', $jobUid, $tenantId, $storeId);
        $up->execute();
        $up->close();
        pj_send([
            'success' => true,
            'dispatch_to_client_bridge' => true,
            'job_uid' => $jobUid,
            'status' => 'processing',
            'target_mode' => 'android_bridge',
            'bridge_url' => $settings['android_bridge_url'] ?? 'http://127.0.0.1:9191/print',
            'escpos_base64' => $job['payload_escpos'],
            'paper_width' => (int)($job['paper_width'] ?? 58),
            'copies' => max(1, (int)($job['copies'] ?? 1))
        ]);
    }

    $rawEscPos = base64_decode($job['payload_escpos']);
    $lanIp = trim((string)($settings['lan_printer_ip'] ?? ''));
    $lanPort = (int)($settings['lan_printer_port'] ?? 9100);
    $printerName = $job['printer_name'] ?: resolveEffectiveSalesPrinter($settings)['printer_name'];
    $dispatch = ($job['target_mode'] === 'lan_tcp' && $lanIp !== '')
        ? dispatchRawEscPosLan($lanIp, $lanPort, $rawEscPos)
        : dispatchRawEscPosWindows($printerName, $rawEscPos);

    if ($dispatch['ok']) {
        $up = $conn->prepare("UPDATE print_jobs SET status='success', retry_count=retry_count+1, error_message=NULL, uncertain_reason=NULL, completed_at=NOW() WHERE job_uid=? AND tenant_id=? AND store_id=?");
        $up->bind_param('sii', $jobUid, $tenantId, $storeId);
        $up->execute();
        $up->close();
        pj_send(['success' => true, 'status' => 'success', 'message' => $dispatch['message']]);
    } else {
        $err = $dispatch['error'] ?? 'Retry gagal';
        $up = $conn->prepare("UPDATE print_jobs SET status='failed', retry_count=retry_count+1, error_message=? WHERE job_uid=? AND tenant_id=? AND store_id=?");
        $up->bind_param('ssii', $err, $jobUid, $tenantId, $storeId);
        $up->execute();
        $up->close();
        pj_send(['success' => false, 'status' => 'failed', 'error' => $err], 500);
    }
}

pj_send(['success' => false, 'error' => 'Unknown action'], 400);
