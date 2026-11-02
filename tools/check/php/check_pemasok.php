<?php
include 'db.php';

echo "=== PEMASOK TABLE STRUCTURE ===\n\n";

$result = $conn->query("DESCRIBE pemasok");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo "  {$row['Field']} - {$row['Type']}\n";
    }
} else {
    echo "Error: " . $conn->error . "\n";
}

$conn->close();
?>