<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $password = $_POST['password'];

    $sql = "SELECT * FROM pengguna WHERE nama_pengguna = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['kata_sandi'])) {
            $_SESSION['loggedin'] = true;
            $_SESSION['username'] = $username;
            $_SESSION['role'] = $user['peran'];
            header("Location: index.php");
        } else {
            echo "<script>alert('Username atau password salah'); window.location='login.php';</script>";
        }
    } else {
        echo "<script>alert('Username atau password salah'); window.location='login.php';</script>";
    }
}
?>