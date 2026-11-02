<?php
require_once __DIR__ . '/config/db.php';

// Check kategori_pengeluaran table
echo "<h3>Checking kategori_pengeluaran table:</h3>";

$result = $conn->query("SELECT * FROM kategori_pengeluaran");
if ($result) {
    echo "Table exists. Records: " . $result->num_rows . "<br>";
    while ($row = $result->fetch_assoc()) {
        echo "- " . $row['nama'] . " (" . $row['deskripsi'] . ")<br>";
    }
} else {
    echo "Table error: " . $conn->error . "<br>";
}

// Test API
echo "<h3>Testing API:</h3>";
echo "Testing /modules/expenses/process_pengeluaran.php with get_categories action<br>";

// Start session
session_start();
if (!isset($_SESSION['loggedin'])) {
    $_SESSION['loggedin'] = true;
    $_SESSION['role'] = 'admin';
    $_SESSION['id'] = 1;
    echo "Session created for testing<br>";
}

// Simulate POST request
$_POST['action'] = 'get_categories';

// Include and run
ob_start();
include __DIR__ . '/modules/expenses/process_pengeluaran.php';
$output = ob_get_clean();

echo "Response: <pre>" . htmlspecialchars($output) . "</pre>";

$conn->close();
?>
