<?php
/**
 * CSRF Protection Helper
 * Menyediakan fungsi generate, render input field, dan verifikasi CSRF token.
 * Kompatibel dengan form konvensional (POST) dan request AJAX (header X-CSRF-Token).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('getCsrfToken')) {
    /**
     * Mengambil atau membuat CSRF token dalam sesi pengguna
     */
    function getCsrfToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrfField')) {
    /**
     * Merender elemen input hidden berisi CSRF token untuk form HTML
     */
    function csrfField() {
        $token = htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="csrf_token" value="' . $token . '">';
    }
}

if (!function_exists('validateCsrfToken')) {
    /**
     * Memvalidasi CSRF token dari parameter atau header HTTP
     * 
     * @param string|null $token Token yang ingin divalidasi (opsional)
     * @return bool True jika valid, False jika tidak valid
     */
    function validateCsrfToken($token = null) {
        if (empty($_SESSION['csrf_token'])) {
            return false;
        }

        if ($token === null) {
            // Cek parameter POST
            if (isset($_POST['csrf_token'])) {
                $token = $_POST['csrf_token'];
            } 
            // Cek header HTTP X-CSRF-Token atau X-Csrf-Token
            elseif (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
                $token = $_SERVER['HTTP_X_CSRF_TOKEN'];
            }
        }

        if (empty($token) || !is_string($token)) {
            return false;
        }

        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('verifyCsrfOrDie')) {
    /**
     * Memverifikasi CSRF token, langsung menghentikan request jika tidak valid
     * 
     * @param bool $isAjax Jika true mengembalikan respon JSON, jika false mengembalikan HTTP 403
     */
    function verifyCsrfOrDie($isAjax = false) {
        if (!validateCsrfToken()) {
            http_response_code(403);
            if ($isAjax || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Invalid or missing CSRF token']);
            } else {
                die('Akses ditolak: CSRF token tidak valid atau sesi telah kedaluwarsa. Silakan refresh halaman.');
            }
            exit;
        }
    }
}
?>
