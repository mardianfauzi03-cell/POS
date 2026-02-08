<?php
// Script untuk reset password user admin menjadi "admin"
require_once __DIR__ . '/../config/db.php';

$username = 'admin';
$password = 'admin';
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Update user admin password
$sql = "UPDATE pengguna SET password = ? WHERE username = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $hashed_password, $username);

if ($stmt->execute()) {
    echo "Password user admin berhasil direset menjadi: " . $password . "<br>";
    echo "Hash: " . $hashed_password . "<br>";
    echo "<script>alert('Password admin berhasil direset menjadi admin'); window.location='login.php';</script>";
} else {
    echo "Error: " . $conn->error;
}

$stmt->close();
$conn->close();
?>
