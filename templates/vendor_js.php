<?php
/**
 * Helper untuk load vendor JavaScript (Bootstrap, Chart.js)
 */

function get_base_path_js() {
    $current_file = $_SERVER['SCRIPT_FILENAME'];
    $root_path = realpath(__DIR__ . '/..');
    $relative = str_replace($root_path, '', dirname($current_file));
    $depth = substr_count($relative, DIRECTORY_SEPARATOR);
    
    return str_repeat('../', $depth);
}

$base_js = get_base_path_js();
?>
<!-- Bootstrap JS -->
<script src="<?php echo $base_js; ?>assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- SweetAlert2 -->
<script src="<?php echo $base_js; ?>assets/vendor/sweetalert2/sweetalert2.all.min.js"></script>
<!-- Global CSRF Setup -->
<?php
require_once __DIR__ . '/../helpers/csrf_helper.php';
$csrfToken = getCsrfToken();
?>
<script>
window.CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
if (window.jQuery) {
    jQuery.ajaxSetup({
        headers: {
            'X-CSRF-Token': window.CSRF_TOKEN
        }
    });
}
</script>
