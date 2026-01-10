<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_SESSION['username'];
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (strlen($new_password) < 6) {
        echo "<script>alert('Password baru harus minimal 6 karakter'); window.location='settings.php';</script>";
        exit;
    }

    if ($new_password !== $confirm_password) {
        echo "<script>alert('Password baru tidak cocok'); window.location='settings.php';</script>";
        exit;
    }

    // Get current hashed password from database
    $sql = "SELECT password FROM users WHERE username = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stored_hash = $row['password'];

        // Verify current password
        if (password_verify($current_password, $stored_hash)) {
            // Hash new password
            $new_hash = password_hash($new_password, PASSWORD_DEFAULT);

            // Update password
            $update_sql = "UPDATE users SET password = ? WHERE username = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("ss", $new_hash, $username);
            $update_stmt->execute();

            echo "<script>alert('Password berhasil diubah'); window.location='settings.php';</script>";
        } else {
            echo "<script>alert('Password lama salah'); window.location='settings.php';</script>";
        }
    } else {
        echo "<script>alert('User tidak ditemukan'); window.location='settings.php';</script>";
    }
}
?>