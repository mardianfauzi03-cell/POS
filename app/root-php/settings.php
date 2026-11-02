<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
header('Location: /pos/modules/settings/settings.php');
exit;
?>
