<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Check menu access untuk settings
enforceMenuAccess($conn, 'settings');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // If low_stock_threshold is posted, update session and return
    if (isset($_POST['low_stock_threshold'])) {
        $threshold = intval($_POST['low_stock_threshold']);
        if ($threshold < 1) { $threshold = 1; }
        $_SESSION['low_stock_threshold'] = $threshold;
        echo "<script>alert('Pengaturan stok disimpan'); window.location='settings.php?tab=stok';</script>";
        exit;
    }

    // Handle password change
    $username = $_SESSION['username'];
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (strlen($new_password) < 6) {
        echo "<script>alert('Password baru harus minimal 6 karakter'); window.location='settings.php?tab=keamanan';</script>";
        exit;
    }

    if ($new_password !== $confirm_password) {
        echo "<script>alert('Password baru tidak cocok'); window.location='settings.php?tab=keamanan';</script>";
        exit;
    }

    // Get current hashed password from database (scoped to tenant)
    $tenantId = requireValidTenantContext(false);
    $sql = "SELECT kata_sandi FROM pengguna WHERE nama_pengguna = ? AND tenant_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $username, $tenantId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stored_hash = $row['kata_sandi'];

        // Verify current password
        if (password_verify($current_password, $stored_hash)) {
            // Hash new password
            $new_hash = password_hash($new_password, PASSWORD_DEFAULT);

            // Update password
            $update_sql = "UPDATE pengguna SET kata_sandi = ? WHERE nama_pengguna = ? AND tenant_id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("ssi", $new_hash, $username, $tenantId);
            $update_stmt->execute();

            echo "<script>alert('Password berhasil diubah'); window.location='settings.php?tab=keamanan';</script>";
        } else {
            echo "<script>alert('Password lama salah'); window.location='settings.php?tab=keamanan';</script>";
        }
    } else {
        echo "<script>alert('User tidak ditemukan'); window.location='settings.php?tab=keamanan';</script>";
    }
}
?>