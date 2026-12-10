<?php
/**
 * BULLER LEATHER — GLOBAL CONFIGURATION
 */

// Database & Environment Resolution
$isLive = (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'bullerleather.com') !== false)
    || (strpos(__DIR__, 'u121474497') !== false);

// Error Reporting (Clean, Production-Ready, PHP 8.1+ Safe)
if ($isLive) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_USER_DEPRECATED);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_USER_DEPRECATED);
}

// Base Paths & URLs
define('APP_NAME', 'Buller Leather');
define('APP_TAGLINE', 'Generational Leather Craftsmanship & Heritage Luxury');
define('APP_VERSION', '1.0.0');

// If accessed via old staging URL (nexalogictechno.com/buller), 301 Redirect to official domain
if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'nexalogictechno.com') !== false) {
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $cleanUri = preg_replace('#^/buller(/|$)#', '/', $uri);
    header("Location: https://bullerleather.com" . $cleanUri, true, 301);
    exit;
}

// Database Credentials (Loaded from untracked config.local.php / environment variables)
$localConfigFile = __DIR__ . '/config.local.php';
if (file_exists($localConfigFile)) {
    require_once $localConfigFile;
}

if (!defined('DB_HOST')) define('DB_HOST', getenv('BULLER_DB_HOST') ?: 'localhost');
if (!defined('DB_PORT')) define('DB_PORT', getenv('BULLER_DB_PORT') ?: '3306');
if (!defined('DB_NAME')) define('DB_NAME', getenv('BULLER_DB_NAME') ?: ($isLive ? '' : 'buller_leather_db'));
if (!defined('DB_USER')) define('DB_USER', getenv('BULLER_DB_USER') ?: ($isLive ? '' : 'root'));
if (!defined('DB_PASS')) define('DB_PASS', getenv('BULLER_DB_PASS') ?: '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

// Base URL calculation (Supports Hostinger SSL & Cloudflare)
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
    || (!empty($_SERVER['HTTP_CF_VISITOR']) && str_contains($_SERVER['HTTP_CF_VISITOR'], 'https'));
$protocol = $isHttps ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptName = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$baseUrl = rtrim($protocol . $host . $scriptName, '/');
define('BASE_URL', $baseUrl);

// Sessions
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Timezone
date_default_timezone_set('UTC');

// Case-safe App\Core autoloader for Linux environments
spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'App\\Core\\')) {
        $className = substr($class, 9); // length of "App\Core\"
        $file = __DIR__ . '/../core/' . $className . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
});
