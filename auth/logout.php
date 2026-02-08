<?php
session_start();

// Log aktivitas logout
if (isset($_SESSION['user_id']) && isset($_SESSION['username'])) {
	require_once __DIR__ . '/../config/db.php';
	require_once __DIR__ . '/../helpers/log_helper.php';
	logLogout($conn, $_SESSION['user_id'], $_SESSION['username']);
}

session_destroy();
header("Location: login.php");
?>