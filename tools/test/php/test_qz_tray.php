<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QZ Tray Diagnostic Test</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f5f5f5; padding: 20px; }
        .container { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .log-box { background: #f8f9fa; border: 1px solid #ddd; padding: 15px; border-radius: 4px; font-family: monospace; max-height: 400px; overflow-y: auto; }
        .status-running { color: #28a745; font-weight: bold; }
        .status-error { color: #dc3545; font-weight: bold; }
        .btn-test { margin-top: 15px; }
    </style>
</head>
<body>
    <div class="container mt-5 col-md-8">
        <h1>🔍 QZ Tray Diagnostic Test</h1>
        <p class="text-muted">Halaman ini membantu diagnosa masalah dengan QZ Tray connection</p>

        <div class="card mt-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">Library Status</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>RSVP.js:</strong> <span id="rsvp-status" class="badge bg-secondary">Unknown</span></p>
                        <p><strong>SHA256:</strong> <span id="sha256-status" class="badge bg-secondary">Unknown</span></p>
                        <p><strong>QZ.js:</strong> <span id="qz-status" class="badge bg-secondary">Unknown</span></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>QZ Tray Service:</strong> <span id="service-status" class="badge bg-secondary">Checking...</span></p>
                        <p><strong>WebSocket Port:</strong> <span id="websocket-status" class="badge bg-secondary">Unknown</span></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0">Console Log</h5>
            </div>
            <div class="card-body">
                <div class="log-box" id="logBox"></div>
                <button class="btn btn-sm btn-secondary btn-test" onclick="clearLog()">Clear Log</button>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0">Actions</h5>
            </div>
            <div class="card-body">
                <button class="btn btn-primary btn-test" onclick="testLibraries()">Test Libraries</button>
                <button class="btn btn-info btn-test" onclick="testQZTrayConnection()">Test QZ Tray Connection</button>
                <button class="btn btn-warning btn-test" onclick="testPrinterDetection()">Test Printer Detection</button>
            </div>
        </div>

        <div class="alert alert-info mt-4">
            <strong>💡 Troubleshooting:</strong>
            <ul class="mb-0 mt-2">
                <li><strong>Library Not Found:</strong> Make sure assets/vendor/qz-tray/ folder exists with all files</li>
                <li><strong>Service Not Running:</strong> Start QZ Tray from Windows Start Menu</li>
                <li><strong>WebSocket Error:</strong> Check if QZ Tray is listening on port 8183</li>
            </ul>
        </div>
    </div>

    <!-- Load dependencies -->
    <script src="assets/vendor/qz-tray/rsvp.min.js" onerror="logError('RSVP.js failed to load')"></script>
    <script src="assets/vendor/qz-tray/sha256.min.js" onerror="logError('SHA256.js failed to load')"></script>
    <script src="assets/vendor/qz-tray/sha256-compat.js" onerror="logError('SHA256 Compat failed to load')"></script>
    <script src="assets/vendor/qz-tray/qz-tray.js" onerror="logError('QZ-Tray.js failed to load')"></script>
    <script src="assets/vendor/qz-tray/qz-tray-config.js" onerror="logError('QZ-Tray Config failed to load')"></script>

    <script>
        function log(msg, type = 'info') {
            const logBox = document.getElementById('logBox');
            const timestamp = new Date().toLocaleTimeString();
            const prefix = type === 'error' ? '❌' : '✓';
            const color = type === 'error' ? 'color: red;' : 'color: green;';
            logBox.innerHTML += `<div style="${color}">${prefix} [${timestamp}] ${msg}</div>`;
            logBox.scrollTop = logBox.scrollHeight;
        }

        function logError(msg) {
            log(msg, 'error');
        }

        function clearLog() {
            document.getElementById('logBox').innerHTML = '';
        }

        function testLibraries() {
            clearLog();
            log('Testing Libraries...');
            
            // Test RSVP
            if (typeof RSVP !== 'undefined') {
                log('✓ RSVP.js loaded successfully');
                document.getElementById('rsvp-status').className = 'badge bg-success';
                document.getElementById('rsvp-status').textContent = 'Loaded';
            } else {
                log('✗ RSVP.js NOT found', 'error');
                document.getElementById('rsvp-status').className = 'badge bg-danger';
                document.getElementById('rsvp-status').textContent = 'Missing';
            }

            // Test SHA256
            if (typeof sha256 !== 'undefined') {
                log('✓ SHA256 loaded successfully');
                document.getElementById('sha256-status').className = 'badge bg-success';
                document.getElementById('sha256-status').textContent = 'Loaded';
            } else {
                log('✗ SHA256 NOT found', 'error');
                document.getElementById('sha256-status').className = 'badge bg-danger';
                document.getElementById('sha256-status').textContent = 'Missing';
            }

            // Test QZ
            if (typeof qz !== 'undefined' && qz.websocket) {
                log('✓ QZ Tray library loaded successfully');
                document.getElementById('qz-status').className = 'badge bg-success';
                document.getElementById('qz-status').textContent = 'Loaded';
            } else {
                log('✗ QZ Tray library NOT found', 'error');
                document.getElementById('qz-status').className = 'badge bg-danger';
                document.getElementById('qz-status').textContent = 'Missing';
            }
        }

        function testQZTrayConnection() {
            clearLog();
            log('Testing QZ Tray Service Connection...');
            
            if (typeof qz === 'undefined') {
                log('✗ QZ library not loaded', 'error');
                return;
            }

            // Test with timeout
            const timeoutId = setTimeout(() => {
                log('✗ QZ Tray service not responding (timeout 5 seconds)', 'error');
                document.getElementById('service-status').className = 'badge bg-danger';
                document.getElementById('service-status').textContent = 'Not Running';
                log('Make sure QZ Tray application is running on your system', 'error');
            }, 5000);

            qz.websocket.connect()
                .then(() => {
                    clearTimeout(timeoutId);
                    log('✓ QZ Tray service is running and responding');
                    document.getElementById('service-status').className = 'badge bg-success';
                    document.getElementById('service-status').textContent = 'Running';
                    document.getElementById('websocket-status').className = 'badge bg-success';
                    document.getElementById('websocket-status').textContent = 'Port 8183';
                    
                    // Disconnect
                    qz.websocket.disconnect();
                    log('✓ Successfully disconnected');
                })
                .catch((err) => {
                    clearTimeout(timeoutId);
                    log(`✗ QZ Tray connection failed: ${err.message || err}`, 'error');
                    document.getElementById('service-status').className = 'badge bg-danger';
                    document.getElementById('service-status').textContent = 'Connection Failed';
                });
        }

        function testPrinterDetection() {
            clearLog();
            log('Testing Printer Detection...');

            if (typeof qz === 'undefined') {
                log('✗ QZ library not loaded', 'error');
                return;
            }

            qz.websocket.connect()
                .then(() => {
                    log('✓ Connected to QZ Tray');
                    return qz.printers.find();
                })
                .then((printers) => {
                    if (printers.length > 0) {
                        log(`✓ Found ${printers.length} printer(s):`);
                        printers.forEach((printer, idx) => {
                            log(`  ${idx + 1}. ${printer}`);
                        });
                    } else {
                        log('⚠ No printers found', 'error');
                    }
                    return qz.websocket.disconnect();
                })
                .catch((err) => {
                    log(`✗ Printer detection failed: ${err.message || err}`, 'error');
                });
        }

        // Auto-test on page load
        window.addEventListener('DOMContentLoaded', () => {
            setTimeout(() => {
                testLibraries();
                setTimeout(testQZTrayConnection, 1000);
            }, 500);
        });
    </script>
</body>
</html>
