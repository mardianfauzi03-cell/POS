<?php
session_start();
// Load DB config directly from config/db.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/log_helper.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    // Validate input
    if (empty($username) || empty($password)) {
        $_SESSION['error'] = "Username dan password tidak boleh kosong";
        header("Location: login.php");
        exit;
    }

    $sql = "SELECT * FROM pengguna WHERE nama_pengguna = ?";
    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
        $_SESSION['error'] = "Database error: " . $conn->error;
        header("Location: login.php");
        exit;
    }
    
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['kata_sandi'])) {
            $_SESSION['loggedin'] = true;
            $_SESSION['username'] = $user['nama_pengguna'];
            $_SESSION['role'] = $user['peran'];
            $_SESSION['user_id'] = $user['id'];
            
                        // Log aktivitas login
                        logLogin($conn, $user['id'], $user['nama_pengguna']);
            
            header("Location: ../index.php");
            exit;
        } else {
            $_SESSION['error'] = "Username atau password salah";
            header("Location: login.php");
            exit;
        }
    } else {
        $_SESSION['error'] = "Username atau password salah";
        header("Location: login.php");
        exit;
    }
} else {
    header("Location: login.php");
    exit;
}
?>