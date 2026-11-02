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
    <title>Quick API Tester - Tes Print</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f8f9fa; padding: 20px; }
        .container { max-width: 900px; }
        .json-output { background: #1e1e1e; color: #0f0; padding: 15px; border-radius: 5px; font-family: monospace; max-height: 500px; overflow-y: auto; white-space: pre-wrap; word-break: break-all; }
        .console-output { background: #000; color: #0f0; padding: 15px; border-radius: 5px; font-family: monospace; max-height: 400px; overflow-y: auto; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0"><i class="fas fa-flask-vial"></i> Quick API Tester - Tes Print</h5>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> Tool ini untuk testing API langsung tanpa UI kompleks
                </div>

                <h6 class="mt-4">Developer Console Log:</h6>
                <div class="console-output" id="console-log">
                    [Waiting for test...]
                </div>

                <h6 class="mt-4">API Request (akan dikirim):</h6>
                <div class="json-output" id="request-data">{
  "printer_name": "Test Printer",
  "printer_type": "small"
}</div>

                <h6 class="mt-4">API Response:</h6>
                <div class="json-output" id="response-data">[Waiting...]</div>

                <div class="mt-4">
                    <button class="btn btn-success btn-lg" onclick="testSmallPrinter()">
                        <i class="fas fa-vial"></i> Test: Printer Kecil
                    </button>
                    <button class="btn btn-warning btn-lg" onclick="testLargePrinter()">
                        <i class="fas fa-vial"></i> Test: Printer Besar
                    </button>
                    <button class="btn btn-secondary" onclick="clearLogs()">
                        <i class="fas fa-trash"></i> Clear
                    </button>
                </div>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header bg-secondary text-white">
                <h6 class="mb-0">Session Info</h6>
            </div>
            <div class="card-body">
                <table class="table table-sm">
                    <tr>
                        <td><strong>Username:</strong></td>
                        <td><?php echo htmlspecialchars($_SESSION['username'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td><strong>Role:</strong></td>
                        <td><?php echo htmlspecialchars($_SESSION['role'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td><strong>Session ID:</strong></td>
                        <td><code><?php echo htmlspecialchars(session_id()); ?></code></td>
                    </tr>
                    <tr>
                        <td><strong>Browser URL:</strong></td>
                        <td><code><?php echo htmlspecialchars($_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?></code></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <script>
        function log(message) {
            const logEl = document.getElementById('console-log');
            logEl.textContent += message + '\n';
            logEl.scrollTop = logEl.scrollHeight;
        }

        function clearLogs() {
            document.getElementById('console-log').textContent = '';
            document.getElementById('response-data').textContent = '';
            document.getElementById('request-data').textContent = '';
        }

        async function testPrinter(printerName, printerType) {
            clearLogs();
            
            const requestData = {
                printer_name: printerName,
                printer_type: printerType
            };

            log('🚀 STARTING TEST');
            log('Printer: ' + printerName);
            log('Type: ' + printerType);
            log('API URL: ' + window.location.origin + '/pos%20beras/api/test_print.php');
            log('');
            log('📤 SENDING REQUEST...');

            document.getElementById('request-data').textContent = JSON.stringify(requestData, null, 2);

            try {
                log('Fetching...');
                const response = await fetch('/pos%20beras/api/test_print.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(requestData)
                });

                log('Status: ' + response.status + ' ' + response.statusText);

                if (!response.ok) {
                    log('❌ Response not OK!');
                }

                const data = await response.json();
                log('');
                log('📥 RESPONSE RECEIVED');
                log('Success: ' + data.success);
                log('Message: ' + (data.message || data.error));
                
                document.getElementById('response-data').textContent = JSON.stringify(data, null, 2);

                if (data.success) {
                    log('');
                    log('✅ API Call Successful!');
                    log('Session data stored:');
                    log('  - test_print_content: ' + (data.message ? 'YES' : 'NO'));
                    log('  - test_print_printer: ' + data.printer_name);
                    log('');
                    log('Preview URL: ' + data.preview_url);
                    log('');
                    log('🔗 Attempting to open preview...');
                    
                    const win = window.open(data.preview_url, 'testprint', 'width=900,height=700,resizable=yes,scrollbars=yes');
                    if (win) {
                        log('✅ Preview window opened!');
                    } else {
                        log('❌ Preview window blocked by browser!');
                        log('Check browser pop-up settings');
                    }
                } else {
                    log('');
                    log('❌ API Error: ' + data.error);
                }

            } catch (error) {
                log('');
                log('❌ FETCH ERROR:');
                log('Message: ' + error.message);
                log('Stack: ' + error.stack);
                document.getElementById('response-data').textContent = 'ERROR: ' + error.message;
            }
        }

        function testSmallPrinter() {
            testPrinter('Test Printer Kecil (58mm)', 'small');
        }

        function testLargePrinter() {
            testPrinter('Test Printer Besar (A4)', 'large');
        }

        // Auto log on load
        window.addEventListener('load', () => {
            log('✅ Page loaded');
            log('Session ID: ' + '<?php echo session_id(); ?>');
            log('Ready to test!');
            log('');
            log('Click "Test: Printer Kecil" atau "Printer Besar" to start');
        });
    </script>
</body>
</html>
