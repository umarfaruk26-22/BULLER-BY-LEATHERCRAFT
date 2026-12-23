<?php
/**
 * BULLER LEATHER - API v1: Countries & Currencies List
 * GET /api/v1/countries
 */

require_once __DIR__ . '/_auth.php';
apiRequireGet();

$pdo = apiGetDb();
$keyRecord = apiAuthenticate($pdo, 'countries', 'read:countries');

try {
    $allowed = $keyRecord['allowed_countries_list'] ?? [];
    if (!empty($allowed)) {
        $ph = implode(',', array_fill(0, count($allowed), '?'));
        $stmt = $pdo->prepare("
            SELECT `id`, `code`, `name`, `currency_code`, `currency_symbol`, `currency_name`,
                   `exchange_rate_to_usd`, `tax_rate_percent`, `tax_name`,
                   `flat_shipping_rate`, `free_shipping_threshold`, `return_window_days`, `is_active`
            FROM `countries`
            WHERE `code` IN ({$ph})
            ORDER BY `id` ASC
        ");
        $stmt->execute($allowed);
    } else {
        $stmt = $pdo->query("
            SELECT `id`, `code`, `name`, `currency_code`, `currency_symbol`, `currency_name`,
                   `exchange_rate_to_usd`, `tax_rate_percent`, `tax_name`,
                   `flat_shipping_rate`, `free_shipping_threshold`, `return_window_days`, `is_active`
            FROM `countries`
            WHERE `is_active` = 1
            ORDER BY `id` ASC
        ");
    }

    $countries = [];
    foreach ($stmt->fetchAll() as $row) {
        $countries[] = [
            'id'                      => (int)$row['id'],
            'code'                    => $row['code'],
            'name'                    => $row['name'],
            'currency_code'           => $row['currency_code'],
            'currency_symbol'         => $row['currency_symbol'],
            'currency_name'           => $row['currency_name'],
            'exchange_rate_to_usd'    => (float)$row['exchange_rate_to_usd'],
            'tax_rate_percent'        => (float)$row['tax_rate_percent'],
            'tax_name'                => $row['tax_name'],
            'flat_shipping_rate'      => (float)$row['flat_shipping_rate'],
            'free_shipping_threshold' => (float)$row['free_shipping_threshold'],
            'return_window_days'      => (int)$row['return_window_days'],
            'is_active'               => (bool)$row['is_active'],
        ];
    }

    apiLogRequest($pdo, (int)$keyRecord['id'], 'countries', [], count($countries), 200);

    apiJson([
        'success'   => true,
        'countries' => $countries,
    ]);
} catch (\Throwable $e) {
    error_log('Buller API countries error: ' . $e->getMessage());
    apiLogRequest($pdo, (int)$keyRecord['id'], 'countries', [], 0, 500);
    apiError('Unable to fetch countries.', 500, 'INTERNAL_ERROR');
}
