<?php
require_once __DIR__ . '/config/db.php';

echo "<h3>Memperbaiki Data Pembelian dengan nomor_pembelian NULL</h3>";

// Get all rows with NULL nomor_pembelian
$nullRows = $conn->query("
    SELECT id, pemasok_id, tanggal_pembelian 
    FROM pembelian 
    WHERE nomor_pembelian IS NULL 
    ORDER BY tanggal_pembelian DESC, id
");

$fixed = 0;
$errors = 0;

while ($row = $nullRows->fetch_assoc()) {
    $id = $row['id'];
    $pemasok_id = $row['pemasok_id'];
    $tanggal = $row['tanggal_pembelian'];
    
    // Find the immediately previous row with nomor_pembelian
    $stmt = $conn->prepare("
        SELECT nomor_pembelian 
        FROM pembelian 
        WHERE nomor_pembelian IS NOT NULL 
          AND id < ?
        ORDER BY id DESC 
        LIMIT 1
    ");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $parent = $result->fetch_assoc();
        $nomor_pembelian = $parent['nomor_pembelian'];
        
        // Update this row
        $update = $conn->prepare("UPDATE pembelian SET nomor_pembelian = ? WHERE id = ?");
        $update->bind_param('si', $nomor_pembelian, $id);
        
        if ($update->execute()) {
            echo "✓ Fixed ID $id → $nomor_pembelian<br>";
            $fixed++;
        } else {
            echo "✗ Error fixing ID $id: " . $conn->error . "<br>";
            $errors++;
        }
        $update->close();
    } else {
        echo "⚠ Could not find parent for ID $id<br>";
        $errors++;
    }
    
    $stmt->close();
}

echo "<hr>";
echo "<strong>Summary:</strong><br>";
echo "Fixed: $fixed rows<br>";
echo "Errors: $errors rows<br>";
?>
