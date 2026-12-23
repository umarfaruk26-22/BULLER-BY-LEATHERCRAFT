<?php
/**
 * BULLER LEATHER - API v1: Catalog Filter Metadata
 * GET /api/v1/meta
 */

require_once __DIR__ . '/_auth.php';
apiRequireGet();

use App\Core\ApiKeyService;

$pdo = apiGetDb();
$keyRecord = apiAuthenticate($pdo, 'meta', 'read:products');

try {
    $hasSizes = ApiKeyService::hasSizesColumn($pdo);

    $stats = $pdo->query("
        SELECT
            COUNT(*) AS total_all,
            SUM(CASE WHEN `status` = 'published' THEN 1 ELSE 0 END) AS total_published,
            SUM(CASE WHEN `status` = 'draft' THEN 1 ELSE 0 END) AS total_draft,
            SUM(CASE WHEN `status` = 'archived' THEN 1 ELSE 0 END) AS total_archived,
            SUM(CASE WHEN `is_featured` = 1 THEN 1 ELSE 0 END) AS total_featured,
            SUM(CASE WHEN `is_bestseller` = 1 THEN 1 ELSE 0 END) AS total_bestseller,
            SUM(CASE WHEN `is_new_arrival` = 1 THEN 1 ELSE 0 END) AS total_new_arrival,
            SUM(CASE WHEN `has_personalization` = 1 THEN 1 ELSE 0 END) AS total_personalized,
            MIN(DATE(`created_at`)) AS min_date,
            MAX(DATE(`created_at`)) AS max_date
        FROM `products`
    ")->fetch() ?: [];

    $colsSql = $hasSizes ? '`leather_type`, `hardware_finish`, `color`, `sizes`' : '`leather_type`, `hardware_finish`, `color`';
    $rows = $pdo->query("SELECT {$colsSql} FROM `products`")->fetchAll();

    $leatherTypes = [];
    $hardware = [];
    $colors = [];
    $sizes = [];

    foreach ($rows as $r) {
        $lt = trim((string)($r['leather_type'] ?? ''));
        if ($lt !== '') $leatherTypes[$lt] = true;
        $hf = trim((string)($r['hardware_finish'] ?? ''));
        if ($hf !== '') $hardware[$hf] = true;
        foreach (ApiKeyService::parseCsvParam($r['color'] ?? '') as $c) {
            $colors[$c] = true;
        }
        if ($hasSizes) {
            foreach (ApiKeyService::parseCsvParam($r['sizes'] ?? '') as $s) {
                $sizes[$s] = true;
            }
        }
    }

    $ltList = array_keys($leatherTypes);
    $hfList = array_keys($hardware);
    $cList = array_keys($colors);
    $sList = array_keys($sizes);
    natcasesort($ltList);
    natcasesort($hfList);
    natcasesort($cList);
    natcasesort($sList);

    // Countries allowed for this key
    $allowedCountries = $keyRecord['allowed_countries_list'] ?? [];
    if (!empty($allowedCountries)) {
        $ph = implode(',', array_fill(0, count($allowedCountries), '?'));
        $ctStmt = $pdo->prepare("SELECT `id`, `code`, `name`, `currency_code`, `currency_symbol` FROM `countries` WHERE `is_active` = 1 AND `code` IN ({$ph}) ORDER BY `id` ASC");
        $ctStmt->execute($allowedCountries);
    } else {
        $ctStmt = $pdo->query("SELECT `id`, `code`, `name`, `currency_code`, `currency_symbol` FROM `countries` WHERE `is_active` = 1 ORDER BY `id` ASC");
    }
    $countries = $ctStmt->fetchAll();

    // Filter exportable fields by scopes granted to this key
    $exportableFields = [];
    foreach (ApiKeyService::exportableFields() as $f) {
        if ($f['key'] === 'pricing' && !apiKeyHasScope($keyRecord, 'read:pricing')) continue;
        if ($f['key'] === 'images' && !apiKeyHasScope($keyRecord, 'read:images')) continue;
        if ($f['key'] === 'reviews' && !apiKeyHasScope($keyRecord, 'read:reviews')) continue;
        if ($f['key'] === 'sizes' && !$hasSizes) continue;
        $exportableFields[] = $f;
    }

    apiLogRequest($pdo, (int)$keyRecord['id'], 'meta', [], 1, 200);

    apiJson([
        'success'           => true,
        'timezone'          => 'UTC',
        'has_sizes_column'  => $hasSizes,
        'leather_types'     => array_values($ltList),
        'hardware_finishes' => array_values($hfList),
        'colors'            => array_values($cList),
        'sizes'             => array_values($sList),
        'countries'         => $countries,
        'date_range'        => [
            'min_date' => $stats['min_date'] ?? null,
            'max_date' => $stats['max_date'] ?? null,
        ],
        'counts'            => [
            'all'          => (int)($stats['total_all'] ?? 0),
            'published'    => (int)($stats['total_published'] ?? 0),
            'draft'        => (int)($stats['total_draft'] ?? 0),
            'archived'     => (int)($stats['total_archived'] ?? 0),
            'featured'     => (int)($stats['total_featured'] ?? 0),
            'bestseller'   => (int)($stats['total_bestseller'] ?? 0),
            'new_arrival'  => (int)($stats['total_new_arrival'] ?? 0),
            'personalized' => (int)($stats['total_personalized'] ?? 0),
        ],
        'exportable_fields' => $exportableFields,
    ]);
} catch (\Throwable $e) {
    error_log('Buller API meta error: ' . $e->getMessage());
    apiLogRequest($pdo, (int)$keyRecord['id'], 'meta', [], 0, 500);
    apiError('Unable to fetch catalog filter metadata.', 500, 'INTERNAL_ERROR');
}
