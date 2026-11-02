<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    echo "NOT LOGGED IN";
    exit;
}

echo "=== TEST PROCESS PENGIRIMAN ===\n\n";

echo "Session Data:\n";
echo "- User ID: " . ($_SESSION['user_id'] ?? 'NOT SET') . "\n";
echo "- Username: " . ($_SESSION['username'] ?? 'NOT SET') . "\n";
echo "- Role: " . ($_SESSION['role'] ?? 'NOT SET') . "\n";
echo "- Role (lowercase): " . strtolower($_SESSION['role'] ?? '') . "\n\n";

echo "Access Check:\n";
if (strtolower($_SESSION['role']) === 'admin') {
    echo "✓ ACCESS GRANTED to process_pengiriman_antar_toko.php\n\n";
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        echo "✓ POST request received\n";
        echo "POST Data:\n";
        print_r($_POST);
    } else {
        echo "This is a GET request. Use the form in debug_session.php to test POST.\n";
    }
} else {
    echo "✗ ACCESS DENIED - Would redirect to index.php\n";
    echo "Your role: " . ($_SESSION['role'] ?? 'NOT SET') . "\n";
}
?>
