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
    <title>Fix Satuan Default - Semua Produk</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { padding: 20px; background: #f5f5f5; }
        .container { max-width: 1400px; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .success { background: #d4edda; padding: 8px 12px; border-left: 4px solid #28a745; margin: 5px 0; font-size: 0.9rem; }
        .warning { background: #fff3cd; padding: 8px 12px; border-left: 4px solid #ffc107; margin: 5px 0; font-size: 0.9rem; }
        .error { background: #f8d7da; padding: 8px 12px; border-left: 4px solid #dc3545; margin: 5px 0; font-size: 0.9rem; }
        .info { background: #d1ecf1; padding: 8px 12px; border-left: 4px solid #17a2b8; margin: 5px 0; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Fix Satuan Default - Semua Produk</h1>
        <p class="text-muted">Tool ini akan memastikan SEMUA produk memiliki satuan default</p>
        <hr>
        
<?php
if (isset($_POST['fix_all'])) {
    echo "<h3>📝 Proses Perbaikan:</h3>";
    
    // Get all products
    $query = "SELECT p.id, p.kode, p.nama FROM produk p ORDER BY p.kode";
    $result = $conn->query($query);
    
    $fixed = 0;
    $skipped = 0;
    $errors = 0;
    $created = 0;
    
    while ($produk = $result->fetch_assoc()) {
        $produk_id = $produk['id'];
        $kode = $produk['kode'];
        $nama = $produk['nama'];
        
        // Cek apakah produk sudah punya satuan default
        $cek_default = $conn->query("SELECT COUNT(*) as total FROM produk_satuan WHERE produk_id = $produk_id AND is_default = 1");
        $has_default = $cek_default->fetch_assoc()['total'] > 0;
        
        if ($has_default) {
            echo "<div class='success'>✅ <strong>$kode - $nama</strong>: Sudah punya satuan default</div>";
            $skipped++;
            continue;
        }
        
        // Produk belum punya satuan default
        // Cek apakah produk punya satuan "karung" (untuk produk beras)
        $cek_karung = $conn->query("SELECT ps.id as ps_id 
                                    FROM produk_satuan ps 
                                    JOIN satuan s ON s.id = ps.satuan_id 
                                    WHERE ps.produk_id = $produk_id AND s.nama_satuan = 'karung'
                                    LIMIT 1");
        
        if ($cek_karung && $cek_karung->num_rows > 0) {
            // Ada satuan karung, jadikan default
            $karung_data = $cek_karung->fetch_assoc();
            $ps_id = $karung_data['ps_id'];
            
            $update = $conn->query("UPDATE produk_satuan SET is_default = 1 WHERE id = $ps_id");
            if ($update) {
                echo "<div class='success'>✅ <strong>$kode - $nama</strong>: Satuan <strong>karung</strong> dijadikan default</div>";
                $fixed++;
            } else {
                echo "<div class='error'>❌ <strong>$kode - $nama</strong>: Error set karung - " . $conn->error . "</div>";
                $errors++;
            }
            continue;
        }
        
        // Tidak ada karung, cek satuan dengan konversi terbesar
        $cek_satuan = $conn->query("SELECT ps.id as ps_id, s.nama_satuan,
                                   COALESCE(ps.konversi_override, s.konversi) as konversi
                                   FROM produk_satuan ps 
                                   JOIN satuan s ON s.id = ps.satuan_id 
                                   WHERE ps.produk_id = $produk_id
                                   ORDER BY konversi DESC
                                   LIMIT 1");
        
        if ($cek_satuan && $cek_satuan->num_rows > 0) {
            // Ada satuan lain, jadikan yang terbesar sebagai default
            $satuan_data = $cek_satuan->fetch_assoc();
            $ps_id = $satuan_data['ps_id'];
            $satuan_nama = $satuan_data['nama_satuan'];
            
            $update = $conn->query("UPDATE produk_satuan SET is_default = 1 WHERE id = $ps_id");
            if ($update) {
                echo "<div class='warning'>⚠️ <strong>$kode - $nama</strong>: Satuan <strong>$satuan_nama</strong> dijadikan default (tidak ada karung)</div>";
                $fixed++;
            } else {
                echo "<div class='error'>❌ <strong>$kode - $nama</strong>: Error set $satuan_nama - " . $conn->error . "</div>";
                $errors++;
            }
            continue;
        }
        
        // Produk tidak punya satuan sama sekali, buat satuan default "pcs"
        echo "<div class='info'>ℹ️ <strong>$kode - $nama</strong>: Tidak punya satuan, membuat satuan 'pcs'...</div>";
        
        // Cek apakah satuan "pcs" ada di master
        $cek_pcs = $conn->query("SELECT id FROM satuan WHERE nama_satuan = 'pcs' LIMIT 1");
        if ($cek_pcs && $cek_pcs->num_rows > 0) {
            $pcs_id = $cek_pcs->fetch_assoc()['id'];
            
            // Insert produk_satuan dengan pcs
            $insert = $conn->query("INSERT INTO produk_satuan (produk_id, satuan_id, harga_jual, is_default) 
                                   VALUES ($produk_id, $pcs_id, 0, 1)");
            if ($insert) {
                echo "<div class='success'>✅ <strong>$kode - $nama</strong>: Satuan <strong>pcs</strong> berhasil ditambahkan sebagai default</div>";
                $created++;
            } else {
                echo "<div class='error'>❌ <strong>$kode - $nama</strong>: Error insert pcs - " . $conn->error . "</div>";
                $errors++;
            }
        } else {
            echo "<div class='error'>❌ <strong>$kode - $nama</strong>: Satuan 'pcs' tidak ditemukan di master!</div>";
            $errors++;
        }
    }
    
    echo "<hr>";
    echo "<h4>📊 Ringkasan:</h4>";
    echo "<div class='alert alert-info'>";
    echo "<p><strong>✅ Diperbaiki (set default):</strong> $fixed produk</p>";
    echo "<p><strong>➕ Dibuat baru (insert pcs):</strong> $created produk</p>";
    echo "<p><strong>⏭️ Dilewati (sudah benar):</strong> $skipped produk</p>";
    echo "<p><strong>❌ Error:</strong> $errors produk</p>";
    echo "</div>";
    echo "<hr>";
    echo "<div class='mt-3'>";
    echo "<a href='debug_satuan_produk.php' class='btn btn-info me-2' target='_blank'><i class='fas fa-search'></i> Cek Hasil di Debug Tool</a> ";
    echo "<a href='po_barang.php' class='btn btn-success me-2'><i class='fas fa-box'></i> Test di PO Barang</a> ";
    echo "<a href='pengiriman_antar_toko.php' class='btn btn-warning me-2'><i class='fas fa-truck'></i> Test di Pengiriman</a> ";
    echo "<a href='modules/products/products.php' class='btn btn-primary'><i class='fas fa-list'></i> Ke Menu Produk</a>";
    echo "</div>";
    
} else {
?>
        <div class="alert alert-danger">
            <h5>⚠️ MASALAH TERDETEKSI:</h5>
            <p>Dari screenshot yang Anda kirim, beberapa produk <strong>TIDAK PUNYA SATUAN DEFAULT</strong>:</p>
            <ul>
                <li><strong>BR001</strong> - ROJO LELE 5kg: ⚠️ TIDAK ADA</li>
                <li><strong>BR002</strong> - Beras Medium 10kg: ⚠️ TIDAK ADA</li>
                <li><strong>BR003</strong> - Beras pandan 10kg: ⚠️ TIDAK ADA</li>
                <li><strong>BR25</strong> - ramos 25kg: ⚠️ TIDAK ADA</li>
            </ul>
            <p><strong>Ini sebabnya satuan di PO/Pengiriman jadi "kg" (fallback hardcoded)</strong></p>
        </div>
        
        <div class="alert alert-info">
            <h5>🔧 Solusi Otomatis:</h5>
            <p>Tool ini akan:</p>
            <ol>
                <li>✅ Scan SEMUA produk di database</li>
                <li>✅ Jika produk punya satuan <strong>karung</strong> → jadikan default</li>
                <li>✅ Jika tidak ada karung → satuan dengan <strong>konversi terbesar</strong> jadi default</li>
                <li>✅ Jika tidak punya satuan sama sekali → buat satuan <strong>pcs</strong> sebagai default</li>
            </ol>
        </div>
        
        <div class="alert alert-warning">
            <p><strong>⚠️ Backup database dulu sebelum melanjutkan!</strong></p>
        </div>
        
        <form method="POST">
            <button type="submit" name="fix_all" class="btn btn-success btn-lg me-2">
                <i class="fas fa-magic"></i> Fix Semua Produk Sekarang
            </button>
            <a href="debug_satuan_produk.php" class="btn btn-info btn-lg" target="_blank">
                <i class="fas fa-search"></i> Cek Status Dulu
            </a>
        </form>
<?php
}
?>
    </div>
    
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
