<?php
/**
 * Local Development Server Router for PHP Built-In Server
 * Ensures proper MIME types and headers for static assets
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$filePath = __DIR__ . $uri;

// Clean extensionless API v1 routing for local dev server
if (preg_match('#^/api/v1/([a-zA-Z0-9_-]+)/?$#', $uri, $m)) {
    $apiFile = __DIR__ . '/api/v1/' . $m[1] . '.php';
    if (is_file($apiFile) && !str_starts_with($m[1], '_')) {
        require $apiFile;
        exit;
    }
}

// Serve static assets directly with correct Content-Type
if ($uri !== '/' && file_exists($filePath) && !is_dir($filePath)) {
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mimes = [
        'css'   => 'text/css; charset=UTF-8',
        'js'    => 'application/javascript; charset=UTF-8',
        'json'  => 'application/json; charset=UTF-8',
        'png'   => 'image/png',
        'jpg'   => 'image/jpeg',
        'jpeg'  => 'image/jpeg',
        'webp'  => 'image/webp',
        'gif'   => 'image/gif',
        'svg'   => 'image/svg+xml',
        'woff'  => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf'   => 'font/ttf',
        'ico'   => 'image/x-icon'
    ];

    if (isset($mimes[$ext])) {
        header('Content-Type: ' . $mimes[$ext]);
        header('Cache-Control: public, max-age=3600');
        readfile($filePath);
        exit;
    }

    return false;
}

// Pass clean route to index.php
$_GET['route'] = ltrim($uri, '/');
require_once __DIR__ . '/index.php';
