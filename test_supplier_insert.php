<?php
include 'db.php';

echo "=== TESTING SUPPLIER INSERT ===\n\n";

// Test inserting a supplier
$sql = "INSERT INTO pemasok (nama, telepon, alamat) VALUES (?, ?, ?)";
$stmt = $conn->prepare($sql);

if ($stmt) {
    $nama = "Test Supplier";
    $telepon = "08123456789";
    $alamat = "Jl. Test No. 123";

    $stmt->bind_param("sss", $nama, $telepon, $alamat);

    if ($stmt->execute()) {
        echo "✓ Supplier insert successful\n";
        echo "✓ Inserted ID: " . $stmt->insert_id . "\n";
    } else {
        echo "✗ Insert failed: " . $stmt->error . "\n";
    }

    $stmt->close();
} else {
    echo "✗ Prepare failed: " . $conn->error . "\n";
}

// Test selecting the inserted data
echo "\n=== VERIFYING INSERTED DATA ===\n\n";
$result = $conn->query("SELECT * FROM pemasok WHERE nama = 'Test Supplier'");
if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo "ID: " . $row['id'] . "\n";
    echo "Nama: " . $row['nama'] . "\n";
    echo "Telepon: " . $row['telepon'] . "\n";
    echo "Alamat: " . $row['alamat'] . "\n";
    echo "✓ Data retrieval successful\n";
} else {
    echo "✗ Data retrieval failed\n";
}

$conn->close();
?>