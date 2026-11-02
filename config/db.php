<?php
/**
 * Database Configuration & Connection Handler
 * Menggunakan MySQLi dengan dukungan .env, charset utf8mb4, timeout, dan error handling aman.
 */

// Helper function to read .env file
if (!function_exists('loadPosEnv')) {
    function loadPosEnv($path) {
        if (!file_exists($path) || !is_readable($path)) {
            return [];
        }
        $env = [];
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) {
                continue;
            }
            if (strpos($line, '=') !== false) {
                list($key, $val) = explode('=', $line, 2);
                $key = trim($key);
                $val = trim($val);
                // Hapus tanda kutip jika ada
                if ((strpos($val, '"') === 0 && strrpos($val, '"') === strlen($val) - 1) ||
                    (strpos($val, "'") === 0 && strrpos($val, "'") === strlen($val) - 1)) {
                    $val = substr($val, 1, -1);
                }
                $env[$key] = $val;
            }
        }
        return $env;
    }
}

// Cari file .env di root proyek
$envFile = dirname(__DIR__) . '/.env';
$appEnv = loadPosEnv($envFile);

$servername = $appEnv['DB_HOST'] ?? 'localhost';
$username   = $appEnv['DB_USER'] ?? 'root';
$password   = $appEnv['DB_PASS'] ?? '';
$dbname     = $appEnv['DB_NAME'] ?? 'pos';
$port       = (int)($appEnv['DB_PORT'] ?? 3306);
$charset    = $appEnv['DB_CHARSET'] ?? 'utf8mb4';
$timeout    = (int)($appEnv['DB_TIMEOUT'] ?? 5);

$timezone   = $appEnv['APP_TIMEZONE'] ?? 'Asia/Jakarta';
date_default_timezone_set($timezone);

// Create connection with timeout
$conn = mysqli_init();
if ($conn) {
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, $timeout);
    @$conn->real_connect($servername, $username, $password, $dbname, $port);
}

// Check connection
if (!$conn || $conn->connect_error) {
    $errorMsg = $conn ? $conn->connect_error : 'Failed to initialize MySQLi';
    error_log('[POS DB ERROR] ' . date('Y-m-d H:i:s') . ' - ' . $errorMsg);
    
    // Jangan tampilkan detail kredensial/error teknis ke user di antarmuka publik
    http_response_code(500);
    die('Koneksi ke database gagal. Pastikan layanan MySQL/MariaDB berjalan dan kredensial sudah benar.');
}

// Pastikan charset menggunakan utf8mb4
$conn->set_charset($charset);
?>
