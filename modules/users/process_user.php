<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}
require_once __DIR__ . '/../../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $username = $_POST['username'] ?? '';
    $role = $_POST['role'] ?? 'user';
    
    if ($id > 0) {
        // Update existing user
        if (!empty($_POST['password'])) {
            // Update with new password
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $sql = "UPDATE pengguna SET nama_pengguna = ?, kata_sandi = ?, peran = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssi", $username, $password, $role, $id);
        } else {
            // Update without changing password
            $sql = "UPDATE pengguna SET nama_pengguna = ?, peran = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssi", $username, $role, $id);
        }
    } else {
        // Insert new user
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $sql = "INSERT INTO pengguna (nama_pengguna, kata_sandi, peran) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $username, $password, $role);
    }

    if ($stmt->execute()) {
        header("Location: users.php?success=" . ($id > 0 ? "3" : "1"));
    } else {
        header("Location: users.php?error=1");
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    $sql = "DELETE FROM pengguna WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        header("Location: users.php?success=2");
    } else {
        header("Location: users.php?error=2");
    }
    exit;
}

header("Location: users.php");
?>