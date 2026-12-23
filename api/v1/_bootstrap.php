<?php
/**
 * BULLER LEATHER - Stateless Bootstrap for Universal API v1
 * No PHP session, no MarketContext cookie, no storefront side effects.
 */

define('BL_API_START_TIME', microtime(true));

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_USER_DEPRECATED);

date_default_timezone_set('UTC');

if (!defined('BL_API_ROOT')) {
    define('BL_API_ROOT', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
}

// Load live untracked DB credentials if present (never hardcode secrets here)
$localConfigFile = BL_API_ROOT . 'app/config/config.local.php';
if (file_exists($localConfigFile)) {
    require_once $localConfigFile;
}

$isLive = (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'bullerleather.com') !== false)
    || (strpos(__DIR__, 'u121474497') !== false);

if (!defined('DB_HOST')) define('DB_HOST', getenv('BULLER_DB_HOST') ?: 'localhost');
if (!defined('DB_PORT')) define('DB_PORT', getenv('BULLER_DB_PORT') ?: '3306');
if (!defined('DB_NAME')) define('DB_NAME', getenv('BULLER_DB_NAME') ?: ($isLive ? '' : 'buller_leather_db'));
if (!defined('DB_USER')) define('DB_USER', getenv('BULLER_DB_USER') ?: ($isLive ? '' : 'root'));
if (!defined('DB_PASS')) define('DB_PASS', getenv('BULLER_DB_PASS') ?: '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
if (!defined('APP_NAME')) define('APP_NAME', 'Buller Leather');
if (!defined('BL_API_RATE_LIMIT_PER_MIN')) define('BL_API_RATE_LIMIT_PER_MIN', 120);

// Detect site base URL (SSL + Hostinger + Cloudflare aware)
if (!defined('BL_API_SITE_URL')) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (!empty($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], 'https') !== false);
    $protocol = $isHttps ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $pos = strpos($scriptName, '/api/v1/');
    $subDir = ($pos !== false) ? substr($scriptName, 0, $pos) : '';
    define('BL_API_SITE_URL', $protocol . $host . rtrim($subDir, '/') . '/');
}

require_once BL_API_ROOT . 'app/core/Database.php';
require_once BL_API_ROOT . 'app/core/ApiKeyService.php';

use App\Core\Database;
use App\Core\ApiKeyService;

// Standard API Security & CORS Headers
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: X-API-Key, Authorization, Content-Type, Accept');
header('Access-Control-Max-Age: 86400');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function apiJson(array $payload, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function apiError(string $message, int $statusCode = 400, string $code = 'ERROR'): void {
    apiJson([
        'success' => false,
        'error'   => [
            'code'    => $code,
            'message' => $message,
        ],
    ], $statusCode);
}

function apiRequireGet(): void {
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method !== 'GET') {
        header('Allow: GET, OPTIONS');
        apiError("Method {$method} not allowed. This API is read-only (GET only).", 405, 'METHOD_NOT_ALLOWED');
    }
}

function apiGetDb(): PDO {
    static $ready = false;
    try {
        $pdo = Database::getConnection();
    } catch (\Throwable $e) {
        error_log('Buller API DB Error: ' . $e->getMessage());
        apiError('Database service temporarily unavailable.', 503, 'DB_UNAVAILABLE');
    }
    if (!$ready) {
        ApiKeyService::ensureTables($pdo);
        $ready = true;
    }
    return $pdo;
}

function apiGetSetting(PDO $pdo, string $key, ?string $default = null): ?string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $stmt = $pdo->query("SELECT `setting_key`, `setting_value` FROM `system_settings`");
            while ($row = $stmt->fetch()) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (\Throwable $e) {
            // Non-fatal
        }
    }
    return $cache[$key] ?? $default;
}

function apiResolveImageUrl(?string $path): ?string {
    if (empty($path)) {
        return null;
    }
    if (filter_var($path, FILTER_VALIDATE_URL)) {
        return $path;
    }
    return BL_API_SITE_URL . ltrim(str_replace('\\', '/', $path), '/');
}

function apiResolveLocalAssetPath(?string $path): ?string {
    if (empty($path) || filter_var($path, FILTER_VALIDATE_URL)) {
        return null;
    }
    $clean = ltrim(str_replace(['\\', "\0"], ['/', ''], $path), '/');
    $assetsRoot = realpath(BL_API_ROOT . 'assets');
    if ($assetsRoot === false) {
        return null;
    }
    $full = realpath(BL_API_ROOT . $clean);
    if ($full === false || !is_file($full)) {
        return null;
    }
    $prefix = rtrim($assetsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strpos($full, $prefix) !== 0) {
        return null;
    }
    return $full;
}

function apiLogRequest(
    PDO $pdo,
    ?int $apiKeyId,
    string $endpoint,
    array $filters = [],
    int $recordsCount = 0,
    int $httpStatus = 200
): void {
    try {
        $durationMs = (int)round((microtime(true) - BL_API_START_TIME) * 1000);
        $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
        $method = substr(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), 0, 10);
        $filtersJson = !empty($filters) ? json_encode($filters, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

        $stmt = $pdo->prepare("
            INSERT INTO `api_logs` (`api_key_id`, `endpoint`, `method`, `filters_json`, `records_count`, `http_status`, `ip_address`, `user_agent`, `duration_ms`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$apiKeyId, $endpoint, $method, $filtersJson, $recordsCount, $httpStatus, $ip, $ua, $durationMs]);
    } catch (\Throwable $e) {
        error_log('Buller API log write failed: ' . $e->getMessage());
    }
}

function apiValidateDate(?string $dateStr): ?string {
    if ($dateStr === null || trim($dateStr) === '') {
        return null;
    }
    $dateStr = trim($dateStr);
    $dt = \DateTime::createFromFormat('Y-m-d', $dateStr);
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return null;
    }
    return $dateStr;
}

/**
 * Convert a local YYYY-MM-DD boundary (in requested timezone) into UTC DATETIME string for DB query
 */
function apiDateBoundaryToUtc(string $ymd, string $timePart, string $tzName): string {
    try {
        $tz = new \DateTimeZone($tzName);
    } catch (\Throwable $e) {
        $tz = new \DateTimeZone('UTC');
    }
    $dt = new \DateTime($ymd . ' ' . $timePart, $tz);
    $dt->setTimezone(new \DateTimeZone('UTC'));
    return $dt->format('Y-m-d H:i:s');
}
