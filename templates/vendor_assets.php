<?php
/**
 * Helper untuk load vendor assets (Bootstrap, Font Awesome, Chart.js)
 * Menggunakan file lokal untuk mendukung offline mode
 */

// Hitung relative path dari file yang memanggil
function get_base_path() {
    // Hitung berapa level dari root
    $current_file = $_SERVER['SCRIPT_FILENAME'];
    $root_path = realpath(__DIR__ . '/..');
    $relative = str_replace($root_path, '', dirname($current_file));
    $depth = substr_count($relative, DIRECTORY_SEPARATOR);
    
    return str_repeat('../', $depth);
}

$base = get_base_path();
?>
<!-- Bootstrap CSS -->
<link href="<?php echo $base; ?>assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
<!-- Font Awesome -->
<link href="<?php echo $base; ?>assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
