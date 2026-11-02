<?php
/**
 * Test file untuk debugging modul Pengiriman (PO & Pengiriman Antar Toko)
 */
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>🧪 Test Delivery Modules</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { padding: 20px; background: #f5f5f5; }
        .test-section { background: white; padding: 20px; margin: 15px 0; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .success { color: #28a745; font-weight: bold; }
        .error { color: #dc3545; font-weight: bold; }
        .warning { color: #ffc107; font-weight: bold; }
        pre { background: #263238; color: #aed581; padding: 15px; border-radius: 5px; overflow: auto; }
        .btn-test { margin: 5px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🧪 Test Delivery Modules</h1>
        <p>User: <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong></p>
        
        <!-- Test 1: JavaScript Files -->
        <div class="test-section">
            <h3>1. JavaScript Files Check</h3>
            <div id="js-test">
                <p>⏳ Checking JavaScript files...</p>
            </div>
        </div>
        
        <!-- Test 2: API Endpoints -->
        <div class="test-section">
            <h3>2. API Endpoints Test</h3>
            <div class="mb-3">
                <button class="btn btn-primary btn-test" onclick="testAPI('get_produk_list')">Test get_produk_list.php</button>
                <button class="btn btn-primary btn-test" onclick="testAPI('get_produk_detail', 1)">Test get_produk_detail.php</button>
            </div>
            <div id="api-results"></div>
        </div>
        
        <!-- Test 3: Form Elements -->
        <div class="test-section">
            <h3>3. Form Elements Check</h3>
            <div class="mb-3">
                <button class="btn btn-info btn-test" onclick="checkPOForm()">Check PO Form</button>
                <button class="btn btn-info btn-test" onclick="checkDeliveryForm()">Check Delivery Form</button>
            </div>
            <div id="form-results"></div>
        </div>
        
        <!-- Test 4: Console Logs -->
        <div class="test-section">
            <h3>4. Console Logs</h3>
            <p>Open browser console (F12) to see detailed logs</p>
            <div id="console-output" style="font-family: monospace; background: #f8f9fa; padding: 10px; border-radius: 5px; max-height: 300px; overflow-y: auto;">
                <em>Console messages will appear in your browser's developer console (Press F12)</em>
            </div>
        </div>
        
        <hr>
        <div class="d-flex gap-2">
            <a href="po_barang.php" class="btn btn-success">Go to PO Barang</a>
            <a href="pengiriman_antar_toko.php" class="btn btn-success">Go to Pengiriman Antar Toko</a>
            <a href="test_api_produk.php" class="btn btn-warning">Go to API Test</a>
        </div>
    </div>
    
    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script>
        console.log('=== DELIVERY MODULES TEST STARTED ===');
        
        // Test 1: Check JS files
        function checkJSFiles() {
            const files = [
                'assets/js/common.js',
                'assets/js/modules/delivery/po-barang.js',
                'assets/js/modules/delivery/pengiriman-antar-toko.js'
            ];
            
            let html = '<ul>';
            let allOk = true;
            
            files.forEach(function(file) {
                $.ajax({
                    url: file,
                    type: 'HEAD',
                    async: false,
                    success: function() {
                        html += '<li class="success">✓ ' + file + ' - OK</li>';
                    },
                    error: function() {
                        html += '<li class="error">✗ ' + file + ' - NOT FOUND</li>';
                        allOk = false;
                    }
                });
            });
            
            html += '</ul>';
            if (allOk) {
                html += '<p class="success">All JavaScript files are accessible!</p>';
            } else {
                html += '<p class="error">Some JavaScript files are missing!</p>';
            }
            
            $('#js-test').html(html);
        }
        
        // Test 2: Test API
        function testAPI(endpoint, id = null) {
            let url = 'api/' + endpoint + '.php';
            if (id) {
                url += '?id=' + id;
            }
            
            console.log('Testing API:', url);
            
            $('#api-results').html('<p>⏳ Testing ' + endpoint + '...</p>');
            
            $.ajax({
                url: url,
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    console.log('API Success:', data);
                    let html = '<div class="alert alert-success">';
                    html += '<strong class="success">✓ ' + endpoint + ' - SUCCESS</strong><br>';
                    html += '<strong>Response Type:</strong> ' + (Array.isArray(data) ? 'Array' : typeof data) + '<br>';
                    if (Array.isArray(data)) {
                        html += '<strong>Count:</strong> ' + data.length + ' items<br>';
                    }
                    html += '<pre>' + JSON.stringify(data, null, 2).substring(0, 500) + (JSON.stringify(data).length > 500 ? '...' : '') + '</pre>';
                    html += '</div>';
                    $('#api-results').html(html);
                },
                error: function(xhr, status, error) {
                    console.error('API Error:', status, error);
                    let html = '<div class="alert alert-danger">';
                    html += '<strong class="error">✗ ' + endpoint + ' - FAILED</strong><br>';
                    html += '<strong>Status:</strong> ' + status + '<br>';
                    html += '<strong>Error:</strong> ' + error + '<br>';
                    html += '<strong>Response:</strong><br>';
                    html += '<pre>' + xhr.responseText + '</pre>';
                    html += '</div>';
                    $('#api-results').html(html);
                }
            });
        }
        
        // Test 3: Check forms (would need to navigate to pages)
        function checkPOForm() {
            $('#form-results').html('<div class="alert alert-info">Navigate to <a href="po_barang.php">PO Barang page</a> and check browser console (F12)</div>');
            console.log('To check PO Form:');
            console.log('1. Go to po_barang.php');
            console.log('2. Open console (F12)');
            console.log('3. Look for "PO Barang JS loaded"');
            console.log('4. Click "Tambah Barang" button');
            console.log('5. Check if dropdown loads products');
        }
        
        function checkDeliveryForm() {
            $('#form-results').html('<div class="alert alert-info">Navigate to <a href="pengiriman_antar_toko.php">Pengiriman Antar Toko page</a> and check browser console (F12)</div>');
            console.log('To check Delivery Form:');
            console.log('1. Go to pengiriman_antar_toko.php');
            console.log('2. Open console (F12)');
            console.log('3. Look for "Pengiriman Antar Toko JS loaded"');
            console.log('4. Click "Tambah Barang" button');
            console.log('5. Check if dropdown loads products');
        }
        
        // Run tests on load
        $(document).ready(function() {
            console.log('Testing delivery modules...');
            checkJSFiles();
            
            // Show instructions
            console.log('%c=== TESTING INSTRUCTIONS ===', 'color: #0066cc; font-weight: bold; font-size: 16px;');
            console.log('1. Check if all files are loaded (green checks above)');
            console.log('2. Test API endpoints using the buttons');
            console.log('3. Navigate to PO Barang or Pengiriman pages');
            console.log('4. Make sure to HARD REFRESH (Ctrl+Shift+R) to clear cache!');
            console.log('%c=== END INSTRUCTIONS ===', 'color: #0066cc; font-weight: bold;');
        });
    </script>
</body>
</html>
