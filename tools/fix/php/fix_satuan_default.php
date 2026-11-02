<?php
session_start();
require_once 'config/db.php';
header('Content-Type: text/html; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    die("Silakan login terlebih dahulu");
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Fix Satuan Default Produk Beras</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { padding: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .success { background: #d4edda; padding: 10px; border-left: 4px solid #28a745; margin: 10px 0; }
        .warning { background: #fff3cd; padding: 10px; border-left: 4px solid #ffc107; margin: 10px 0; }
        .error { background: #f8d7da; padding: 10px; border-left: 4px solid #dc3545; margin: 10px 0; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Fix Satuan Default Produk Beras</h1>
        <p class="text-muted">Tool ini akan memastikan semua produk beras memiliki satuan "karung" sebagai default (jika tersedia)</p>
        <hr>
        
<?php
if (isset($_POST['fix_all'])) {
    echo "<h3>📝 Proses Perbaikan:</h3>";
    
    // Get all beras products
    $query = "SELECT p.id, p.kode, p.nama FROM produk p WHERE p.kode LIKE 'BR%' ORDER BY p.kode";
    $result = $conn->query($query);
    
    $fixed = 0;
    $skipped = 0;
    $errors = 0;
    
    while ($produk = $result->fetch_assoc()) {
        $produk_id = $produk['id'];
        $kode = $produk['kode'];
        $nama = $produk['nama'];
        
        // Cek apakah produk punya satuan "karung"
        $cek_karung = $conn->query("SELECT ps.id as ps_id, ps.is_default 
                                    FROM produk_satuan ps 
                                    JOIN satuan s ON s.id = ps.satuan_id 
                                    WHERE ps.produk_id = $produk_id AND s.nama_satuan = 'karung'");
        
        if ($cek_karung && $cek_karung->num_rows > 0) {
            $karung_data = $cek_karung->fetch_assoc();
            $ps_id = $karung_data['ps_id'];
            $is_default = $karung_data['is_default'];
            
            if ($is_default == 1) {
                echo "<div class='success'>✅ <strong>$kode - $nama</strong>: Satuan karung sudah default</div>";
                $skipped++;
            } else {
                // Set karung as default
                $conn->query("UPDATE produk_satuan SET is_default = 0 WHERE produk_id = $produk_id");
                $update = $conn->query("UPDATE produk_satuan SET is_default = 1 WHERE id = $ps_id");
                
                if ($update) {
                    echo "<div class='success'>✅ <strong>$kode - $nama</strong>: Satuan karung berhasil dijadikan default</div>";
                    $fixed++;
                } else {
                    echo "<div class='error'>❌ <strong>$kode - $nama</strong>: Error - " . $conn->error . "</div>";
                    $errors++;
                }
            }
        } else {
            // Produk tidak punya satuan karung, cek satuan lain
            $cek_satuan = $conn->query("SELECT ps.id as ps_id, s.nama_satuan, ps.is_default,
                                       COALESCE(ps.konversi_override, s.konversi) as konversi
                                       FROM produk_satuan ps 
                                       JOIN satuan s ON s.id = ps.satuan_id 
                                       WHERE ps.produk_id = $produk_id
                                       ORDER BY ps.is_default DESC, konversi DESC");
            
            if ($cek_satuan && $cek_satuan->num_rows > 0) {
                $satuan_data = $cek_satuan->fetch_assoc();
                $satuan_nama = $satuan_data['nama_satuan'];
                $is_default = $satuan_data['is_default'];
                
                if ($is_default == 1) {
                    echo "<div class='warning'>⚠️ <strong>$kode - $nama</strong>: Tidak punya satuan karung, default saat ini: <strong>$satuan_nama</strong></div>";
                } else {
                    // Set satuan terbesar sebagai default
                    $ps_id = $satuan_data['ps_id'];
                    $conn->query("UPDATE produk_satuan SET is_default = 0 WHERE produk_id = $produk_id");
                    $update = $conn->query("UPDATE produk_satuan SET is_default = 1 WHERE id = $ps_id");
                    
                    if ($update) {
                        echo "<div class='success'>✅ <strong>$kode - $nama</strong>: Satuan $satuan_nama dijadikan default (tidak ada karung)</div>";
                        $fixed++;
                    } else {
                        echo "<div class='error'>❌ <strong>$kode - $nama</strong>: Error - " . $conn->error . "</div>";
                        $errors++;
                    }
                }
            } else {
                echo "<div class='error'>❌ <strong>$kode - $nama</strong>: Tidak punya satuan sama sekali!</div>";
                $errors++;
            }
        }
    }
    
    echo "<hr>";
    echo "<h4>📊 Ringkasan:</h4>";
    echo "<p><strong>✅ Diperbaiki:</strong> $fixed produk</p>";
    echo "<p><strong>⏭️ Dilewati (sudah benar):</strong> $skipped produk</p>";
    echo "<p><strong>❌ Error:</strong> $errors produk</p>";
    echo "<hr>";
    echo "<a href='debug_satuan_produk.php' class='btn btn-info' target='_blank'>🔍 Cek Hasil di Debug Tool</a> ";
    echo "<a href='modules/products/products.php' class='btn btn-primary'>📦 Ke Menu Produk</a>";
    
} else {
?>
        <div class="alert alert-warning">
            <h5>⚠️ Peringatan:</h5>
            <p>Tool ini akan:</p>
            <ul>
                <li>Mencari semua produk dengan kode <strong>BR*</strong> (produk beras)</li>
                <li>Jika produk punya satuan <strong>karung</strong>, akan dijadikan default</li>
                <li>Jika tidak punya karung, satuan dengan konversi terbesar yang akan dijadi default</li>
                <li>Satuan lain akan dijadikan non-default</li>
            </ul>
            <p><strong>Pastikan Anda sudah backup database sebelum melanjutkan!</strong></p>
        </div>
        
        <form method="POST">
            <button type="submit" name="fix_all" class="btn btn-success btn-lg">
                <i class="fas fa-wrench"></i> Fix Semua Satuan Default
            </button>
            <a href="debug_satuan_produk.php" class="btn btn-info btn-lg" target="_blank">
                <i class="fas fa-search"></i> Cek Status Saat Ini
            </a>
        </form>
<?php
}
?>
    </div>
</body>
</html>
