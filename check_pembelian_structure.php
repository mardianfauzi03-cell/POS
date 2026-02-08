<?php
require_once __DIR__ . '/config/db.php';

$result = $conn->query("DESCRIBE pembelian");
echo "<pre>";
echo "STRUKTUR TABEL PEMBELIAN:\n";
echo "========================\n";
while($row = $result->fetch_assoc()) {
    printf("%-20s %-15s %-5s %-5s %-10s\n", 
        $row['Field'], 
        $row['Type'], 
        $row['Null'], 
        $row['Key'], 
        $row['Default'] ?? '-');
}
echo "</pre>";
?>
