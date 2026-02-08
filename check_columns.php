<?php
require_once __DIR__ . '/config/db.php';

// Check log_aktivitas columns
$columns = [];
$result = $conn->query("DESCRIBE log_aktivitas");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $columns[] = $row['Field'];
    }
}

echo "Log Aktivitas Columns: " . implode(", ", $columns) . "\n";

// Check if deskripsi column exists
if (in_array('deskripsi', $columns)) {
    echo "✅ 'deskripsi' column EXISTS\n";
} else {
    echo "❌ 'deskripsi' column DOES NOT EXIST\n";
    echo "Available columns: " . implode(", ", $columns) . "\n";
}

$conn->close();
?>
