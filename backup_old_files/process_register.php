<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = $_POST['role'];

    // Validate input
    if (empty($username) || empty($password) || empty($confirm_password) || empty($role)) {
        echo "<script>alert('Semua field harus diisi'); window.location='register.php';</script>";
        exit();
    }

    if (strlen($password) < 6) {
        echo "<script>alert('Password harus minimal 6 karakter'); window.location='register.php';</script>";
        exit();
    }

    if ($password !== $confirm_password) {
        echo "<script>alert('Password dan konfirmasi password tidak cocok'); window.location='register.php';</script>";
        exit();
    }

    // Check if username already exists
    $check_sql = "SELECT id FROM pengguna WHERE nama_pengguna = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("s", $username);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    if ($check_result->num_rows > 0) {
        echo "<script>alert('Username sudah digunakan'); window.location='register.php';</script>";
        exit();
    }

    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    // Insert user
    $insert_sql = "INSERT INTO pengguna (nama_pengguna, kata_sandi, peran) VALUES (?, ?, ?)";
    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param("sss", $username, $hashed_password, $role);
    if ($insert_stmt->execute()) {
        echo "<script>alert('Registrasi berhasil! Silakan login.'); window.location='login.php';</script>";
    } else {
        echo "<script>alert('Terjadi kesalahan: " . $conn->error . "'); window.location='register.php';</script>";
    }
}
?>
