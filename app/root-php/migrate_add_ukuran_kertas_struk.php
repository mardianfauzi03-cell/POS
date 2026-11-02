<?php
require_once dirname(__DIR__, 2) . '/config/db.php';

$col = 'ukuran_kertas_struk';
$check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE '$col'");
if ($check === false) {
    echo "Error checking columns: " . $conn->error . PHP_EOL;
    exit(1);
}

if ($check->num_rows == 0) {
    if ($conn->query("ALTER TABLE pengaturan ADD COLUMN $col VARCHAR(10) DEFAULT '58'")) {
        echo "Column '$col' added successfully." . PHP_EOL;
    } else {
        echo "Failed to add column '$col': " . $conn->error . PHP_EOL;
        exit(1);
    }
} else {
    echo "Column '$col' already exists." . PHP_EOL;
}

$conn->close();
?>