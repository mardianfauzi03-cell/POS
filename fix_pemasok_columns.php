<?php
include 'db.php';

echo "=== ADDING MISSING COLUMNS TO PEMASOK TABLE ===\n\n";

$alter_statements = [
    "ALTER TABLE pemasok ADD COLUMN telepon VARCHAR(20) DEFAULT NULL AFTER nama",
    "ALTER TABLE pemasok ADD COLUMN alamat TEXT DEFAULT NULL AFTER telepon"
];

foreach ($alter_statements as $stmt) {
    echo "Executing: $stmt\n";
    if ($conn->query($stmt) === TRUE) {
        echo "✓ Success\n";
    } else {
        echo "✗ Error: " . $conn->error . "\n";
    }
    echo "\n";
}

echo "=== UPDATED PEMASOK TABLE STRUCTURE ===\n\n";

$result = $conn->query("DESCRIBE pemasok");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo "  {$row['Field']} - {$row['Type']}\n";
    }
}

$conn->close();
?>