<?php
/**
 * Test Print Service Debug
 */

$testHTML = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <title>Test Print</title>
    <style>
        body { font-family: Arial; margin: 10px; }
        .receipt { width: 58mm; }
    </style>
</head>
<body>
    <div class="receipt">
        <h2>TEST PRINT</h2>
        <p>Waktu: <?php echo date('Y-m-d H:i:s'); ?></p>
        <hr>
        <p>Jika Anda melihat ini, maka Firefox berhasil buka HTML file.</p>
        <p>Sekarang print manual (Ctrl+P) untuk tes.</p>
    </div>
</body>
</html>
HTML;

// Get printer list
$printers = shell_exec('powershell.exe -NoProfile -Command "Get-Printer | Select-Object -ExpandProperty Name"');
$printerList = array_filter(explode("\n", $printers));

?>
<!DOCTYPE html>
<html>
<head>
    <title>Debug Print Service</title>
    <style>
        body { font-family: Arial; margin: 20px; background: #f5f5f5; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 20px; border-radius: 5px; }
        button { padding: 10px 20px; margin: 5px; cursor: pointer; }
        .success { background: #4CAF50; color: white; }
        .error { background: #f44336; color: white; }
        #output { background: #f0f0f0; padding: 10px; margin-top: 10px; border-radius: 3px; min-height: 100px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🖨️ Test Print Service Debug</h1>
        
        <div>
            <h3>Printer List:</h3>
            <select id="printerSelect">
                <?php foreach($printerList as $printer): ?>
                    <option><?php echo htmlspecialchars(trim($printer)); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <h3>Test Actions:</h3>
            <button class="success" onclick="testSimple()">🔧 Test Simple Endpoint</button>
            <button class="success" onclick="testPrint()">📤 Test Print</button>
            <button onclick="testFirefox()">🔥 Test Firefox Buka</button>
            <button onclick="clearOutput()">🗑️ Clear</button>
        </div>

        <div id="output">Waiting for test...</div>
    </div>

    <script>
        function log(msg, type = 'info') {
            const out = document.getElementById('output');
            const time = new Date().toLocaleTimeString();
            const color = type === 'error' ? 'red' : (type === 'success' ? 'green' : 'black');
            out.innerHTML += `<div><span style="color: ${color};">[${time}] ${msg}</span></div>`;
            out.scrollTop = out.scrollHeight;
        }

        function clearOutput() {
            document.getElementById('output').innerHTML = '';
        }

        function getBasePath() {
            return window.location.pathname.replace(/\/[^\/]*$/, '');
        }

        async function testSimple() {
            log('🔄 Testing simple endpoint...');
            const basePath = getBasePath();
            
            try {
                const response = await fetch(basePath + '/api/print-test-simple.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ test: true })
                });

                log('📍 Status: ' + response.status);
                const text = await response.text();
                log('📋 Response: ' + text);
                
                try {
                    const data = JSON.parse(text);
                    log('✅ JSON Valid - PHP version: ' + data.php_version, 'success');
                } catch (e) {
                    log('❌ JSON Invalid: ' + e.message, 'error');
                }
            } catch (error) {
                log('❌ Exception: ' + error.message, 'error');
            }
        }

        async function testPrint() {
            log('🔄 Mengirim request print...');
            const printer = document.getElementById('printerSelect').value;
            const basePath = getBasePath();
            
            if (!printer) {
                log('❌ Pilih printer dulu!', 'error');
                return;
            }

            try {
                const response = await fetch(basePath + '/api/print-service.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        printer_name: printer,
                        html_content: '<h1>TEST PRINT</h1><p>Waktu: ' + new Date().toLocaleString() + '</p>',
                        printer_type: 'large'
                    })
                });

                log('📍 Status: ' + response.status);
                const rawText = await response.text();
                log('📋 Raw Response: ' + rawText.substring(0, 300));
                
                try {
                    const data = JSON.parse(rawText);
                    
                    if (data.success) {
                        log('✅ ' + data.message, 'success');
                        log('📍 Printer: ' + data.printer);
                    } else {
                        log('❌ Error: ' + data.error, 'error');
                    }
                } catch (parseError) {
                    log('❌ JSON Parse Error: ' + parseError.message, 'error');
                    log('Full Response: ' + rawText, 'error');
                }
            } catch (error) {
                log('❌ Exception: ' + error.message, 'error');
            }
        }

        function testFirefox() {
            log('🔄 Testing Firefox executable...');
            const paths = [
                'C:\\Program Files\\Mozilla Firefox\\firefox.exe',
                'C:\\Program Files (x86)\\Mozilla Firefox\\firefox.exe'
            ];
            log('Paths to check: ' + paths.join(' | '));
        }
    </script>
</body>
</html>
