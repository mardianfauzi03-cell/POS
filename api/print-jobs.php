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

ensureTaxBundlePrintSchema($conn);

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

// Strict Authentication: Session login OR valid print_api_token
$settings = $conn->query("SELECT * FROM pengaturan WHERE id = 1 LIMIT 1")->fetch_assoc() ?: [];
$serverToken = (string)($settings['print_api_token'] ?? '');
$headerToken = (string)($_SERVER['HTTP_X_POS_PRINT_TOKEN'] ?? ($_REQUEST['print_token'] ?? ''));

$isSessionAuthed = (!empty($_SESSION['loggedin']));
$isTokenAuthed = ($serverToken !== '' && $headerToken !== '' && hash_equals($serverToken, $headerToken));

if (!$isSessionAuthed && !$isTokenAuthed) {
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

function logToPrintLogs($conn, $username, $printerName, $printerType, $success, $errorMsg) {
    $sInt = $success ? 1 : 0;
    $stmt = @$conn->prepare("INSERT INTO print_logs (username, printer_name, printer_type, success, error_message, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    if ($stmt) {
        $stmt->bind_param('sssis', $username, $printerName, $printerType, $sInt, $errorMsg);
        $stmt->execute();
        $stmt->close();
    }
}

$rawInput = json_decode(file_get_contents('php://input'), true);
$action = $_REQUEST['action'] ?? ($rawInput['action'] ?? 'status');
$username = (string)($_SESSION['username'] ?? 'API');
$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

if ($action === 'status') {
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
    $jRes = @$conn->query("SELECT id, job_uid, nomor_struk, job_type, status, target_mode, printer_name, copies, retry_count, is_reprint, error_message, created_at, completed_at FROM print_jobs ORDER BY id DESC LIMIT 15");
    if ($jRes) {
        while ($jr = $jRes->fetch_assoc()) $recentJobs[] = $jr;
    }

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
        'recent_jobs' => $recentJobs
    ]);
}

if ($action === 'enqueue_and_print') {
    $nomorStruk = trim((string)($rawInput['nomor_struk'] ?? ($_POST['nomor_struk'] ?? '')));
    $jobType = in_array($rawInput['job_type'] ?? 'receipt', ['receipt', 'test', 'reprint'], true) ? $rawInput['job_type'] : 'receipt';
    $clientDevice = trim((string)($rawInput['client_device'] ?? 'desktop'));
    $isReprint = ($jobType === 'reprint') ? 1 : 0;

    $effective = resolveEffectiveSalesPrinter($settings);
    $printerName = trim((string)($rawInput['printer_name'] ?? $effective['printer_name']));
    $paperWidth = (int)($rawInput['paper_width'] ?? ($settings['kertas_print_width'] ?? ($effective['paper_size'] ?? 58)));
    $copies = max(1, min(5, (int)($rawInput['copies'] ?? ($settings['print_copies'] ?? 1))));
    $autoCut = ((int)($settings['auto_cut_thermal'] ?? 1) === 1);
    $strategy = $settings['android_print_strategy'] ?? 'server_bridge';
    $lanIp = trim((string)($settings['lan_printer_ip'] ?? ''));
    $lanPort = (int)($settings['lan_printer_port'] ?? 9100);

    // Deterministic UID prevents accidental double print for automatic receipt
    $jobUid = ($jobType === 'receipt' && $nomorStruk !== '')
        ? ('auto_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $nomorStruk))
        : ($jobType . '_' . ($nomorStruk !== '' ? preg_replace('/[^a-zA-Z0-9_-]/', '', $nomorStruk) : 'test') . '_' . bin2hex(random_bytes(4)));

    if ($jobType === 'receipt' && $nomorStruk !== '') {
        $chk = $conn->prepare("SELECT id, job_uid, status, error_message FROM print_jobs WHERE job_uid = ? LIMIT 1");
        $chk->bind_param('s', $jobUid);
        $chk->execute();
        $exJob = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($exJob && in_array($exJob['status'], ['queued', 'processing', 'success'], true)) {
            pj_send([
                'success' => ($exJob['status'] === 'success' || $exJob['status'] === 'processing'),
                'deduplicated' => true,
                'job_uid' => $exJob['job_uid'],
                'status' => $exJob['status'],
                'message' => 'Cetak otomatis sudah tercatat (' . $exJob['status'] . '), dicegah dari cetak ganda.'
            ]);
        }
    }

    // Build ESC/POS binary
    if ($jobType === 'test') {
        $rawEscPos = buildEscPosTestBinary($settings['nama_toko'] ?? 'POS Toko Beras', $printerName ?: ($lanIp ?: 'Default'), $paperWidth, $autoCut);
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
    $targetMode = ($clientDevice === 'android' && $strategy === 'android_bridge')
        ? 'android_bridge'
        : ($lanIp !== '' ? 'lan_tcp' : 'server_spooler');

    // Insert or update print_job as processing
    $ins = $conn->prepare("INSERT INTO print_jobs
        (job_uid, nomor_struk, job_type, status, target_mode, printer_name, paper_width, copies, payload_escpos, is_reprint, requested_by, requested_username, client_device)
        VALUES (?, ?, ?, 'processing', ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE status='processing', retry_count=retry_count+1, error_message=NULL, updated_at=NOW()");
    $pwStr = (string)$paperWidth;
    $ins->bind_param('ssssssisiiss', $jobUid, $nomorStruk, $jobType, $targetMode, $printerName, $pwStr, $copies, $escposB64, $isReprint, $userId, $username, $clientDevice);
    $ins->execute();
    $ins->close();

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
        $up = $conn->prepare("UPDATE print_jobs SET status = 'success', error_message = NULL, completed_at = NOW() WHERE job_uid = ?");
        $up->bind_param('s', $jobUid);
        $up->execute();
        $up->close();
        logToPrintLogs($conn, $username, $printerName ?: $lanIp, 'small', true, '');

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
        $up = $conn->prepare("UPDATE print_jobs SET status = 'failed', error_message = ? WHERE job_uid = ?");
        $up->bind_param('ss', $err, $jobUid);
        $up->execute();
        $up->close();
        logToPrintLogs($conn, $username, $printerName ?: $lanIp, 'small', false, $err);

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
    $err = trim((string)($rawInput['error'] ?? ''));
    if ($jobUid === '') {
        pj_send(['success' => false, 'error' => 'job_uid missing'], 400);
    }
    $newStatus = $ok ? 'success' : 'failed';
    $up = $conn->prepare("UPDATE print_jobs SET status = ?, error_message = ?, completed_at = IF(?='success', NOW(), completed_at) WHERE job_uid = ?");
    $up->bind_param('ssss', $newStatus, $err, $newStatus, $jobUid);
    $up->execute();
    $up->close();
    logToPrintLogs($conn, $username, 'Android Bridge', 'small', $ok, $err);
    pj_send(['success' => true, 'job_uid' => $jobUid, 'status' => $newStatus]);
}

if ($action === 'retry_job') {
    $jobUid = trim((string)($rawInput['job_uid'] ?? ''));
    $jStmt = $conn->prepare("SELECT * FROM print_jobs WHERE job_uid = ? LIMIT 1");
    $jStmt->bind_param('s', $jobUid);
    $jStmt->execute();
    $job = $jStmt->get_result()->fetch_assoc();
    $jStmt->close();
    if (!$job || empty($job['payload_escpos'])) {
        pj_send(['success' => false, 'error' => 'Print job tidak ditemukan'], 404);
    }
    $rawEscPos = base64_decode($job['payload_escpos']);
    $lanIp = trim((string)($settings['lan_printer_ip'] ?? ''));
    $lanPort = (int)($settings['lan_printer_port'] ?? 9100);
    $printerName = $job['printer_name'] ?: resolveEffectiveSalesPrinter($settings)['printer_name'];
    $dispatch = ($job['target_mode'] === 'lan_tcp' && $lanIp !== '')
        ? dispatchRawEscPosLan($lanIp, $lanPort, $rawEscPos)
        : dispatchRawEscPosWindows($printerName, $rawEscPos);

    if ($dispatch['ok']) {
        $up = $conn->prepare("UPDATE print_jobs SET status='success', retry_count=retry_count+1, error_message=NULL, completed_at=NOW() WHERE job_uid=?");
        $up->bind_param('s', $jobUid);
        $up->execute();
        $up->close();
        pj_send(['success' => true, 'status' => 'success', 'message' => $dispatch['message']]);
    } else {
        $err = $dispatch['error'] ?? 'Retry gagal';
        $up = $conn->prepare("UPDATE print_jobs SET status='failed', retry_count=retry_count+1, error_message=? WHERE job_uid=?");
        $up->bind_param('ss', $err, $jobUid);
        $up->execute();
        $up->close();
        pj_send(['success' => false, 'status' => 'failed', 'error' => $err], 500);
    }
}

pj_send(['success' => false, 'error' => 'Unknown action'], 400);
