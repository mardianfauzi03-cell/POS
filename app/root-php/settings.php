<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/layout_helper.php';
header('Location: ' . getAppBasePath() . '/modules/settings/settings.php');
exit;
?>
