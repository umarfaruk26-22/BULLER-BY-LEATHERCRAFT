<?php
/**
 * BULLER LEATHER - API v1: Authenticated Product Image Stream
 * GET /api/v1/image?id={image_id} OR ?product_id={product_id}&primary=1
 */

require_once __DIR__ . '/_auth.php';
apiRequireGet();

$pdo = apiGetDb();
$keyRecord = apiAuthenticate($pdo, 'image', 'read:images');

$imageId = (int)($_GET['id'] ?? 0);
$productId = (int)($_GET['product_id'] ?? 0);

try {
    $imagePath = null;
    if ($imageId > 0) {
        $stmt = $pdo->prepare("SELECT `image_url` FROM `product_images` WHERE `id` = ? LIMIT 1");
        $stmt->execute([$imageId]);
        $row = $stmt->fetch();
        $imagePath = $row['image_url'] ?? null;
    } elseif ($productId > 0) {
        $stmt = $pdo->prepare("SELECT `primary_image` FROM `products` WHERE `id` = ? LIMIT 1");
        $stmt->execute([$productId]);
        $row = $stmt->fetch();
        $imagePath = $row['primary_image'] ?? null;
    } else {
        apiError('Provide either id or product_id query parameter.', 400, 'INVALID_IMAGE_ID');
    }

    if (!$imagePath) {
        apiLogRequest($pdo, (int)$keyRecord['id'], 'image', ['id' => $imageId, 'product_id' => $productId], 0, 404);
        apiError('Image record not found.', 404, 'NOT_FOUND');
    }

    $localPath = apiResolveLocalAssetPath($imagePath);
    if ($localPath === null) {
        apiLogRequest($pdo, (int)$keyRecord['id'], 'image', ['id' => $imageId, 'reason' => 'file_missing'], 0, 404);
        apiError('Image file does not exist on server.', 404, 'FILE_NOT_FOUND');
    }

    $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
    ];
    $mime = $mimeMap[$ext] ?? 'application/octet-stream';
    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($localPath));

    apiLogRequest($pdo, (int)$keyRecord['id'], 'image', ['id' => $imageId, 'product_id' => $productId], 1, 200);

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($localPath));
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Cache-Control: private, max-age=300');
    readfile($localPath);
    exit;
} catch (\Throwable $e) {
    error_log('Buller API image error: ' . $e->getMessage());
    apiLogRequest($pdo, (int)$keyRecord['id'], 'image', ['id' => $imageId], 0, 500);
    apiError('Unable to stream image.', 500, 'INTERNAL_ERROR');
}
