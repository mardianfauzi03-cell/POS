<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
	// Pengaturan stok minimum
	if (isset($_POST['low_stock_threshold'])) {
		$threshold = intval($_POST['low_stock_threshold']);
		if ($threshold < 1) { $threshold = 1; }
		$_SESSION['low_stock_threshold'] = $threshold;
		echo "<script>alert('Pengaturan stok disimpan'); window.location='settings.php';</script>";
		exit;
	}

	// Ubah password
	$username = $_SESSION['username'] ?? '';
	$current_password = $_POST['current_password'] ?? '';
	$new_password = $_POST['new_password'] ?? '';
	$confirm_password = $_POST['confirm_password'] ?? '';

	if (empty($username)) {
		echo "<script>alert('Sesi pengguna tidak valid'); window.location='settings.php';</script>";
		exit;
	}

	if (strlen($new_password) < 6) {
		echo "<script>alert('Password baru harus minimal 6 karakter'); window.location='settings.php';</script>";
		exit;
	}

	if ($new_password !== $confirm_password) {
		echo "<script>alert('Password baru tidak cocok'); window.location='settings.php';</script>";
		exit;
	}

	// Ambil hash password saat ini dari DB (scoped to tenant)
	$tenantId = requireValidTenantContext(false);
	$sql = "SELECT kata_sandi FROM pengguna WHERE nama_pengguna = ? AND tenant_id = ?";
	if (!$stmt = $conn->prepare($sql)) {
		echo "<script>alert('Error prepare: " . $conn->error . "'); window.location='settings.php';</script>";
		exit;
	}
	$stmt->bind_param("si", $username, $tenantId);
	$stmt->execute();
	$result = $stmt->get_result();

	if ($result && $result->num_rows > 0) {
		$row = $result->fetch_assoc();
		$stored_hash = $row['kata_sandi'];

		if (password_verify($current_password, $stored_hash)) {
			$new_hash = password_hash($new_password, PASSWORD_DEFAULT);
			$update_sql = "UPDATE pengguna SET kata_sandi = ? WHERE nama_pengguna = ? AND tenant_id = ?";
			if (!$update_stmt = $conn->prepare($update_sql)) {
				echo "<script>alert('Error prepare: " . $conn->error . "'); window.location='settings.php';</script>";
				exit;
			}
			$update_stmt->bind_param("ssi", $new_hash, $username, $tenantId);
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