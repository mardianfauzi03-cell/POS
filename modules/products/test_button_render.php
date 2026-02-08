<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Get one non-default satuan for testing
$sql = "SELECT ps.id, ps.produk_id, ps.satuan_id, ps.harga_jual, p.id as prod_id, s.nama_satuan 
        FROM produk_satuan ps
        JOIN produk p ON ps.produk_id = p.id
        JOIN satuan s ON ps.satuan_id = s.id
        WHERE ps.is_default = 0
        LIMIT 1";

$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $ps_id = $row['id'];
    $product_id = $row['produk_id'];
    $satuan_id = $row['satuan_id'];
    $harga = $row['harga_jual'];
    $nama_satuan = $row['nama_satuan'];
    
    echo "<h2>Test Button Rendering</h2>";
    echo "<p><strong>PS ID:</strong> $ps_id</p>";
    echo "<p><strong>Product ID:</strong> $product_id</p>";
    echo "<p><strong>Satuan ID:</strong> $satuan_id</p>";
    echo "<p><strong>Harga:</strong> $harga</p>";
    echo "<p><strong>Nama Satuan:</strong> $nama_satuan</p>";
    
    // Simulate the button rendering from products.php
    $hargaDisplay = number_format($harga, 0, ',', '.');
    
    echo "<h3>Generated HTML (from products.php logic):</h3>";
    echo "<pre>";
    $html = "<button type=\"button\" class=\"btn btn-sm btn-warning\" onclick=\"editHargaSatuanModal(" . $ps_id . ", " . $product_id . ", " . $satuan_id . ", " . $harga . ")\" title=\"Edit harga\"><i class=\"fas fa-edit\"></i></button>";
    echo htmlspecialchars($html);
    echo "</pre>";
    
    echo "<h3>Rendered Button:</h3>";
    echo "<span style='display:flex; gap:6px; align-items:center;'>";
    echo "<span>Rp " . $hargaDisplay . "</span>";
    echo $html;
    echo "</span>";
    
    echo "<h3>Test Click Handler:</h3>";
    echo "<p>Buka F12 Console, klik button di atas, dan lihat console.log messages</p>";
    
} else {
    echo "<p>Tidak ada satuan non-default untuk testing</p>";
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
</head>
<body style="padding: 20px;">
    <script>
    function editHargaSatuanModal(psId, productId, satuanId, currentHarga) {
        console.log('=== editHargaSatuanModal Called ===');
        console.log('Parameters:', {psId, productId, satuanId, currentHarga});
        
        const newHarga = prompt('Edit harga satuan (Rp):', currentHarga);
        console.log('User input harga:', newHarga);
        
        if (newHarga === null) {
            console.log('User cancelled');
            return;
        }
        
        const parsedHarga = parseInt(newHarga) || 0;
        console.log('Parsed harga:', parsedHarga);
        
        if (parsedHarga <= 0) {
            alert('Harga harus lebih dari 0');
            return;
        }
        
        const fetchBody = 'produk_id=' + productId + '&satuan_id=' + satuanId + '&harga_jual=' + parsedHarga;
        console.log('Fetch body:', fetchBody);
        
        fetch('process_produk_satuan.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: fetchBody
        })
        .then(response => {
            console.log('Response status:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('Response data:', data);
            if (data.success) {
                alert('Harga satuan berhasil diupdate!');
                console.log('Success! Reloading table...');
                // reloadSatuanTableEditKP(productId);
            } else {
                alert(data.message || 'Gagal menyimpan harga satuan');
            }
        })
        .catch(error => {
            console.error('Fetch error:', error);
            alert('Terjadi kesalahan: ' + error.message);
        });
    }
    </script>
</body>
</html>
