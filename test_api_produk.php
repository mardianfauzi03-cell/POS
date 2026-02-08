<?php
/**
 * Test file untuk mengecek API get_produk_list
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
    <title>Test API Produk</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .result { background: #f8f9fa; padding: 20px; margin: 15px 0; border-radius: 8px; border-left: 4px solid #007bff; }
        .error { background: #ffebee; color: #c62828; border-left-color: #c62828; }
        .success { background: #e8f5e9; color: #2e7d32; border-left-color: #2e7d32; }
        .warning { background: #fff3cd; color: #856404; border-left-color: #ffc107; }
        pre { background: #263238; color: #aed581; padding: 15px; border-radius: 5px; overflow: auto; font-size: 13px; }
        h1 { color: #333; border-bottom: 3px solid #007bff; padding-bottom: 10px; }
        h2 { color: #555; margin-top: 30px; }
        h3 { color: #666; }
        .btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin: 10px 5px; }
        .btn:hover { background: #0056b3; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        table th { background: #007bff; color: white; padding: 12px; text-align: left; }
        table td { padding: 10px; border-bottom: 1px solid #ddd; }
        table tr:hover { background: #f8f9fa; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🧪 Test API Produk List</h1>
        <p>User: <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong></p>
        
        <h2>1. Test Direct PHP Query</h2>
        <div class="result">
            <?php
            require_once 'config/db.php';
            
            echo "<h3>✓ Database Connection</h3>";
            if ($conn) {
                echo "<p class='success'>Connected to database successfully</p>";
            } else {
                echo "<p class='error'>Database connection failed</p>";
            }
            
            echo "<h3>📊 Query Products</h3>";
            $query = "SELECT id, kode, nama, harga_jual, stok FROM produk ORDER BY nama ASC LIMIT 10";
            echo "<p><strong>SQL:</strong> <code>" . htmlspecialchars($query) . "</code></p>";
            
            $result = $conn->query($query);
            if (!$result) {
                echo "<p class='error'>✗ Query failed: " . htmlspecialchars($conn->error) . "</p>";
            } else {
                $count = $result->num_rows;
                echo "<p class='success'>✓ Query successful, found {$count} products</p>";
                
                if ($count > 0) {
                    echo "<h4>Sample Data (first 10 products):</h4>";
                    echo "<table>";
                    echo "<tr><th>ID</th><th>Kode</th><th>Nama</th><th>Harga</th><th>Stok</th></tr>";
                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['kode']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama']) . "</td>";
                        echo "<td>Rp " . number_format($row['harga_jual'], 0, ',', '.') . "</td>";
                        echo "<td>" . $row['stok'] . "</td>";
                        echo "</tr>";
                    }
                    echo "</table>";
                } else {
                    echo "<p class='warning'>⚠ No products found in database</p>";
                }
            }
            ?>
        </div>
        
        <h2>2. Test API Endpoint (AJAX)</h2>
        <div class="result">
            <p><strong>Endpoint:</strong> <a href="api/get_produk_list.php" target="_blank">api/get_produk_list.php</a></p>
            <p>Testing AJAX request...</p>
            
            <div id="api-test-result">
                <p>⏳ Loading...</p>
            </div>
        </div>
        
        <h2>3. Test Detail Produk</h2>
        <div class="result">
            <p><strong>Endpoint:</strong> <a href="api/get_produk_detail.php?id=1" target="_blank">api/get_produk_detail.php?id=1</a></p>
            
            <div id="detail-test-result">
                <p>⏳ Loading...</p>
            </div>
        </div>
        
        <hr style="margin: 30px 0;">
        <a href="po_barang.php" class="btn">← Back to PO Barang</a>
        <a href="javascript:location.reload()" class="btn" style="background: #28a745;">🔄 Refresh Test</a>
    </div>
    
    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            console.log('Testing API...');
            
            // Test list API
            $.ajax({
                url: 'api/get_produk_list.php',
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    console.log('✓ API Success:', data);
                    let html = '<p class="success">✓ API request successful</p>';
                    html += '<p><strong>Response Type:</strong> ' + (Array.isArray(data) ? 'Array' : typeof data) + '</p>';
                    html += '<p><strong>Product Count:</strong> ' + (Array.isArray(data) ? data.length : 0) + '</p>';
                    
                    if (Array.isArray(data) && data.length > 0) {
                        html += '<h4>Sample (first 5):</h4>';
                        html += '<table><tr><th>ID</th><th>Kode</th><th>Nama</th><th>Stok</th></tr>';
                        for (let i = 0; i < Math.min(5, data.length); i++) {
                            html += '<tr>';
                            html += '<td>' + data[i].id + '</td>';
                            html += '<td>' + data[i].kode + '</td>';
                            html += '<td>' + data[i].nama + '</td>';
                            html += '<td>' + data[i].stok + '</td>';
                            html += '</tr>';
                        }
                        html += '</table>';
                    }
                    
                    html += '<h4>Full JSON Response:</h4>';
                    html += '<pre>' + JSON.stringify(data, null, 2) + '</pre>';
                    $('#api-test-result').html(html);
                },
                error: function(xhr, status, error) {
                    console.error('✗ API Error:', status, error);
                    let html = '<p class="error">✗ API request failed</p>';
                    html += '<p><strong>Status:</strong> ' + status + '</p>';
                    html += '<p><strong>Error:</strong> ' + error + '</p>';
                    html += '<p><strong>HTTP Code:</strong> ' + xhr.status + '</p>';
                    html += '<p><strong>Response:</strong></p>';
                    html += '<pre>' + xhr.responseText + '</pre>';
                    $('#api-test-result').html(html);
                }
            });
            
            // Test detail API with first product
            $.ajax({
                url: 'api/get_produk_detail.php?id=1',
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    console.log('✓ Detail API Success:', data);
                    let html = '<p class="success">✓ Detail API successful</p>';
                    html += '<pre>' + JSON.stringify(data, null, 2) + '</pre>';
                    $('#detail-test-result').html(html);
                },
                error: function(xhr, status, error) {
                    console.error('✗ Detail API Error:', status, error);
                    let html = '<p class="error">✗ Detail request failed: ' + error + '</p>';
                    html += '<pre>' + xhr.responseText + '</pre>';
                    $('#detail-test-result').html(html);
                }
            });
        });
    </script>
</body>
</html>
