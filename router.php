<?php
/**
 * Yalnızca yerel geliştirme / test için PHP dahili sunucu yönlendiricisi.
 * Kullanım: php -S localhost:8000 router.php
 * Canlı Apache/LiteSpeed hostingde .htaccess kullanılır, bu dosya devreye girmez.
 */

$uri = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
$config = require __DIR__ . '/config.php';
$adminPath = trim((string) ($config['admin_path'] ?? 'admin'), '/');

// Hassas klasör ve dosyaları yerel testte de engelle
if (preg_match('#^/(app|storage|templates)(/|$)#i', $uri) || preg_match('#\.(sqlite|db|sql|md)$#i', $uri) || $uri === '/config.php') {
    http_response_code(403);
    exit('Forbidden');
}

// Admin yolu
if ($uri === '/' . $adminPath || $uri === '/' . $adminPath . '/' || $uri === '/' . $adminPath . '/index.php') {
    $_SERVER['SCRIPT_NAME'] = '/' . $adminPath . '/index.php';
    require __DIR__ . '/' . $adminPath . '/index.php';
    return true;
}

// Gerçek statik dosya varsa doğrudan sun (CSS, JS, uploads)
$fullPath = realpath(__DIR__ . $uri);
if ($uri !== '/' && $fullPath && strpos($fullPath, realpath(__DIR__)) === 0 && is_file($fullPath)) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
return true;
