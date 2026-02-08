<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? 'user';

    // Validate input
    if (empty($username) || empty($password) || empty($confirm_password)) {
        $_SESSION['error'] = "Semua field harus diisi";
        header("Location: register.php");
        exit;
    }

    if (strlen($password) < 6) {
        $_SESSION['error'] = "Password harus minimal 6 karakter";
        header("Location: register.php");
        exit;
    }

    if ($password !== $confirm_password) {
        $_SESSION['error'] = "Password dan konfirmasi password tidak cocok";
        header("Location: register.php");
        exit;
    }

    // Check if username already exists
    $check_sql = "SELECT id FROM pengguna WHERE nama_pengguna = ?";
    $check_stmt = $conn->prepare($check_sql);
    
    if (!$check_stmt) {
        $_SESSION['error'] = "Database error: " . $conn->error;
        header("Location: register.php");
        exit;
    }
    
    $check_stmt->bind_param("s", $username);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $_SESSION['error'] = "Username sudah digunakan";
        header("Location: register.php");
        exit;
    }

    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    // Insert user
    $insert_sql = "INSERT INTO pengguna (nama_pengguna, kata_sandi, peran) VALUES (?, ?, ?)";
    $insert_stmt = $conn->prepare($insert_sql);
    
    if (!$insert_stmt) {
        $_SESSION['error'] = "Database error: " . $conn->error;
        header("Location: register.php");
        exit;
    }
    
    $insert_stmt->bind_param("sss", $username, $hashed_password, $role);
    
    if ($insert_stmt->execute()) {
        $_SESSION['success'] = "Registrasi berhasil! Silakan login dengan username dan password Anda.";
        header("Location: login.php");
        exit;
    } else {
        $_SESSION['error'] = "Terjadi kesalahan: " . $insert_stmt->error;
        header("Location: register.php");
        exit;
    }
}
?>

