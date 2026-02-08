<?php
require_once __DIR__ . '/config/db.php';

echo "=== TABLE STRUCTURE ===\n\n";

// Check log_aktivitas
echo "LOG_AKTIVITAS TABLE:\n";
$result = $conn->query("DESCRIBE log_aktivitas");
if ($result) {
    while($row = $result->fetch_assoc()) {
        echo "  {$row['Field']} - {$row['Type']} - " . ($row['Null'] == 'NO' ? 'NOT NULL' : 'NULL') . "\n";
    }
    echo "Sample data:\n";
    $sample = $conn->query("SELECT * FROM log_aktivitas LIMIT 1");
    if ($sample && $sample->num_rows > 0) {
        print_r($sample->fetch_assoc());
    } else {
        echo "  (No data)\n";
    }
} else {
    echo "  Error: " . $conn->error . "\n";
}

echo "\n\nPENYESUAIAN_STOK TABLE:\n";
$result = $conn->query("DESCRIBE penyesuaian_stok");
if ($result) {
    while($row = $result->fetch_assoc()) {
        echo "  {$row['Field']} - {$row['Type']} - " . ($row['Null'] == 'NO' ? 'NOT NULL' : 'NULL') . "\n";
    }
    echo "Sample data:\n";
    $sample = $conn->query("SELECT * FROM penyesuaian_stok LIMIT 1");
    if ($sample && $sample->num_rows > 0) {
        print_r($sample->fetch_assoc());
    } else {
        echo "  (No data)\n";
    }
} else {
    echo "  Error: " . $conn->error . "\n";
}

$conn->close();
?>
