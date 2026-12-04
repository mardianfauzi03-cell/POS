<?php
/**
 * Layout & Responsive URL Helper
 * Menghitung base path dan base URL aplikasi secara dinamis.
 */

if (!function_exists('getAppBasePath')) {
    function getAppBasePath(): string
    {
        $rawProject = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
        $rawDoc = !empty($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/') : '';

        if ($rawProject !== '' && $rawDoc !== '' && stripos($rawProject, $rawDoc) === 0) {
            $rel = substr($rawProject, strlen($rawDoc));
            $rel = '/' . ltrim($rel, '/');
            return $rel === '/' ? '' : rtrim($rel, '/');
        }

        $projectRoot = realpath(dirname(__DIR__));
        $docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;

        if ($projectRoot && $docRoot) {
            $normProject = rtrim(str_replace('\\', '/', $projectRoot), '/');
            $normDoc = rtrim(str_replace('\\', '/', $docRoot), '/');

            if (stripos($normProject, $normDoc) === 0) {
                $rel = substr($normProject, strlen($normDoc));
                $rel = '/' . ltrim($rel, '/');
                return $rel === '/' ? '' : rtrim($rel, '/');
            }
        }

        // Fallback via SCRIPT_NAME / PHP_SELF (termasuk pada Addon Domain / symlink cPanel)
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? ''));
        if ($scriptName !== '') {
            if (preg_match('#^(.*?)/(?:app|modules|auth|api|templates)/#i', $scriptName, $m)) {
                return rtrim($m[1], '/');
            }
            $dir = str_replace('\\', '/', dirname($scriptName));
            $dir = rtrim($dir, '/');
            return ($dir === '' || $dir === '.') ? '' : $dir;
        }

        return '';
    }
}

if (!function_exists('getAppBaseUrl')) {
    function getAppBaseUrl(): string
    {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

        $protocol = $isHttps ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $protocol . $host . getAppBasePath();
    }
}
