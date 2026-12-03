<?php
$dev_data = array(
    'id' => '-1',
    'firstname' => 'Developer',
    'lastname' => '',
    'username' => 'dev_oretnom',
    'password' => '5da283a2d990e8d8512cf967df5bc0d0',
    'last_login' => '',
    'date_updated' => '',
    'date_added' => ''
);

// Helper to read environment variables from getenv / $_ENV / $_SERVER
if (!function_exists('app_env')) {
    function app_env($key, $default = null) {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }
        return $default;
    }
}

// Resolve base_url dynamically (supports BASE_URL env var & Render HTTPS reverse proxy)
if (!defined('base_url')) {
    $envBaseUrl = app_env('BASE_URL', '');
    if (!empty($envBaseUrl)) {
        $resolvedBaseUrl = rtrim($envBaseUrl, '/') . '/';
    } elseif (!empty($_SERVER['HTTP_HOST'])) {
        $isHttps = (
            (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
            (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') ||
            (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
            (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        );
        $scheme = $isHttps ? 'https' : 'http';
        // Strip internal Render port :10000 if ever leaked in Host header
        $host = preg_replace('/:(10000)$/', '', $_SERVER['HTTP_HOST']);

        $docRoot = isset($_SERVER['DOCUMENT_ROOT'])
            ? rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']), '/')
            : '';
        $appDir = rtrim(str_replace('\\', '/', __DIR__), '/');
        $subPath = '';
        if ($docRoot !== '' && strpos($appDir, $docRoot) === 0) {
            $subPath = trim(substr($appDir, strlen($docRoot)), '/');
        }
        $resolvedBaseUrl = $scheme . '://' . $host . ($subPath !== '' ? '/' . $subPath : '') . '/';
    } else {
        $resolvedBaseUrl = 'http://localhost/id_generator/';
    }
    define('base_url', $resolvedBaseUrl);
}

if (!defined('BASE_URL')) define('BASE_URL', base_url);
if (!defined('base_app')) define('base_app', str_replace('\\', '/', __DIR__) . '/');
if (!defined('dev_data')) define('dev_data', $dev_data);
if (!defined('DB_SERVER')) define('DB_SERVER', app_env('DB_SERVER', 'localhost'));
if (!defined('DB_PORT')) define('DB_PORT', (int) app_env('DB_PORT', 3306));
if (!defined('DB_USERNAME')) define('DB_USERNAME', app_env('DB_USERNAME', 'root'));
if (!defined('DB_PASSWORD')) define('DB_PASSWORD', (string) app_env('DB_PASSWORD', ''));
if (!defined('DB_NAME')) define('DB_NAME', app_env('DB_NAME', 'id_generator_db'));
if (!defined('DB_SSL')) define('DB_SSL', app_env('DB_SSL', 'false'));
if (!defined('DB_SSL_CA')) define('DB_SSL_CA', app_env('DB_SSL_CA', ''));
?>
