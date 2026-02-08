<?php
include 'db.php';

echo "=== TESTING DATABASE CONNECTION AND SCHEMA ===\n\n";

// Test basic queries on key tables
$tests = [
    'pengguna' => "SELECT COUNT(*) as count FROM pengguna",
    'produk' => "SELECT COUNT(*) as count FROM produk",
    'penjualan' => "SELECT COUNT(*) as count FROM penjualan",
    'pemasok' => "SELECT COUNT(*) as count FROM pemasok",
    'pembelian' => "SELECT COUNT(*) as count FROM pembelian",
    'pelanggan' => "SELECT COUNT(*) as count FROM pelanggan"
];

foreach ($tests as $table => $query) {
    echo "Testing table: $table\n";
    $result = $conn->query($query);
    if ($result) {
        $row = $result->fetch_assoc();
        echo "✓ Query successful, found {$row['count']} records\n";
    } else {
        echo "✗ Query failed: " . $conn->error . "\n";
    }
    echo "\n";
}

// Test login query structure
echo "Testing login query structure:\n";
$test_username = 'admin';
$stmt = $conn->prepare("SELECT id, nama_pengguna, kata_sandi, peran FROM pengguna WHERE nama_pengguna = ?");
if ($stmt) {
    $stmt->bind_param("s", $test_username);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        echo "✓ Login query structure works\n";
    } else {
        echo "✗ Login query failed: " . $stmt->error . "\n";
    }
    $stmt->close();
} else {
    echo "✗ Prepared statement failed: " . $conn->error . "\n";
}

echo "\n=== DATABASE SCHEMA VERIFICATION COMPLETE ===\n";

$conn->close();
?>