<?php
/**
 * Application Bootstrap
 * Menetapkan konstanta untuk path dan menginclude file-file kritis
 */

// Tentukan base path
define('BASE_PATH', dirname(dirname(__FILE__)));
define('CONFIG_PATH', BASE_PATH . '/config');
define('MODULES_PATH', BASE_PATH . '/modules');
define('TEMPLATES_PATH', BASE_PATH . '/templates');
define('UTILS_PATH', BASE_PATH . '/utils');
define('ASSETS_PATH', BASE_PATH . '/assets');

// Include database connection
require_once CONFIG_PATH . '/db.php';
?>
