<?php
session_start();
include 'db.php';

// Display session information
echo "<h1>Session Debug Info</h1>";
echo "<pre>";
echo "Session ID: " . session_id() . "\n";
echo "Session Username: " . ($_SESSION['username'] ?? 'Not set') . "\n";
echo "Session Role: '" . ($_SESSION['role'] ?? 'Not set') . "'\n";
echo "Session Role Length: " . strlen($_SESSION['role'] ?? '') . "\n";
echo "Session Role Hex: " . bin2hex($_SESSION['role'] ?? '') . "\n";
echo "Session Loggedin: " . ($_SESSION['loggedin'] ?? 'Not set') . "\n";
echo "</pre>";

// Check database user
if (isset($_SESSION['username'])) {
    $username = $_SESSION['username'];
    $sql = "SELECT * FROM pengguna WHERE nama_pengguna = '$username'";
    $result = $conn->query($sql);
    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();
        echo "<h2>Database User Info</h2>";
        echo "<pre>";
        echo "ID: " . $user['id'] . "\n";
        echo "Username: " . $user['nama_pengguna'] . "\n";
        echo "Role: '" . $user['peran'] . "'\n";
        echo "Role Length: " . strlen($user['peran']) . "\n";
        echo "Role Hex: " . bin2hex($user['peran']) . "\n";
        echo "</pre>";
    } else {
        echo "<p style='color: red;'>User tidak ditemukan di database!</p>";
    }
}

// Test condition
echo "<h2>Condition Test</h2>";
echo "<p>Kondisi: \$_SESSION['role'] === 'admin'</p>";
if (isset($_SESSION['role'])) {
    echo "<p>Nilai: '" . $_SESSION['role'] . "'</p>";
    if ($_SESSION['role'] === 'admin') {
        echo "<p style='color: green;'><strong>✓ BENAR - Menu Management dan Report AKAN TAMPIL</strong></p>";
    } else {
        echo "<p style='color: red;'><strong>✗ SALAH - Menu Management dan Report TIDAK AKAN TAMPIL</strong></p>";
        echo "<p>Silakan cek nilai 'role' di atas (bisa ada whitespace atau karakter aneh)</p>";
    }
} else {
    echo "<p style='color: red;'><strong>✗ SESSION ROLE TIDAK DISET</strong></p>";
}

echo "<hr>";
echo "<p><a href='logout.php'>Logout</a> | <a href='sales.php'>Ke Sales</a></p>";
?>

