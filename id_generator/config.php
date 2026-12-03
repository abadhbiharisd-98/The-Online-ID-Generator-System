<?php
ob_start();
$tz = getenv('APP_TIMEZONE') ?: 'Asia/Manila';
ini_set('date.timezone', $tz);
date_default_timezone_set($tz);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once('initialize.php');
require_once('classes/DBConnection.php');
require_once('classes/SystemSettings.php');
$db = new DBConnection;
$conn = $db->conn;

function redirect($url = '') {
    if (!empty($url)) {
        $target = preg_match('#^https?://#i', $url) ? $url : base_url . ltrim($url, '/');
        echo '<script>location.href="' . $target . '"</script>';
    }
}

function validate_image($file) {
    if (!empty($file)) {
        if (is_file(base_app . $file)) {
            return base_url . $file;
        } else {
            return base_url . 'dist/img/no-image-available.png';
        }
    } else {
        return base_url . 'dist/img/no-image-available.png';
    }
}

function isMobileDevice() {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    if ($ua === '') {
        return false;
    }
    $aMobileUA = array(
        '/iphone/i' => 'iPhone',
        '/ipod/i' => 'iPod',
        '/ipad/i' => 'iPad',
        '/android/i' => 'Android',
        '/blackberry/i' => 'BlackBerry',
        '/webos/i' => 'Mobile'
    );

    foreach ($aMobileUA as $sMobileKey => $sMobileOS) {
        if (preg_match($sMobileKey, $ua)) {
            return true;
        }
    }
    return false;
}
ob_end_flush();
?>
