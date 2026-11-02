<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once __DIR__ . '/config/db.php';

// 1. Check raw database values
$sql = "SELECT * FROM pengaturan WHERE id = 1";
$result = $conn->query($sql);
if (!$result) {
    die("Database error: " . $conn->error);
}
$settings = $result->fetch_assoc();

// 2. Get what each module will use
$printer_pembelian_type = $settings['printer_pembelian_type'] ?? 'NULL';
$printer_struk_type = $settings['printer_struk_type'] ?? 'NULL';
$printer_laporan_type = $settings['printer_laporan_type'] ?? 'NULL';
$printer_hutang_type = $settings['printer_hutang_type'] ?? 'NULL';
$printer_retur_type = $settings['printer_retur_type'] ?? 'NULL';
$printer_pulang_type = $settings['printer_pulang_type'] ?? 'NULL';

$nama_printer_kecil = $settings['nama_printer_kecil'] ?? 'NULL';
$nama_printer_besar = $settings['nama_printer_besar'] ?? 'NULL';

// Helper function
function getPrinterName($type, $kecil, $besar) {
    if ($type === 'NULL') return 'NULL (TYPE NOT SET)';
    if ($type === 'small') return $kecil;
    if ($type === 'large') return $besar;
    return "INVALID TYPE: $type";
}

// 3. What each module will use
$modules = [
    'Sales Receipt (Struk Penjualan)' => ['type' => $printer_struk_type, 'field' => 'printer_struk_type'],
    'Purchase Receipt (Struk Pembelian)' => ['type' => $printer_pembelian_type, 'field' => 'printer_pembelian_type'],
    'Reports (Laporan)' => ['type' => $printer_laporan_type, 'field' => 'printer_laporan_type'],
    'Receivables (Piutang)' => ['type' => $printer_hutang_type, 'field' => 'printer_hutang_type'],
    'Return (Retur)' => ['type' => $printer_retur_type, 'field' => 'printer_retur_type'],
    'Return Supplier (Pulang)' => ['type' => $printer_pulang_type, 'field' => 'printer_pulang_type'],
];

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Database Debug - Print Configuration</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f5f5f5; padding: 20px; }
        .debug-box { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        pre { background: #1e1e1e; color: #d4d4d4; padding: 15px; border-radius: 5px; overflow-x: auto; }
        .error { color: #ff0000; font-weight: bold; }
        .success { color: #00aa00; font-weight: bold; }
        .warning { color: #ffaa00; font-weight: bold; }
        table { width: 100%; }
        td { padding: 10px; border-bottom: 1px solid #ddd; }
        tr:first-child td { border-top: 1px solid #ddd; }
        .label-col { width: 40%; font-weight: bold; background: #f0f0f0; }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mt-4">🔍 Database Debug - Print Configuration</h1>

        <!-- Raw Database Values -->
        <div class="debug-box">
            <h3>1️⃣ Raw Database Values dari Tabel `pengaturan`</h3>
            <table border="1">
                <tr>
                    <td class="label-col"><strong>printer_pembelian_type</strong></td>
                    <td><code><span class="<?php echo ($printer_pembelian_type === 'NULL') ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($printer_pembelian_type); ?></span></code></td>
                </tr>
                <tr>
                    <td class="label-col"><strong>printer_struk_type</strong></td>
                    <td><code><span class="<?php echo ($printer_struk_type === 'NULL') ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($printer_struk_type); ?></span></code></td>
                </tr>
                <tr>
                    <td class="label-col"><strong>printer_laporan_type</strong></td>
                    <td><code><span class="<?php echo ($printer_laporan_type === 'NULL') ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($printer_laporan_type); ?></span></code></td>
                </tr>
                <tr>
                    <td class="label-col"><strong>printer_hutang_type</strong></td>
                    <td><code><span class="<?php echo ($printer_hutang_type === 'NULL') ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($printer_hutang_type); ?></span></code></td>
                </tr>
                <tr>
                    <td class="label-col"><strong>printer_retur_type</strong></td>
                    <td><code><span class="<?php echo ($printer_retur_type === 'NULL') ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($printer_retur_type); ?></span></code></td>
                </tr>
                <tr>
                    <td class="label-col"><strong>printer_pulang_type</strong></td>
                    <td><code><span class="<?php echo ($printer_pulang_type === 'NULL') ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($printer_pulang_type); ?></span></code></td>
                </tr>
                <tr>
                    <td class="label-col"><strong>nama_printer_kecil</strong></td>
                    <td><code><?php echo htmlspecialchars($nama_printer_kecil); ?></code></td>
                </tr>
                <tr>
                    <td class="label-col"><strong>nama_printer_besar</strong></td>
                    <td><code><?php echo htmlspecialchars($nama_printer_besar); ?></code></td>
                </tr>
            </table>
        </div>

        <!-- What Each Module Will Use -->
        <div class="debug-box">
            <h3>2️⃣ Apa yang Setiap Modul/Menu Akan Gunakan</h3>
            <table border="1">
                <tr style="background: #f0f0f0; font-weight: bold;">
                    <td>Modul/Menu</td>
                    <td>Setting Column</td>
                    <td>Nilai Database</td>
                    <td>Printer Name yang Digunakan</td>
                    <td>Status</td>
                </tr>
                <?php foreach ($modules as $modul => $config): 
                    $printer_name = getPrinterName($config['type'], $nama_printer_kecil, $nama_printer_besar);
                    $is_correct = (strpos($printer_name, 'NULL') === false && strpos($printer_name, 'INVALID') === false);
                    $status_class = $is_correct ? 'success' : 'error';
                    $status = $is_correct ? '✓' : '✗';
                ?>
                <tr>
                    <td><?php echo $modul; ?></td>
                    <td><code><?php echo $config['field']; ?></code></td>
                    <td><code><?php echo htmlspecialchars($config['type']); ?></code></td>
                    <td><code class="<?php echo $status_class; ?>"><?php echo htmlspecialchars($printer_name); ?></code></td>
                    <td><span class="<?php echo $status_class; ?>"><?php echo $status; ?></span></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <!-- Recommendations -->
        <div class="debug-box">
            <h3>3️⃣ Rekomendasi</h3>
            <?php 
            $issues = [];
            
            if ($printer_pembelian_type === 'NULL' || $printer_pembelian_type === 'small') {
                $issues[] = "⚠️ <code>printer_pembelian_type</code> = '{$printer_pembelian_type}' → Cetak pembelian akan ke printer <strong>KECIL</strong>";
            }
            
            if ($printer_struk_type === 'NULL' || $printer_struk_type === 'small') {
                $issues[] = "⚠️ <code>printer_struk_type</code> = '{$printer_struk_type}' → Cetak penjualan akan ke printer <strong>KECIL</strong>";
            }
            
            if ($nama_printer_kecil === 'NULL' || empty($nama_printer_kecil)) {
                $issues[] = "🔴 <code>nama_printer_kecil</code> kosong → Tidak bisa print ke printer kecil";
            }
            
            if ($nama_printer_besar === 'NULL' || empty($nama_printer_besar)) {
                $issues[] = "🔴 <code>nama_printer_besar</code> kosong → Tidak bisa print ke printer besar";
            }
            
            if (empty($issues)) {
                echo '<div class="alert alert-success"><strong>✓ Semua konfigurasi terlihat OK!</strong><br>Jika masih print ke printer salah, masalahnya mungkin di PHP default printer setting atau PowerShell execution.</div>';
            } else {
                echo '<div class="alert alert-warning"><strong>⚠️ Ditemukan masalah:</strong><ul style="margin-bottom: 0;">';
                foreach ($issues as $issue) {
                    echo '<li>' . $issue . '</li>';
                }
                echo '</ul></div>';
            }
            ?>
        </div>

        <!-- Quick Debug Info -->
        <div class="debug-box">
            <h3>4️⃣ Raw Data untuk Developer</h3>
            <pre><?php echo json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE); ?></pre>
        </div>

        <!-- Check Print Log -->
        <div class="debug-box">
            <h3>5️⃣ Print Service Log (Last 20 Lines)</h3>
            <?php
            $log_file = __DIR__ . '/debug_print.log';
            if (file_exists($log_file)) {
                $lines = explode("\n", file_get_contents($log_file));
                $lines = array_slice($lines, -30);
                echo '<pre style="max-height: 400px; overflow-y: auto;">';
                foreach ($lines as $line) {
                    if (!empty(trim($line))) {
                        // Highlight different types of log entries
                        if (strpos($line, 'REQUEST') !== false) {
                            echo '<span style="color: #00ff00;">📥 ' . htmlspecialchars($line) . '</span>' . "\n";
                        } elseif (strpos($line, 'RESPONSE') !== false) {
                            echo '<span style="color: #00aaff;">📤 ' . htmlspecialchars($line) . '</span>' . "\n";
                        } elseif (strpos($line, 'ERROR') !== false) {
                            echo '<span style="color: #ff0000;">❌ ' . htmlspecialchars($line) . '</span>' . "\n";
                        } elseif (strpos($line, 'EXEC') !== false) {
                            echo '<span style="color: #ffaa00;">⚙️ ' . htmlspecialchars($line) . '</span>' . "\n";
                        } else {
                            echo htmlspecialchars($line) . "\n";
                        }
                    }
                }
                echo '</pre>';
            } else {
                echo '<p class="text-muted">Log file not found yet. Try printing something first.</p>';
            }
            ?>
        </div>

        <div class="debug-box">
            <h3>Next Steps</h3>
            <ol>
                <li>Periksa tabel "Apa yang Setiap Modul Akan Gunakan" di atas</li>
                <li>Jika ada ✗ (error), itu adalah masalahnya</li>
                <li>Jika semua ✓ (OK)tapi masih print ke printer salah, cek "Print Service Log" untuk melihat printer name apa yang dikirim</li>
                <li>Jika log menunjukkan printer name salah → masalah di PHP / database reading</li>
                <li>Jika log menunjukkan printer name benar tapi job masih ke printer salah → masalah di PowerShell execution</li>
            </ol>
        </div>
    </div>
</body>
</html>
