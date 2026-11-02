<?php
require_once __DIR__ . '/config/db.php';

echo "=== STRUKTUR TABEL LOG_AKTIVITAS ===\n\n";

$result = $conn->query("DESCRIBE log_aktivitas");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . " - " . $row['Type'] . " - " . ($row['Null'] == 'NO' ? 'NOT NULL' : 'NULLABLE') . "\n";
    }
} else {
    echo "Error: " . $conn->error . "\n";
}

echo "\n=== SAMPLE DATA ===\n";
$sample = $conn->query("SELECT * FROM log_aktivitas LIMIT 1");
if ($sample && $sample->num_rows > 0) {
    $row = $sample->fetch_assoc();
    echo json_encode($row, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} else {
    echo "Tidak ada data\n";
}

$conn->close();
?>
