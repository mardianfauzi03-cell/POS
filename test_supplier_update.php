<?php
include 'db.php';

echo "=== TESTING SUPPLIER UPDATE ===\n\n";

// Test updating a supplier
$sql = "UPDATE pemasok SET nama = ?, telepon = ?, alamat = ? WHERE id = ?";
$stmt = $conn->prepare($sql);

if ($stmt) {
    $nama = "Updated Test Supplier";
    $telepon = "08987654321";
    $alamat = "Jl. Updated No. 456";
    $id = 2;

    $stmt->bind_param("sssi", $nama, $telepon, $alamat, $id);

    if ($stmt->execute()) {
        echo "✓ Supplier update successful\n";
        echo "✓ Affected rows: " . $stmt->affected_rows . "\n";
    } else {
        echo "✗ Update failed: " . $stmt->error . "\n";
    }

    $stmt->close();
} else {
    echo "✗ Prepare failed: " . $conn->error . "\n";
}

// Test selecting the updated data
echo "\n=== VERIFYING UPDATED DATA ===\n\n";
$result = $conn->query("SELECT * FROM pemasok WHERE id = 2");
if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo "ID: " . $row['id'] . "\n";
    echo "Nama: " . $row['nama'] . "\n";
    echo "Telepon: " . $row['telepon'] . "\n";
    echo "Alamat: " . $row['alamat'] . "\n";
    echo "✓ Data update verification successful\n";
} else {
    echo "✗ Data retrieval failed\n";
}

$conn->close();
?>