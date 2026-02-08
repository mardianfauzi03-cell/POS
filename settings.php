<?php
session_start();
require_once __DIR__ . '/config/db.php';
header('Location: modules/settings/settings.php');
exit;
?>
