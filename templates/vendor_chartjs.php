<?php
/**
 * Chart.js helper
 */

function get_base_path_chart() {
    $current_file = $_SERVER['SCRIPT_FILENAME'];
    $root_path = realpath(__DIR__ . '/..');
    $relative = str_replace($root_path, '', dirname($current_file));
    $depth = substr_count($relative, DIRECTORY_SEPARATOR);
    
    return str_repeat('../', $depth);
}

$base_chart = get_base_path_chart();
?>
<!-- Chart.js -->
<script src="<?php echo $base_chart; ?>assets/vendor/chartjs/chart.min.js"></script>
