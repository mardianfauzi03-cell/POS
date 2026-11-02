<?php
include __DIR__ . '/config/db.php';

$tables = ['log_aktivitas', 'penyesuaian_stok'];

foreach ($tables as $table) {
    echo "<h2>Checking: $table</h2>";
    
    // Check if table exists
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result && $result->num_rows > 0) {
        echo "✅ Table EXISTS<br>";
        
        // Get columns
        $cols = $conn->query("DESCRIBE $table");
        echo "<table border='1' cellpadding='5'>";
        echo "<tr><th>Field</th><th>Type</th></tr>";
        while ($col = $cols->fetch_assoc()) {
            echo "<tr><td>{$col['Field']}</td><td>{$col['Type']}</td></tr>";
        }
        echo "</table><br>";
    } else {
        echo "❌ Table DOES NOT EXIST<br>";
    }
}

// Now test the actual queries used in modules
echo "<hr>";
echo "<h2>Testing Queries</h2>";

echo "<h3>log_aktivitas query test:</h3>";
$sql = "SELECT la.id, la.deskripsi, la.tabel, la.tabel_id, la.dibuat_pada, 
        p.nama_lengkap, p.nama_pengguna
        FROM log_aktivitas la 
        LEFT JOIN pengguna p ON la.pengguna_id = p.id 
        ORDER BY la.dibuat_pada DESC
        LIMIT 20";

if ($stmt = $conn->prepare($sql)) {
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        echo "✅ Query works! Rows: " . $result->num_rows . "<br>";
    } else {
        echo "❌ " . $stmt->error . "<br>";
    }
} else {
    echo "❌ " . $conn->error . "<br>";
}

echo "<h3>penyesuaian_stok query test:</h3>";
$sql = "SELECT ps.id, ps.produk_id, ps.jumlah, ps.tipe_penyesuaian, ps.keterangan, 
        ps.pengguna_id, ps.tanggal_penyesuaian,
        pr.kode_produk, pr.nama_produk,
        p.nama_lengkap
        FROM penyesuaian_stok ps
        LEFT JOIN produk pr ON ps.produk_id = pr.id
        LEFT JOIN pengguna p ON ps.pengguna_id = p.id
        ORDER BY ps.tanggal_penyesuaian DESC
        LIMIT 20";

if ($stmt = $conn->prepare($sql)) {
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        echo "✅ Query works! Rows: " . $result->num_rows . "<br>";
    } else {
        echo "❌ " . $stmt->error . "<br>";
    }
} else {
    echo "❌ " . $conn->error . "<br>";
}

$conn->close();
?>
