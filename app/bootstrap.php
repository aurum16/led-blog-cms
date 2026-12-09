<?php
/**
 * Uygulama başlatıcı (Bootstrap).
 */

if (defined('APP_BOOTSTRAPPED')) {
    return;
}
define('APP_BOOTSTRAPPED', true);
define('APP_ROOT', dirname(__DIR__));

$config = require APP_ROOT . '/config.php';

date_default_timezone_set((string) ($config['timezone'] ?? 'Europe/Istanbul'));

if (!empty($config['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/seo.php';

// Temel güvenlik HTTP başlıkları
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// Yalnızca admin girişinde oturum başlat (ön yüz cache dostu ve çerezsiz kalsın!)
if (defined('IS_ADMIN_ENTRY') && IS_ADMIN_ENTRY) {
    if (session_status() === PHP_SESSION_NONE) {
        $cookieParams = [
            'lifetime' => 0,
            'path' => '/',
            'secure' => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params($cookieParams);
        } else {
            session_set_cookie_params(0, '/; samesite=Lax', '', is_https(), true);
        }
        session_name('MINIBLOG_SESS');
        session_start();
    }
}

$pdo = db_connect($config);
$settings = get_all_settings($pdo);
