<?php
/**
 * BULLER LEATHER - API v1: Ping / Key Verification
 * GET /api/v1/ping
 */

require_once __DIR__ . '/_auth.php';
apiRequireGet();

use App\Core\ApiKeyService;

$pdo = apiGetDb();
$keyRecord = apiAuthenticate($pdo, 'ping');

try {
    $stats = $pdo->query("
        SELECT
            COUNT(*) AS total_products,
            SUM(CASE WHEN `status` = 'published' THEN 1 ELSE 0 END) AS published_products,
            SUM(CASE WHEN `status` = 'draft' THEN 1 ELSE 0 END) AS draft_products,
            SUM(CASE WHEN `status` = 'archived' THEN 1 ELSE 0 END) AS archived_products,
            MIN(DATE(`created_at`)) AS min_date,
            MAX(DATE(`created_at`)) AS max_date,
            MAX(`updated_at`) AS last_updated_at
        FROM `products`
    ")->fetch() ?: [];

    $catCount = (int)$pdo->query("SELECT COUNT(*) FROM `categories`")->fetchColumn();

    $allowedCountries = $keyRecord['allowed_countries_list'] ?? [];
    if (!empty($allowedCountries)) {
        $ph = implode(',', array_fill(0, count($allowedCountries), '?'));
        $cStmt = $pdo->prepare("SELECT `code`, `name`, `currency_code`, `currency_symbol` FROM `countries` WHERE `is_active` = 1 AND `code` IN ({$ph}) ORDER BY `id` ASC");
        $cStmt->execute($allowedCountries);
    } else {
        $cStmt = $pdo->query("SELECT `code`, `name`, `currency_code`, `currency_symbol` FROM `countries` WHERE `is_active` = 1 ORDER BY `id` ASC");
    }
    $countries = $cStmt->fetchAll();

    apiLogRequest($pdo, (int)$keyRecord['id'], 'ping', [], 1, 200);

    apiJson([
        'success'           => true,
        'store_name'        => apiGetSetting($pdo, 'site_name', APP_NAME),
        'tagline'           => apiGetSetting($pdo, 'site_tagline', 'Generational Leather Craftsmanship & Heritage Luxury'),
        'timezone'          => 'UTC',
        'server_time_utc'   => gmdate('Y-m-d H:i:s'),
        'api_version'       => ApiKeyService::API_VERSION,
        'key_label'         => $keyRecord['name'],
        'key_prefix'        => $keyRecord['key_prefix'],
        'scopes'            => $keyRecord['scopes'],
        'allowed_countries' => $allowedCountries,
        'countries'         => $countries,
        'total_products'    => (int)($stats['total_products'] ?? 0),
        'counts'            => [
            'all'        => (int)($stats['total_products'] ?? 0),
            'published'  => (int)($stats['published_products'] ?? 0),
            'draft'      => (int)($stats['draft_products'] ?? 0),
            'archived'   => (int)($stats['archived_products'] ?? 0),
            'categories' => $catCount,
        ],
        'date_range'        => [
            'min_date'        => $stats['min_date'] ?? null,
            'max_date'        => $stats['max_date'] ?? null,
            'last_updated_at' => $stats['last_updated_at'] ?? null,
        ],
    ]);
} catch (\Throwable $e) {
    error_log('Buller API ping error: ' . $e->getMessage());
    apiLogRequest($pdo, (int)$keyRecord['id'], 'ping', [], 0, 500);
    apiError('Unable to retrieve store metadata.', 500, 'INTERNAL_ERROR');
}
