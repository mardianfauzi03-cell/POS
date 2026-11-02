<?php
require_once dirname(__DIR__, 2) . '/config/db.php';

$col = 'gunakan_berat';
$check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE '$col'");
if ($check === false) {
    echo "Error checking columns: " . $conn->error . PHP_EOL;
    exit(1);
}

if ($check->num_rows > 0) {
    if ($conn->query("ALTER TABLE pengaturan DROP COLUMN $col")) {
        echo "Column '$col' dropped successfully." . PHP_EOL;
    } else {
        echo "Failed to drop column '$col': " . $conn->error . PHP_EOL;
        exit(1);
    }
} else {
    echo "Column '$col' does not exist, nothing to do." . PHP_EOL;
}

$conn->close();
?>