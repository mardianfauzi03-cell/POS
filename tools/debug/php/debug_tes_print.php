<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panduan Debug Tes Print</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .container {
            max-width: 1000px;
        }
        pre {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 15px;
            border-radius: 5px;
            overflow-x: auto;
        }
        .step {
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid #0d6efd;
            background: #e7f1ff;
            border-radius: 4px;
        }
        .console-log {
            background: #000;
            color: #0f0;
            padding: 15px;
            border-radius: 5px;
            font-family: 'Courier New', monospace;
            overflow-x: auto;
            max-height: 400px;
            overflow-y: auto;
        }
        .button-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-bug"></i> Panduan Debug Tes Print</h5>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <h6><i class="fas fa-info-circle"></i> Catatan Penting</h6>
                    <p class="mb-0">CSS Warnings yang Anda lihat di console (tentang <code>-webkit-text-size-adjust</code> dll) adalah <strong>NORMAL</strong> dan tidak mempengaruhi functionality. Abaikan saja.</p>
                </div>

                <h5 class="mt-4 mb-3"><i class="fas fa-list-ol"></i> Langkah Debugging</h5>

                <div class="step">
                    <h6><span class="badge bg-primary">1</span> Buka Browser Developer Console</h6>
                    <p>
                        Tekan <kbd>F12</kbd> pada keyboard Anda
                        <br>
                        atau klik kanan → Inspect → Tab "Console"
                    </p>
                    <p class="text-muted small mb-0">Browser: Chrome / Firefox / Edge / Safari</p>
                </div>

                <div class="step">
                    <h6><span class="badge bg-primary">2</span> Navigasi ke Pengaturan Printer</h6>
                    <p>
                        Pergi ke: <strong>Pengaturan → Pengaturan Aplikasi → Tab "Pengaturan Printer"</strong>
                    </p>
                    <p class="text-muted small mb-0">Pastikan dev console TERBUKA saat di halaman ini</p>
                </div>

                <div class="step">
                    <h6><span class="badge bg-primary">3</span> Pilih Printer dan Klik Tes Print</h6>
                    <p>
                        1. Pilih minimal satu printer di dropdown
                        <br>
                        2. **JANGAN SCROLL KEL BAWAH DULU** - perhatikan console
                        <br>
                        3. Klik tombol <strong>"Tes Print"</strong>
                    </p>
                </div>

                <div class="step">
                    <h6><span class="badge bg-primary">4</span> Perhatikan Console Output</h6>
                    <p>Di console, Anda harus melihat pesan seperti ini:</p>
                    <div class="console-log">
🔍 TEST PRINT INITIATED<br>
   Printer Kecil: [nama printer]<br>
   Printer Besar: [nama printer]<br>
📋 SHOWING MODAL<br>
   Options: [{...}]<br>
🚀 EXECUTING TEST PRINT<br>
   Printer: [nama printer]<br>
   Type: small|large<br>
   API URL: ../../api/test_print.php<br>
   Request Data: {printer_name: "...", printer_type: "..."}
                    </div>
                </div>

                <div class="step">
                    <h6><span class="badge bg-primary">5</span> Cari Response dari API</h6>
                    <p>Lanjutkan di console, Anda harus lihat:</p>
                    <div class="console-log">
✅ Response received: 200 OK<br>
   ✅ Response JSON parsed: {success: true, ...}<br>
   ✅ API success - opening preview window<br>
   Preview URL: http://localhost/pos%20beras/modules/settings/test_print_preview.php<br>
   ✅ Preview window opened successfully
                    </div>
                </div>

                <div class="step">
                    <h6><span class="badge bg-beta">6</span> Periksa Hasil</h6>
                    <ul>
                        <li>✅ Jika muncul popup dengan preview cetak → <strong>BERHASIL!</strong></li>
                        <li>⚠️ Jika ada error di console → Screenshot dan bagikan</li>
                        <li>❌ Jika popup diblokir → Izinkan popup di settings browser</li>
                    </ul>
                </div>

                <hr class="my-4">

                <h5 class="mb-3"><i class="fas fa-bug"></i> Kemungkinan Error dan Solusinya</h5>

                <div class="card card-danger mb-3" style="border-color: #dc3545;">
                    <div class="card-header bg-danger text-white">
                        <strong>Error: "Parameter tidak lengkap"</strong>
                    </div>
                    <div class="card-body">
                        <p><strong>Penyebab:</strong> Data tidak terkirim dengan benar ke API</p>
                        <p><strong>Solusi:</strong></p>
                        <ul>
                            <li>Refresh halaman (Ctrl+F5)</li>
                            <li>Pilih printer lagi</li>
                            <li>Klik Tes Print lagi</li>
                        </ul>
                    </div>
                </div>

                <div class="card card-danger mb-3" style="border-color: #dc3545;">
                    <div class="card-header bg-danger text-white">
                        <strong>Error: "Unauthorized"</strong>
                    </div>
                    <div class="card-body">
                        <p><strong>Penyebab:</strong> Session expired atau tidak logged in</p>
                        <p><strong>Solusi:</strong></p>
                        <ul>
                            <li>Logout dan login ulang</li>
                            <li>Cek apakah browser sudah menerima cookie session</li>
                        </ul>
                    </div>
                </div>

                <div class="card card-danger mb-3" style="border-color: #dc3545;">
                    <div class="card-header bg-danger text-white">
                        <strong>Popup Tidak Muncul</strong>
                    </div>
                    <div class="card-body">
                        <p><strong>Penyebab:</strong> Pop-up blocker di browser</p>
                        <p><strong>Solusi:</strong></p>
                        <ul>
                            <li><strong>Chrome:</strong> Klik icon kunci di address bar → Pop-ups → Allow</li>
                            <li><strong>Firefox:</strong> Preferences → Privacy → Permissions → Pop-up Windows → Allow</li>
                            <li><strong>Edge:</strong> Settings → Privacy → Pop-ups and redirects → Allow</li>
                        </ul>
                    </div>
                </div>

                <hr class="my-4">

                <h5 class="mb-3"><i class="fas fa-file-alt"></i> Melihat Server Logs</h5>

                <div class="alert alert-warning">
                    <h6><i class="fas fa-exclamation-triangle"></i> Advanced (untuk developers)</h6>
                    <p>Jika ingin lihat log server:</p>
                    <ul class="mb-0">
                        <li><strong>Laragon:</strong> Buka folder logs Laragon atau gunakan terminal</li>
                        <li><strong>XAMPP:</strong> Buka <code>htdocs/pos beras</code>, cari file error_log</li>
                        <li><strong>Terminal:</strong> <code>tail -f php_error.log</code></li>
                    </ul>
                </div>

                <hr class="my-4">

                <h5 class="mb-3"><i class="fas fa-check-circle"></i> Checklist</h5>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="check1">
                    <label class="form-check-label" for="check1">
                        Sudah memilih printer kecil atau besar
                    </label>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="check2">
                    <label class="form-check-label" for="check2">
                        Browser console (F12) sudah dibuka SEBELUM klik Tes Print
                    </label>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="check3">
                    <label class="form-check-label" for="check3">
                        Dapat melihat "🔍 TEST PRINT INITIATED" di console
                    </label>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="check4">
                    <label class="form-check-label" for="check4">
                        Dapat melihat "✅ Response received" di console
                    </label>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="check5">
                    <label class="form-check-label" for="check5">
                        Izinkan pop-ups di browser settings
                    </label>
                </div>

                <hr class="my-4">

                <div class="button-group">
                    <a href="modules/settings/settings.php" class="btn btn-primary">
                        <i class="fas fa-gear"></i> Kembali ke Pengaturan
                    </a>
                    <a href="test_print_system.php" class="btn btn-info">
                        <i class="fas fa-microscope"></i> System Diagnostics
                    </a>
                    <button class="btn btn-warning" onclick="printConsoleDebug()">
                        <i class="fas fa-terminal"></i> Copy Debug Info
                    </button>
                </div>

                <div id="debug-info" class="mt-3" style="display: none;">
                    <h6>Debug Info (untuk dibagikan):</h6>
                    <pre id="debug-text"></pre>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        function printConsoleDebug() {
            const debugInfo = {
                'Browser': navigator.userAgent,
                'URL': window.location.href,
                'Timestamp': new Date().toLocaleString(),
                'Session Active': document.cookie.indexOf('PHPSESSID') > -1 ? 'Yes' : 'No',
                'API Endpoint': window.location.origin + '/pos%20beras/api/test_print.php'
            };

            let output = '=== DEBUG INFO ===\n';
            for (let key in debugInfo) {
                output += key + ': ' + debugInfo[key] + '\n';
            }
            output += '\n=== STEPS ===\n';
            output += '1. Buka F12 (Developer Console)\n';
            output += '2. Go to Pengaturan → Pengaturan Printer\n';
            output += '3. Pilih printer\n';
            output += '4. Klik "Tes Print"\n';
            output += '5. Check console untuk log messages\n';
            output += '6. Copy-paste hasil console ke sini\n';

            document.getElementById('debug-text').textContent = output;
            document.getElementById('debug-info').style.display = 'block';

            // Copy ke clipboard
            const text = document.getElementById('debug-text').textContent;
            navigator.clipboard.writeText(text).then(() => {
                alert('✅ Debug info sudah dicopy ke clipboard!');
            });
        }
    </script>
</body>
</html>
