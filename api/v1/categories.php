<?php
/**
 * BULLER LEATHER - API v1: Categories List
 * GET /api/v1/categories
 */

require_once __DIR__ . '/_auth.php';
apiRequireGet();

$pdo = apiGetDb();
$keyRecord = apiAuthenticate($pdo, 'categories', 'read:categories');

$statusParam = strtolower(trim($_GET['status'] ?? 'all'));
$where = [];
$params = [];
if (in_array($statusParam, ['active', 'inactive'], true)) {
    $where[] = 'c.`status` = ?';
    $params[] = $statusParam;
}
$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $stmt = $pdo->prepare("
        SELECT
            c.`id`, c.`name`, c.`slug`, c.`description`, c.`image_url`,
            c.`parent_id`, c.`sort_order`, c.`status`, c.`created_at`,
            COUNT(p.`id`) AS `product_count`,
            SUM(CASE WHEN p.`status` = 'published' THEN 1 ELSE 0 END) AS `published_product_count`
        FROM `categories` c
        LEFT JOIN `products` p ON p.`category_id` = c.`id`
        {$whereSql}
        GROUP BY c.`id`
        ORDER BY c.`sort_order` ASC, c.`name` ASC
    ");
    $stmt->execute($params);

    $categories = [];
    foreach ($stmt->fetchAll() as $row) {
        $categories[] = [
            'id'                      => (int)$row['id'],
            'name'                    => $row['name'],
            'slug'                    => $row['slug'],
            'description'             => $row['description'],
            'image_url'               => apiResolveImageUrl($row['image_url'] ?? null),
            'parent_id'               => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
            'sort_order'              => (int)$row['sort_order'],
            'status'                  => $row['status'],
            'product_count'           => (int)$row['product_count'],
            'published_product_count' => (int)$row['published_product_count'],
            'created_at'              => $row['created_at'],
        ];
    }

    apiLogRequest($pdo, (int)$keyRecord['id'], 'categories', ['status' => $statusParam], count($categories), 200);

    apiJson([
        'success'    => true,
        'categories' => $categories,
    ]);
} catch (\Throwable $e) {
    error_log('Buller API categories error: ' . $e->getMessage());
    apiLogRequest($pdo, (int)$keyRecord['id'], 'categories', ['status' => $statusParam], 0, 500);
    apiError('Unable to fetch categories.', 500, 'INTERNAL_ERROR');
}
