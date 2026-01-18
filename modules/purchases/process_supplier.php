<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = $_POST['name'] ?? '';
    $contact = $_POST['contact'] ?? '';
    $address = $_POST['address'] ?? '';

    if ($id > 0) {
        // Update existing supplier
        $sql = "UPDATE suppliers SET nama = ?, telepon = ?, alamat = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssi", $name, $contact, $address, $id);
    } else {
        // Insert new supplier
        $sql = "INSERT INTO suppliers (nama, telepon, alamat) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $name, $contact, $address);
    }

    if ($stmt->execute()) {
        header("Location: suppliers.php?success=" . ($id > 0 ? "3" : "1"));
    } else {
        header("Location: suppliers.php?error=1");
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    
    // First check if supplier is used in purchases
    $check_sql = "SELECT id FROM pembelian WHERE pemasok_id = ? LIMIT 1";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("i", $id);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        header("Location: suppliers.php?error=used");
        exit;
    }

    $sql = "DELETE FROM suppliers WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        header("Location: suppliers.php?success=2");
    } else {
        header("Location: suppliers.php?error=2");
    }
    exit;
}

header("Location: suppliers.php");
?>