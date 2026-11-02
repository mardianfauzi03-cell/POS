<?php
require_once __DIR__ . '/config/db.php';

session_start();
$_SESSION['loggedin'] = true;
$_SESSION['role'] = 'admin';
$_SESSION['user_id'] = 1;

$_POST['action'] = 'get_list';
$_POST['start_date'] = date('Y-m-01');
$_POST['end_date'] = date('Y-m-d');
$_POST['category'] = '';

ob_start();
include __DIR__ . '/modules/expenses/process_pengeluaran.php';
$output = ob_get_clean();

echo "Response: <pre>" . htmlspecialchars($output) . "</pre>";
?>
