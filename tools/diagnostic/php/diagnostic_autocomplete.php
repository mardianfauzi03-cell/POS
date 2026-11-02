<?php
session_start();
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/config/db.php';

echo "<!DOCTYPE html>
<html>
<head>
<meta charset='UTF-8'>
<title>Diagnostic Autocomplete</title>
<style>
body { font-family: Arial; background: #f5f5f5; padding: 20px; }
.container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; }
h2 { color: #333; border-bottom: 2px solid #667eea; padding-bottom: 10px; }
.pass { color: #28a745; font-weight: bold; }
.fail { color: #dc3545; font-weight: bold; }
.info { background: #e7f3ff; padding: 10px; border-radius: 4px; margin: 10px 0; border-left: 4px solid #2196F3; }
table { width: 100%; border-collapse: collapse; margin-top: 10px; }
table td { padding: 8px; border: 1px solid #ddd; }
table th { background: #667eea; color: white; padding: 10px; text-align: left; }
</style>
</head>
<body>
<div class='container'>
<h1>🔍 Diagnostic Autocomplete - Menu Transaksi/Sales</h1>";

// Test 1: Database Connection
echo "<h2>✓ Test 1: Database Connection</h2>";
if ($conn->connect_error) {
    echo "<div class='fail'>❌ GAGAL: " . $conn->connect_error . "</div>";
} else {
    echo "<div class='pass'>✓ BERHASIL: Connected to " . $conn->server_info . "</div>";
}

// Test 2: Check Produk Table Structure
echo "<h2>✓ Test 2: Struktur Tabel 'produk'</h2>";
$result = $conn->query("DESC produk");
if ($result && $result->num_rows > 0) {
    echo "<table><tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th></tr>";
    $cols = [];
    while($row = $result->fetch_assoc()) {
        $cols[] = $row['Field'];
        echo "<tr><td>{$row['Field']}</td><td>{$row['Type']}</td><td>{$row['Null']}</td><td>{$row['Key']}</td></tr>";
    }
    echo "</table>";
    echo "<div class='info'>Kolom ditemukan: " . implode(', ', $cols) . "</div>";
} else {
    echo "<div class='fail'>❌ Tabel produk tidak ditemukan!</div>";
}

// Test 3: Produk Data Sample
echo "<h2>✓ Test 3: Sample Data Produk</h2>";
$result = $conn->query("SELECT COUNT(*) as cnt FROM produk");
$row = $result->fetch_assoc();
echo "<div class='info'>Total produk di database: <strong>" . $row['cnt'] . "</strong></div>";

if ($row['cnt'] > 0) {
    $result = $conn->query("SELECT id, kode, nama, harga_jual, stok FROM produk LIMIT 5");
    echo "<table><tr><th>ID</th><th>Kode</th><th>Nama</th><th>Harga Jual</th><th>Stok</th></tr>";
    while($row = $result->fetch_assoc()) {
        echo "<tr><td>{$row['id']}</td><td>{$row['kode']}</td><td>{$row['nama']}</td><td>Rp " . number_format($row['harga_jual']) . "</td><td>{$row['stok']}</td></tr>";
    }
    echo "</table>";
} else {
    echo "<div class='fail'>⚠️ TIDAK ADA DATA PRODUK! Tambahkan produk terlebih dahulu.</div>";
}

// Test 4: Check get_products.php File
echo "<h2>✓ Test 4: File get_products.php</h2>";
$path_sales = __DIR__ . '/modules/sales/get_products.php';
$path_utils = __DIR__ . '/utils/get_products.php';

echo "<table>";
echo "<tr><th>Path</th><th>Status</th><th>File Size</th></tr>";

if (file_exists($path_sales)) {
    echo "<tr><td><code>modules/sales/get_products.php</code></td><td class='pass'>✓ Ada</td><td>" . filesize($path_sales) . " bytes</td></tr>";
} else {
    echo "<tr><td><code>modules/sales/get_products.php</code></td><td class='fail'>❌ Tidak Ada</td><td>-</td></tr>";
}

if (file_exists($path_utils)) {
    echo "<tr><td><code>utils/get_products.php</code> (DUPLIKAT LAMA)</td><td class='fail'>⚠️ Ada (Harus dihapus)</td><td>" . filesize($path_utils) . " bytes</td></tr>";
} else {
    echo "<tr><td><code>utils/get_products.php</code> (DUPLIKAT LAMA)</td><td class='pass'>✓ Tidak Ada (Benar)</td><td>-</td></tr>";
}

echo "</table>";

// Test 5: Check jQuery UI Files
echo "<h2>✓ Test 5: jQuery UI Library</h2>";
$jquery_ui_css = __DIR__ . '/assets/vendor/jquery-ui/jquery-ui.css';
$jquery_ui_js = __DIR__ . '/assets/vendor/jquery-ui/jquery-ui.min.js';

echo "<table>";
echo "<tr><th>File</th><th>Status</th><th>Size</th></tr>";
echo "<tr><td>jquery-ui.css</td><td>" . (file_exists($jquery_ui_css) ? "<span class='pass'>✓ Ada</span>" : "<span class='fail'>❌ Tidak Ada</span>") . "</td><td>" . (file_exists($jquery_ui_css) ? filesize($jquery_ui_css) . " bytes" : "-") . "</td></tr>";
echo "<tr><td>jquery-ui.min.js</td><td>" . (file_exists($jquery_ui_js) ? "<span class='pass'>✓ Ada</span>" : "<span class='fail'>❌ Tidak Ada</span>") . "</td><td>" . (file_exists($jquery_ui_js) ? filesize($jquery_ui_js) . " bytes" : "-") . "</td></tr>";
echo "</table>";

// Test 6: Session Check
echo "<h2>✓ Test 6: Session & User</h2>";
if (isset($_SESSION['loggedin'])) {
    echo "<div class='pass'>✓ Logged In</div>";
    echo "<div class='info'>Username: " . htmlspecialchars($_SESSION['username'] ?? 'N/A') . "<br>ID: " . htmlspecialchars($_SESSION['id'] ?? 'N/A') . "</div>";
} else {
    echo "<div class='fail'>❌ NOT LOGGED IN</div>";
}

// Test 7: Check Produk Satuan
echo "<h2>✓ Test 7: Tabel produk_satuan</h2>";
$result = $conn->query("DESC produk_satuan");
if ($result && $result->num_rows > 0) {
    echo "<div class='pass'>✓ Tabel ada</div>";
    $result = $conn->query("SELECT COUNT(*) as cnt FROM produk_satuan");
    $row = $result->fetch_assoc();
    echo "<div class='info'>Total satuan produk: <strong>" . $row['cnt'] . "</strong></div>";
} else {
    echo "<div class='fail'>⚠️ Tabel produk_satuan tidak ada (opsional)</div>";
}

// Test 8: Simulate get_products.php Response
echo "<h2>✓ Test 8: Simulasi AJAX Response (get_products.php)</h2>";
$query = "SELECT id, kode, nama, harga_jual, harga_beli, stok FROM produk ORDER BY nama LIMIT 3";
$result = $conn->query($query);
$products = [];
if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $product_id = $row['id'];
        
        // Get satuan
        $satuan_query = "SELECT ps.id as ps_id, s.id as satuan_id, s.nama_satuan, s.konversi, ps.harga_jual as satuan_harga, ps.is_default
                         FROM produk_satuan ps
                         JOIN satuan s ON ps.satuan_id = s.id
                         WHERE ps.produk_id = ?
                         ORDER BY s.konversi ASC";
        $satuan_stmt = $conn->prepare($satuan_query);
        if ($satuan_stmt) {
            $satuan_stmt->bind_param("i", $product_id);
            $satuan_stmt->execute();
            $satuan_result = $satuan_stmt->get_result();
            
            $satuan_list = [];
            $default_satuan = null;
            
            while ($satuan_row = $satuan_result->fetch_assoc()) {
                $satuan_list[] = $satuan_row;
                if ($satuan_row['is_default']) {
                    $default_satuan = $satuan_row;
                }
            }
            $satuan_stmt->close();
            
            if (empty($satuan_list)) {
                $satuan_list = array(array(
                    'ps_id' => null,
                    'satuan_id' => null,
                    'nama_satuan' => '',
                    'konversi' => 0,
                    'satuan_harga' => $row['harga_jual'],
                    'is_default' => true
                ));
                $default_satuan = $satuan_list[0];
            }
            
            $row['satuan_list'] = $satuan_list;
            $row['default_satuan'] = $default_satuan;
        }
        $products[] = $row;
    }
    
    echo "<pre style='background: #f0f0f0; padding: 10px; border-radius: 4px; overflow-x: auto;'>";
    echo htmlspecialchars(json_encode($products, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo "</pre>";
} else {
    echo "<div class='fail'>⚠️ Tidak ada data produk</div>";
}

echo "
</div>
</body>
</html>";
?>
