<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Get a sample satuan with is_default=0
$sql = "SELECT ps.*, s.nama_satuan FROM produk_satuan ps 
        JOIN satuan s ON ps.satuan_id = s.id 
        WHERE ps.is_default = 0 LIMIT 1";

$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo "<h2>Test Edit Harga Satuan Button</h2>";
    echo "<p><strong>Satuan Produk ID:</strong> " . $row['id'] . "</p>";
    echo "<p><strong>Produk ID:</strong> " . $row['produk_id'] . "</p>";
    echo "<p><strong>Satuan ID:</strong> " . $row['satuan_id'] . "</p>";
    echo "<p><strong>Harga Jual:</strong> " . $row['harga_jual'] . "</p>";
    echo "<p><strong>Nama Satuan:</strong> " . $row['nama_satuan'] . "</p>";
    
    echo "<h3>Generated Button HTML:</h3>";
    $productId = $row['produk_id'];
    $psId = $row['id'];
    $satuanId = $row['satuan_id'];
    $harga = $row['harga_jual'];
    
    echo "<pre>";
    $html = "<button type='button' class='btn btn-sm btn-warning' onclick='editHargaSatuanModal(" . $psId . ", " . $productId . ", " . $satuanId . ", " . $harga . ")' title='Edit harga'><i class='fas fa-edit'></i></button>";
    echo htmlspecialchars($html);
    echo "</pre>";
    
    echo "<h3>Test Button (click to trigger):</h3>";
    echo $html;
    
    echo "<h3>Test Fetch Call:</h3>";
    echo "<button onclick='testFetch()'>Test AJAX Fetch</button>";
} else {
    echo "<p>Tidak ada satuan dengan is_default=0</p>";
}

$conn->close();
?>

<script>
function editHargaSatuanModal(psId, productId, satuanId, currentHarga) {
    console.log('editHargaSatuanModal called:', {psId, productId, satuanId, currentHarga});
    alert('Function called dengan params: psId=' + psId + ', productId=' + productId + ', satuanId=' + satuanId + ', harga=' + currentHarga);
}

function testFetch() {
    const testBody = 'produk_id=1&satuan_id=2&harga_jual=50000';
    console.log('Testing fetch with body:', testBody);
    
    fetch('process_produk_satuan.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: testBody
    })
    .then(r => r.json())
    .then(data => {
        console.log('Response:', data);
        alert('Fetch successful! Response: ' + JSON.stringify(data));
    })
    .catch(err => {
        console.error('Fetch error:', err);
        alert('Fetch error: ' + err.message);
    });
}
</script>
```