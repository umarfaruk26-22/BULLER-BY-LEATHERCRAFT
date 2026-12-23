<?php
/**
 * BULLER LEATHER - API v1: Filtered, Paginated, Multi-Country Products Endpoint
 * GET /api/v1/products
 */

require_once __DIR__ . '/_auth.php';
apiRequireGet();

use App\Core\ApiKeyService;

$pdo = apiGetDb();
$keyRecord = apiAuthenticate($pdo, 'products', 'read:products');
$hasSizes = ApiKeyService::hasSizesColumn($pdo);

// -------------------------------------------------------------------------
// 1. Parse & Validate Query Parameters
// -------------------------------------------------------------------------
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = (int)($_GET['per_page'] ?? 50);
if ($perPage < 1) $perPage = 50;
if ($perPage > 200) $perPage = 200;
$offset = ($page - 1) * $perPage;

// Optional timezone for evaluating YYYY-MM-DD date filters (default UTC, supports Asia/Kolkata etc.)
$tzInput = trim((string)($_GET['timezone'] ?? 'UTC'));
try {
    new \DateTimeZone($tzInput);
    $filterTz = $tzInput;
} catch (\Throwable $e) {
    $filterTz = 'UTC';
}

$dateFieldParam = trim((string)($_GET['date_field'] ?? 'created_at'));
$dateFieldMap = [
    'created_at' => 'p.`created_at`',
    'updated_at' => 'p.`updated_at`',
];
$dateCol = $dateFieldMap[$dateFieldParam] ?? $dateFieldMap['created_at'];
$dateFieldUsed = isset($dateFieldMap[$dateFieldParam]) ? $dateFieldParam : 'created_at';

$upToDate = apiValidateDate($_GET['up_to_date'] ?? null);
$dateFrom = apiValidateDate($_GET['date_from'] ?? null);
$dateTo = apiValidateDate($_GET['date_to'] ?? null);

if (!empty($_GET['up_to_date']) && $upToDate === null) {
    apiError('Invalid up_to_date format. Use YYYY-MM-DD.', 400, 'INVALID_DATE');
}
if (!empty($_GET['date_from']) && $dateFrom === null) {
    apiError('Invalid date_from format. Use YYYY-MM-DD.', 400, 'INVALID_DATE');
}
if (!empty($_GET['date_to']) && $dateTo === null) {
    apiError('Invalid date_to format. Use YYYY-MM-DD.', 400, 'INVALID_DATE');
}

$effectiveDateTo = $dateTo;
if ($upToDate !== null) {
    $effectiveDateTo = ($effectiveDateTo === null || $upToDate < $effectiveDateTo) ? $upToDate : $effectiveDateTo;
}

$statusParam = strtolower(trim((string)($_GET['status'] ?? 'published')));
if (!in_array($statusParam, ['published', 'draft', 'archived', 'all'], true)) {
    $statusParam = 'published';
}

// Country pricing filter (enforces key's allowed_countries_list!)
$requestedCountry = strtoupper(trim((string)($_GET['country'] ?? 'ALL')));
$allowedCountries = $keyRecord['allowed_countries_list'] ?? [];
$pricingCountryFilterCodes = [];

if ($requestedCountry !== '' && $requestedCountry !== 'ALL') {
    $reqCodes = array_values(array_unique(array_filter(array_map('trim', explode(',', $requestedCountry)))));
    if (!empty($allowedCountries)) {
        $reqCodes = array_values(array_intersect($reqCodes, $allowedCountries));
        if (empty($reqCodes)) {
            apiError('This API key is not authorized for the requested country code.', 403, 'COUNTRY_NOT_ALLOWED');
        }
    }
    $pricingCountryFilterCodes = $reqCodes;
} elseif (!empty($allowedCountries)) {
    $pricingCountryFilterCodes = $allowedCountries;
}

$search = trim((string)($_GET['search'] ?? ''));
$inStockOnly = in_array(strtolower((string)($_GET['in_stock_only'] ?? '0')), ['1', 'true', 'yes'], true);
$stripHtml = in_array(strtolower((string)($_GET['strip_html'] ?? '0')), ['1', 'true', 'yes'], true);

$minPrice = (isset($_GET['min_price']) && $_GET['min_price'] !== '') ? (float)$_GET['min_price'] : null;
$maxPrice = (isset($_GET['max_price']) && $_GET['max_price'] !== '') ? (float)$_GET['max_price'] : null;

$categoryIds = array_values(array_filter(array_map('intval', ApiKeyService::parseCsvParam($_GET['category_ids'] ?? ($_GET['category_id'] ?? null))), static fn($v) => $v > 0));
$categorySlugs = ApiKeyService::parseCsvParam($_GET['category_slugs'] ?? null);
$selectedIds = array_values(array_filter(array_map('intval', ApiKeyService::parseCsvParam($_GET['ids'] ?? null)), static fn($v) => $v > 0));
$leatherTypes = ApiKeyService::parseCsvParam($_GET['leather_types'] ?? null);
$colorsFilter = ApiKeyService::parseCsvParam($_GET['colors'] ?? null);
$sizesFilter = ApiKeyService::parseCsvParam($_GET['sizes'] ?? null);

$includeImagesReq = !isset($_GET['include_images']) || in_array(strtolower((string)$_GET['include_images']), ['1', 'true', 'yes'], true);
$includePricingReq = !isset($_GET['include_pricing']) || in_array(strtolower((string)$_GET['include_pricing']), ['1', 'true', 'yes'], true);
$includeReviewsReq = isset($_GET['include_reviews']) && in_array(strtolower((string)$_GET['include_reviews']), ['1', 'true', 'yes'], true);

// Field projection whitelist
$allFieldKeys = array_column(ApiKeyService::exportableFields(), 'key');
$requestedFieldsRaw = ApiKeyService::parseCsvParam($_GET['fields'] ?? null);
if (!empty($requestedFieldsRaw)) {
    $selectedFields = array_values(array_intersect($requestedFieldsRaw, $allFieldKeys));
    if (empty($selectedFields)) {
        apiError('None of the requested fields are valid.', 400, 'INVALID_FIELDS');
    }
    if (!in_array('images', $selectedFields, true)) $includeImagesReq = false;
    if (!in_array('pricing', $selectedFields, true)) $includePricingReq = false;
    if (!in_array('reviews', $selectedFields, true)) $includeReviewsReq = false;
} else {
    $selectedFields = array_values(array_filter($allFieldKeys, static function ($k) use ($includeImagesReq, $includePricingReq, $includeReviewsReq) {
        if ($k === 'images' && !$includeImagesReq) return false;
        if ($k === 'pricing' && !$includePricingReq) return false;
        if ($k === 'reviews' && !$includeReviewsReq) return false;
        return true;
    }));
}

$omittedScopes = [];
$includeImages = $includeImagesReq;
if ($includeImages && !apiKeyHasScope($keyRecord, 'read:images')) {
    $includeImages = false;
    $omittedScopes[] = 'read:images';
}
$includePricing = $includePricingReq;
if ($includePricing && !apiKeyHasScope($keyRecord, 'read:pricing')) {
    $includePricing = false;
    $omittedScopes[] = 'read:pricing';
}
$includeReviews = $includeReviewsReq;
if ($includeReviews && !apiKeyHasScope($keyRecord, 'read:reviews')) {
    $includeReviews = false;
    $omittedScopes[] = 'read:reviews';
}

$sortParam = strtolower(trim((string)($_GET['sort'] ?? 'newest')));
$sortMap = [
    'newest'       => 'p.`created_at` DESC, p.`id` DESC',
    'oldest'       => 'p.`created_at` ASC, p.`id` ASC',
    'updated_desc' => 'p.`updated_at` DESC, p.`id` DESC',
    'updated_asc'  => 'p.`updated_at` ASC, p.`id` ASC',
    'title_asc'    => 'p.`title` ASC, p.`id` DESC',
    'title_desc'   => 'p.`title` DESC, p.`id` DESC',
];
$orderBy = $sortMap[$sortParam] ?? $sortMap['newest'];

// -------------------------------------------------------------------------
// 2. Build Safe Parameterized WHERE Clauses
// -------------------------------------------------------------------------
$where = ['1=1'];
$params = [];

if ($statusParam !== 'all') {
    $where[] = 'p.`status` = ?';
    $params[] = $statusParam;
}

if ($dateFrom !== null) {
    $where[] = "{$dateCol} >= ?";
    $params[] = apiDateBoundaryToUtc($dateFrom, '00:00:00', $filterTz);
}
if ($effectiveDateTo !== null) {
    $where[] = "{$dateCol} <= ?";
    $params[] = apiDateBoundaryToUtc($effectiveDateTo, '23:59:59', $filterTz);
}

if (!empty($selectedIds)) {
    $ph = implode(',', array_fill(0, count($selectedIds), '?'));
    $where[] = "p.`id` IN ({$ph})";
    $params = array_merge($params, $selectedIds);
}

if (!empty($categoryIds)) {
    $ph = implode(',', array_fill(0, count($categoryIds), '?'));
    $where[] = "p.`category_id` IN ({$ph})";
    $params = array_merge($params, $categoryIds);
}

if (!empty($categorySlugs)) {
    $ph = implode(',', array_fill(0, count($categorySlugs), '?'));
    $where[] = "c.`slug` IN ({$ph})";
    $params = array_merge($params, $categorySlugs);
}

if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = '(p.`title` LIKE ? OR p.`sku` LIKE ? OR p.`slug` LIKE ? OR p.`short_description` LIKE ? OR p.`leather_type` LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}

if (!empty($leatherTypes)) {
    $ph = implode(',', array_fill(0, count($leatherTypes), '?'));
    $where[] = "p.`leather_type` IN ({$ph})";
    $params = array_merge($params, $leatherTypes);
}

foreach (['is_featured', 'is_bestseller', 'is_new_arrival', 'has_personalization'] as $flag) {
    if (isset($_GET[$flag]) && $_GET[$flag] !== '') {
        $val = in_array(strtolower((string)$_GET[$flag]), ['1', 'true', 'yes'], true) ? 1 : 0;
        $where[] = "p.`{$flag}` = ?";
        $params[] = $val;
    }
}

if (!empty($colorsFilter)) {
    $cOr = [];
    foreach ($colorsFilter as $c) {
        $cOr[] = "FIND_IN_SET(LOWER(?), LOWER(REPLACE(COALESCE(p.`color`, ''), ', ', ','))) > 0";
        $params[] = $c;
        $cOr[] = "LOWER(COALESCE(p.`color`, '')) LIKE LOWER(?)";
        $params[] = '%' . $c . '%';
    }
    $where[] = '(' . implode(' OR ', $cOr) . ')';
}

if ($hasSizes && !empty($sizesFilter)) {
    $sOr = [];
    foreach ($sizesFilter as $s) {
        $sOr[] = "FIND_IN_SET(LOWER(?), LOWER(REPLACE(COALESCE(p.`sizes`, ''), ', ', ','))) > 0";
        $params[] = $s;
    }
    $where[] = '(' . implode(' OR ', $sOr) . ')';
}

// Country-scoped stock/price EXISTS filters
if ($inStockOnly || $minPrice !== null || $maxPrice !== null) {
    $subWhere = ['pcp.`product_id` = p.`id`', 'pcp.`is_available` = 1'];
    if (!empty($pricingCountryFilterCodes)) {
        $ph = implode(',', array_fill(0, count($pricingCountryFilterCodes), '?'));
        $subWhere[] = "co.`code` IN ({$ph})";
        $params = array_merge($params, $pricingCountryFilterCodes);
    }
    if ($inStockOnly) {
        $subWhere[] = 'pcp.`stock_quantity` > 0';
    }
    if ($minPrice !== null) {
        $subWhere[] = 'COALESCE(NULLIF(pcp.`discount_price`, 0), pcp.`original_price`) >= ?';
        $params[] = $minPrice;
    }
    if ($maxPrice !== null) {
        $subWhere[] = 'COALESCE(NULLIF(pcp.`discount_price`, 0), pcp.`original_price`) <= ?';
        $params[] = $maxPrice;
    }
    $where[] = 'EXISTS (SELECT 1 FROM `product_country_pricing` pcp INNER JOIN `countries` co ON co.`id` = pcp.`country_id` WHERE ' . implode(' AND ', $subWhere) . ')';
}

$whereSql = implode(' AND ', $where);

$appliedFilters = array_filter([
    'date_field'    => $dateFieldUsed,
    'timezone'      => $filterTz,
    'date_from'     => $dateFrom,
    'date_to'       => $effectiveDateTo,
    'status'        => $statusParam,
    'country'       => !empty($pricingCountryFilterCodes) ? implode(',', $pricingCountryFilterCodes) : 'ALL',
    'category_ids'  => $categoryIds ?: null,
    'ids_count'     => !empty($selectedIds) ? count($selectedIds) : null,
    'search'        => $search !== '' ? $search : null,
    'in_stock_only' => $inStockOnly ? 1 : null,
    'min_price'     => $minPrice,
    'max_price'     => $maxPrice,
    'leather_types' => $leatherTypes ?: null,
    'colors'        => $colorsFilter ?: null,
    'sizes'         => $sizesFilter ?: null,
    'sort'          => $sortParam,
    'page'          => $page,
    'per_page'      => $perPage,
], static fn($v) => $v !== null);

// -------------------------------------------------------------------------
// 3. Execute Count, Paginated Fetch & Bulk Relations (Zero N+1)
// -------------------------------------------------------------------------
try {
    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `products` p
        LEFT JOIN `categories` c ON p.`category_id` = c.`id`
        WHERE {$whereSql}
    ");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $totalPages = $total > 0 ? (int)ceil($total / $perPage) : 0;

    $queryParams = array_merge($params, [$perPage, $offset]);
    $stmt = $pdo->prepare("
        SELECT p.*, c.`name` AS `category_name`, c.`slug` AS `category_slug`
        FROM `products` p
        LEFT JOIN `categories` c ON p.`category_id` = c.`id`
        WHERE {$whereSql}
        ORDER BY {$orderBy}
        LIMIT ? OFFSET ?
    ");
    $stmt->execute($queryParams);
    $rows = $stmt->fetchAll();

    $productIds = array_map(static fn($r) => (int)$r['id'], $rows);
    $imagesByProduct = [];
    $pricingByProduct = [];
    $reviewsByProduct = [];

    if (!empty($productIds)) {
        $idPh = implode(',', array_fill(0, count($productIds), '?'));

        if ($includeImages) {
            $imgStmt = $pdo->prepare("
                SELECT `id`, `product_id`, `image_url`, `alt_text`, `color_name`, `sort_order`
                FROM `product_images`
                WHERE `product_id` IN ({$idPh})
                ORDER BY `sort_order` ASC, `id` ASC
            ");
            $imgStmt->execute($productIds);
            foreach ($imgStmt->fetchAll() as $img) {
                $pid = (int)$img['product_id'];
                $imgId = (int)$img['id'];
                $imagesByProduct[$pid][] = [
                    'id'          => $imgId,
                    'url'         => apiResolveImageUrl($img['image_url']),
                    'stream_url'  => BL_API_SITE_URL . 'api/v1/image?id=' . $imgId,
                    'image_path'  => $img['image_url'],
                    'alt_text'    => $img['alt_text'] ?? null,
                    'color_name'  => $img['color_name'] ?? null,
                    'is_primary'  => false,
                    'sort_order'  => (int)$img['sort_order'],
                    'file_exists' => apiResolveLocalAssetPath($img['image_url']) !== null,
                ];
            }
        }

        if ($includePricing) {
            $pParams = $productIds;
            $cFilterSql = '';
            if (!empty($pricingCountryFilterCodes)) {
                $cPh = implode(',', array_fill(0, count($pricingCountryFilterCodes), '?'));
                $cFilterSql = " AND co.`code` IN ({$cPh})";
                $pParams = array_merge($pParams, $pricingCountryFilterCodes);
            }
            $prStmt = $pdo->prepare("
                SELECT pcp.*, co.`code` AS `country_code`, co.`name` AS `country_name`,
                       co.`currency_code`, co.`currency_symbol`, co.`tax_rate_percent`
                FROM `product_country_pricing` pcp
                INNER JOIN `countries` co ON co.`id` = pcp.`country_id`
                WHERE pcp.`product_id` IN ({$idPh}){$cFilterSql}
                ORDER BY co.`id` ASC
            ");
            $prStmt->execute($pParams);
            foreach ($prStmt->fetchAll() as $pr) {
                $pid = (int)$pr['product_id'];
                $orig = (float)$pr['original_price'];
                $disc = ($pr['discount_price'] !== null && (float)$pr['discount_price'] > 0) ? (float)$pr['discount_price'] : null;
                $effective = ($disc !== null && $disc < $orig) ? $disc : $orig;
                $discPct = ($disc !== null && $orig > 0 && $disc < $orig) ? (int)round((($orig - $disc) / $orig) * 100) : 0;

                $pricingByProduct[$pid][] = [
                    'country_id'          => (int)$pr['country_id'],
                    'country_code'        => $pr['country_code'],
                    'country_name'        => $pr['country_name'],
                    'currency_code'       => $pr['currency_code'],
                    'currency_symbol'     => $pr['currency_symbol'],
                    'original_price'      => $orig,
                    'discount_price'      => $disc,
                    'effective_price'     => $effective,
                    'discount_percent'    => $discPct,
                    'discount_start_date' => $pr['discount_start_date'],
                    'discount_end_date'   => $pr['discount_end_date'],
                    'stock_quantity'      => (int)$pr['stock_quantity'],
                    'low_stock_threshold' => (int)$pr['low_stock_threshold'],
                    'is_available'        => (bool)$pr['is_available'],
                    'tax_rate_percent'    => (float)$pr['tax_rate_percent'],
                ];
            }
        }

        if ($includeReviews) {
            $revStmt = $pdo->prepare("
                SELECT r.`id`, r.`product_id`, r.`rating`, r.`review_title`, r.`review_body`, r.`created_at`,
                       co.`code` AS `country_code`
                FROM `product_reviews` r
                LEFT JOIN `countries` co ON co.`id` = r.`country_id`
                WHERE r.`product_id` IN ({$idPh}) AND r.`status` = 'approved'
                ORDER BY r.`created_at` DESC
            ");
            $revStmt->execute($productIds);
            foreach ($revStmt->fetchAll() as $rev) {
                $pid = (int)$rev['product_id'];
                $reviewsByProduct[$pid][] = [
                    'id'           => (int)$rev['id'],
                    'country_code' => $rev['country_code'] ?? null,
                    'rating'       => (int)$rev['rating'],
                    'title'        => $rev['review_title'],
                    'comment'      => $rev['review_body'],
                    'created_at'   => $rev['created_at'],
                ];
            }
        }
    }

    // ---------------------------------------------------------------------
    // 4. Format & Project Output Rows
    // ---------------------------------------------------------------------
    $fieldFlip = array_flip($selectedFields);
    $products = [];

    foreach ($rows as $row) {
        $pid = (int)$row['id'];
        $detailed = $row['detailed_description'] ?? '';
        $care = $row['care_instructions'] ?? '';
        if ($stripHtml) {
            $detailed = ApiKeyService::htmlToPlainText($detailed);
            $care = ApiKeyService::htmlToPlainText($care);
        }

        // Merge primary_image cleanly into images array
        $prodImages = [];
        if ($includeImages) {
            $primaryPath = trim((string)($row['primary_image'] ?? ''));
            $gallery = $imagesByProduct[$pid] ?? [];
            $seenPrimary = false;
            foreach ($gallery as $g) {
                if ($primaryPath !== '' && $g['image_path'] === $primaryPath && !$seenPrimary) {
                    $g['is_primary'] = true;
                    $seenPrimary = true;
                }
                $prodImages[] = $g;
            }
            if ($primaryPath !== '' && !$seenPrimary) {
                array_unshift($prodImages, [
                    'id'          => 0,
                    'url'         => apiResolveImageUrl($primaryPath),
                    'stream_url'  => BL_API_SITE_URL . 'api/v1/image?product_id=' . $pid . '&primary=1',
                    'image_path'  => $primaryPath,
                    'alt_text'    => $row['title'],
                    'color_name'  => null,
                    'is_primary'  => true,
                    'sort_order'  => 0,
                    'file_exists' => apiResolveLocalAssetPath($primaryPath) !== null,
                ]);
            } elseif (!empty($prodImages) && !$seenPrimary) {
                $prodImages[0]['is_primary'] = true;
            }
        }

        $pConfig = null;
        if (!empty($row['personalization_config'])) {
            $decodedCfg = json_decode((string)$row['personalization_config'], true);
            $pConfig = is_array($decodedCfg) ? $decodedCfg : $row['personalization_config'];
        }

        $fullItem = [
            'id'                     => $pid,
            'sku'                    => $row['sku'],
            'title'                  => $row['title'],
            'slug'                   => $row['slug'],
            'category_id'            => $row['category_id'] !== null ? (int)$row['category_id'] : null,
            'category_name'          => $row['category_name'] ?? 'Uncategorized',
            'category_slug'          => $row['category_slug'] ?? null,
            'leather_type'           => $row['leather_type'] ?? '',
            'hardware_finish'        => $row['hardware_finish'] ?? '',
            'color'                  => ApiKeyService::parseCsvParam($row['color'] ?? ''),
            'sizes'                  => $hasSizes ? ApiKeyService::parseCsvParam($row['sizes'] ?? '') : [],
            'dimensions'             => $row['dimensions'] ?? '',
            'short_description'      => $row['short_description'] ?? '',
            'detailed_description'   => $detailed,
            'care_instructions'      => $care,
            'has_personalization'    => (bool)$row['has_personalization'],
            'personalization_config' => $pConfig,
            'is_featured'            => (bool)$row['is_featured'],
            'is_bestseller'          => (bool)$row['is_bestseller'],
            'is_new_arrival'         => (bool)$row['is_new_arrival'],
            'status'                 => $row['status'],
            'created_at'             => $row['created_at'],
            'updated_at'             => $row['updated_at'],
        ];

        if ($includePricing) {
            $fullItem['pricing'] = $pricingByProduct[$pid] ?? [];
        }
        if ($includeImages) {
            $fullItem['images'] = $prodImages;
        }
        if ($includeReviews) {
            $fullItem['reviews'] = $reviewsByProduct[$pid] ?? [];
        }

        $projected = [];
        foreach ($fullItem as $k => $v) {
            if (isset($fieldFlip[$k])) {
                $projected[$k] = $v;
            }
        }
        $products[] = $projected;
    }

    apiLogRequest($pdo, (int)$keyRecord['id'], 'products', $appliedFilters, count($products), 200);

    $meta = [
        'page'        => $page,
        'per_page'    => $perPage,
        'total'       => $total,
        'total_pages' => $totalPages,
        'returned'    => count($products),
        'timezone'    => 'UTC',
        'filter_tz'   => $filterTz,
        'filters'     => $appliedFilters,
    ];
    if (!empty($omittedScopes)) {
        $meta['omitted_due_to_scope'] = $omittedScopes;
    }

    apiJson([
        'success'  => true,
        'meta'     => $meta,
        'products' => $products,
    ]);
} catch (\Throwable $e) {
    error_log('Buller API products error: ' . $e->getMessage());
    apiLogRequest($pdo, (int)$keyRecord['id'], 'products', $appliedFilters, 0, 500);
    apiError('Unable to fetch products.', 500, 'INTERNAL_ERROR');
}
