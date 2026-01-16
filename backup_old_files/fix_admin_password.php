<?php
session_start();
include 'db.php';

// Update admin user with bcrypt hashed password
$admin_password = password_hash('admin123', PASSWORD_BCRYPT);
$sql = "UPDATE pengguna SET kata_sandi = ? WHERE nama_pengguna = 'admin'";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $admin_password);

if ($stmt->execute()) {
    echo "<h2 style='color: green;'>✓ Password Admin sudah diupdate dengan hash yang benar</h2>";
    echo "<p>Username: <strong>admin</strong></p>";
    echo "<p>Password: <strong>admin123</strong></p>";
    echo "<p><a href='login.php'>Kembali ke Login</a></p>";
} else {
    echo "<h2 style='color: red;'>✗ Error updating password</h2>";
    echo "<p>" . $conn->error . "</p>";
}
?>
