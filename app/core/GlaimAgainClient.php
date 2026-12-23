<?php
namespace App\Core;

use PDO;
use ZipArchive;

/**
 * Secure Server-to-Server Client & Export Builder for GLAIMAGAIN Read-Only API v1
 */
class GlaimAgainClient
{
    public const SETTING_BASE_URL = 'glaimagain_sync_base_url';
    public const SETTING_API_KEY_ENC = 'glaimagain_sync_api_key_enc';
    public const SETTING_KEY_PREFIX = 'glaimagain_sync_key_prefix';
    public const SETTING_GROUP = 'external_sync';
    public const MAX_EXPORT_PRODUCTS = 2000;
    public const MAX_IMAGE_BYTES = 15728640; // 15 MB per image

    /**
     * Normalize GLAIMAGAIN base URL (accepts either https://domain.com or https://domain.com/api/v1)
     * Enforces basic SSRF guardrails.
     *
     * @return array{ok:bool, url?:string, error?:string}
     */
    public static function normalizeBaseUrl(string $rawUrl): array
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return ['ok' => false, 'error' => 'Please enter the GLAIMAGAIN Base URL (e.g. https://glaimagain.com).'];
        }

        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        $parts = parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return ['ok' => false, 'error' => 'Invalid URL format. Example: https://glaimagain.com'];
        }

        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['ok' => false, 'error' => 'Only http:// and https:// URLs are allowed.'];
        }

        $host = strtolower($parts['host']);
        $isLiveBuller = (isset($_SERVER['HTTP_HOST']) && str_contains(strtolower($_SERVER['HTTP_HOST']), 'bullerleather.com'));
        $isLocalTarget = in_array($host, ['localhost', '127.0.0.1', '::1'], true);

        if ($isLiveBuller && $isLocalTarget) {
            return ['ok' => false, 'error' => 'Live Buller Leather cannot connect to localhost. Use https://glaimagain.com instead.'];
        }

        if ($isLiveBuller && $scheme !== 'https') {
            return ['ok' => false, 'error' => 'Production connections must use https:// for API key security.'];
        }

        // Block cloud metadata / unspecified IPs
        $blockedHosts = ['169.254.169.254', '0.0.0.0', 'metadata.google.internal'];
        if (in_array($host, $blockedHosts, true)) {
            return ['ok' => false, 'error' => 'This host is blocked for security reasons.'];
        }

        // Strip trailing /api/v1 (if user pasted the API prefix box directly)
        $path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';
        $path = preg_replace('#/api/v1$#i', '', $path) ?? $path;
        $path = rtrim($path, '/');

        $portPart = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        $normalized = $scheme . '://' . $parts['host'] . $portPart . $path;

        return ['ok' => true, 'url' => $normalized];
    }

    /**
     * Derive stable 32-byte key for AES-256-GCM encryption at rest
     */
    private static function encryptionKey(): string
    {
        if (defined('BULLER_SYNC_SECRET') && strlen((string)BULLER_SYNC_SECRET) >= 16) {
            return hash('sha256', (string)BULLER_SYNC_SECRET, true);
        }
        $seed = (defined('DB_HOST') ? DB_HOST : 'localhost')
            . '|' . (defined('DB_NAME') ? DB_NAME : 'buller')
            . '|' . dirname(__DIR__, 2)
            . '|buller_glaimagain_sync_aes_v1';
        return hash('sha256', $seed, true);
    }

    public static function encryptSecret(string $plainText): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plainText, 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Failed to encrypt API key.');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decryptSecret(?string $encoded): ?string
    {
        if (empty($encoded)) {
            return null;
        }
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }

    /**
     * Persist credentials either encrypted in system_settings or session-only
     */
    public static function saveCredentials(PDO $db, string $baseUrl, string $apiKey, bool $persistEncrypted): void
    {
        $prefix = substr($apiKey, 0, 15);

        // Always keep in session for instant reuse in current Super Admin session
        $_SESSION['glaimagain_sync'] = [
            'base_url'   => $baseUrl,
            'api_key'    => $apiKey,
            'key_prefix' => $prefix,
            'persisted'  => $persistEncrypted,
        ];

        if ($persistEncrypted) {
            $enc = self::encryptSecret($apiKey);
            $stmt = $db->prepare("
                INSERT INTO system_settings (setting_key, setting_value, group_name)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), group_name = VALUES(group_name)
            ");
            $stmt->execute([self::SETTING_BASE_URL, $baseUrl, self::SETTING_GROUP]);
            $stmt->execute([self::SETTING_API_KEY_ENC, $enc, self::SETTING_GROUP]);
            $stmt->execute([self::SETTING_KEY_PREFIX, $prefix, self::SETTING_GROUP]);
        }
    }

    /**
     * Retrieve active credentials (session first, falling back to encrypted DB settings)
     *
     * @return array{base_url:string, api_key:string, key_prefix:string, persisted:bool}|null
     */
    public static function getActiveCredentials(PDO $db): ?array
    {
        if (!empty($_SESSION['glaimagain_sync']['base_url']) && !empty($_SESSION['glaimagain_sync']['api_key'])) {
            return $_SESSION['glaimagain_sync'];
        }

        try {
            $stmt = $db->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN (?, ?, ?)");
            $stmt->execute([self::SETTING_BASE_URL, self::SETTING_API_KEY_ENC, self::SETTING_KEY_PREFIX]);
            $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

            $baseUrl = trim((string)($rows[self::SETTING_BASE_URL] ?? ''));
            $apiKey = self::decryptSecret($rows[self::SETTING_API_KEY_ENC] ?? null);
            $prefix = trim((string)($rows[self::SETTING_KEY_PREFIX] ?? ''));

            if ($baseUrl !== '' && !empty($apiKey)) {
                $creds = [
                    'base_url'   => $baseUrl,
                    'api_key'    => $apiKey,
                    'key_prefix' => $prefix !== '' ? $prefix : substr($apiKey, 0, 15),
                    'persisted'  => true,
                ];
                $_SESSION['glaimagain_sync'] = $creds;
                return $creds;
            }
        } catch (\Throwable $e) {
            error_log('GlaimAgainClient load credentials error: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Get masked connection hint safe to render in HTML
     */
    public static function getMaskedStatus(PDO $db): array
    {
        $creds = self::getActiveCredentials($db);
        if (!$creds) {
            return [
                'has_saved'  => false,
                'base_url'   => 'https://glaimagain.com',
                'key_prefix' => '',
                'persisted'  => false,
            ];
        }

        return [
            'has_saved'  => true,
            'base_url'   => $creds['base_url'],
            'key_prefix' => $creds['key_prefix'],
            'persisted'  => (bool)($creds['persisted'] ?? false),
        ];
    }

    public static function clearCredentials(PDO $db): void
    {
        unset($_SESSION['glaimagain_sync']);
        $stmt = $db->prepare("DELETE FROM system_settings WHERE setting_key IN (?, ?, ?)");
        $stmt->execute([self::SETTING_BASE_URL, self::SETTING_API_KEY_ENC, self::SETTING_KEY_PREFIX]);
    }

    /**
     * Execute authenticated GET request against GLAIMAGAIN API v1 via cURL
     *
     * @return array{ok:bool, status:int, data?:array, error?:string}
     */
    public static function request(string $baseUrl, string $apiKey, string $endpoint, array $query = []): array
    {
        $endpoint = ltrim($endpoint, '/');
        $url = rtrim($baseUrl, '/') . '/api/v1/' . $endpoint;
        if (!empty($query)) {
            $filtered = [];
            foreach ($query as $k => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $filtered[$k] = $v;
            }
            if (!empty($filtered)) {
                $url .= '?' . http_build_query($filtered);
            }
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'X-API-Key: ' . $apiKey,
                'User-Agent: BullerLeather-CatalogSync/1.0',
            ],
        ]);

        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            return [
                'ok'     => false,
                'status' => 0,
                'error'  => 'Could not reach GLAIMAGAIN server: ' . ($curlErr ?: 'Connection failed'),
            ];
        }

        if ($status >= 300 && $status < 400) {
            return [
                'ok'     => false,
                'status' => $status,
                'error'  => "Unexpected redirect (HTTP {$status}) from GLAIMAGAIN API. Check the Base URL (e.g. https://glaimagain.com).",
            ];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [
                'ok'     => false,
                'status' => $status,
                'error'  => "Invalid non-JSON response (HTTP {$status}) from GLAIMAGAIN API.",
            ];
        }

        if ($status < 200 || $status >= 300 || empty($decoded['success'])) {
            $msg = $decoded['error']['message'] ?? $decoded['message'] ?? "API request failed with HTTP {$status}.";
            return [
                'ok'     => false,
                'status' => $status,
                'data'   => $decoded,
                'error'  => $msg,
            ];
        }

        return [
            'ok'     => true,
            'status' => $status,
            'data'   => $decoded,
        ];
    }

    public static function ping(string $baseUrl, string $apiKey): array
    {
        return self::request($baseUrl, $apiKey, 'ping');
    }

    public static function meta(string $baseUrl, string $apiKey): array
    {
        return self::request($baseUrl, $apiKey, 'meta');
    }

    public static function categories(string $baseUrl, string $apiKey): array
    {
        return self::request($baseUrl, $apiKey, 'categories', ['status' => 'all']);
    }

    public static function products(string $baseUrl, string $apiKey, array $params): array
    {
        return self::request($baseUrl, $apiKey, 'products', $params);
    }

    /**
     * Paginate through all matching products up to a safe cap
     *
     * @return array{ok:bool, products:array, meta:array, error?:string}
     */
    public static function fetchAllProducts(string $baseUrl, string $apiKey, array $params, int $maxProducts = self::MAX_EXPORT_PRODUCTS): array
    {
        $all = [];
        $page = 1;
        $perPage = 100;
        $lastMeta = [];

        do {
            $query = array_merge($params, [
                'page'     => $page,
                'per_page' => $perPage,
            ]);
            $res = self::products($baseUrl, $apiKey, $query);
            if (!$res['ok']) {
                return [
                    'ok'       => false,
                    'products' => [],
                    'meta'     => $lastMeta,
                    'error'    => $res['error'] ?? 'Failed to fetch products.',
                ];
            }

            $batch = $res['data']['products'] ?? [];
            $lastMeta = $res['data']['meta'] ?? [];
            foreach ($batch as $item) {
                $all[] = $item;
                if (count($all) >= $maxProducts) {
                    break 2;
                }
            }

            $totalPages = (int)($lastMeta['total_pages'] ?? 1);
            $page++;
        } while ($page <= $totalPages && !empty($batch));

        return [
            'ok'       => true,
            'products' => $all,
            'meta'     => $lastMeta,
        ];
    }

    /**
     * Normalize filter payload coming from Buller Leather UI POST request
     */
    public static function buildApiFiltersFromInput(array $input): array
    {
        $filters = [];

        $dateField = in_array(($input['date_field'] ?? 'created_at'), ['created_at', 'updated_at'], true)
            ? $input['date_field']
            : 'created_at';
        $filters['date_field'] = $dateField;

        $dateMode = $input['date_mode'] ?? 'up_to';
        if ($dateMode === 'range') {
            if (!empty($input['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$input['date_from'])) {
                $filters['date_from'] = (string)$input['date_from'];
            }
            if (!empty($input['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$input['date_to'])) {
                $filters['date_to'] = (string)$input['date_to'];
            }
        } else {
            if (!empty($input['up_to_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$input['up_to_date'])) {
                $filters['up_to_date'] = (string)$input['up_to_date'];
            }
        }

        $status = strtolower(trim((string)($input['status'] ?? 'all')));
        $filters['status'] = in_array($status, ['active', 'inactive', 'all'], true) ? $status : 'all';

        if (!empty($input['category_ids'])) {
            $ids = is_array($input['category_ids']) ? $input['category_ids'] : explode(',', (string)$input['category_ids']);
            $ids = array_values(array_filter(array_map('intval', $ids), static fn($v) => $v > 0));
            if (!empty($ids)) {
                $filters['category_ids'] = implode(',', $ids);
            }
        }

        if (!empty($input['search'])) {
            $filters['search'] = trim((string)$input['search']);
        }

        if (!empty($input['in_stock_only']) && $input['in_stock_only'] !== '0') {
            $filters['in_stock_only'] = '1';
        }

        if (isset($input['min_price']) && $input['min_price'] !== '') {
            $filters['min_price'] = (float)$input['min_price'];
        }
        if (isset($input['max_price']) && $input['max_price'] !== '') {
            $filters['max_price'] = (float)$input['max_price'];
        }

        foreach (['is_featured', 'is_new_arrival', 'is_best_seller'] as $flag) {
            if (!empty($input[$flag]) && $input[$flag] !== '0') {
                $filters[$flag] = '1';
            }
        }

        if (!empty($input['sizes'])) {
            $sizes = is_array($input['sizes']) ? $input['sizes'] : explode(',', (string)$input['sizes']);
            $sizes = array_values(array_filter(array_map('trim', $sizes), static fn($v) => $v !== ''));
            if (!empty($sizes)) {
                $filters['sizes'] = implode(',', $sizes);
            }
        }

        if (!empty($input['colors'])) {
            $colors = is_array($input['colors']) ? $input['colors'] : explode(',', (string)$input['colors']);
            $colors = array_values(array_filter(array_map('trim', $colors), static fn($v) => $v !== ''));
            if (!empty($colors)) {
                $filters['colors'] = implode(',', $colors);
            }
        }

        $allowedSorts = ['newest', 'oldest', 'updated_desc', 'updated_asc', 'price_asc', 'price_desc', 'name_asc', 'name_desc', 'stock_desc', 'stock_asc'];
        $sort = strtolower(trim((string)($input['sort'] ?? 'newest')));
        $filters['sort'] = in_array($sort, $allowedSorts, true) ? $sort : 'newest';

        // Exact picked product IDs mode
        if (($input['selection_mode'] ?? 'all') === 'selected' && !empty($input['selected_ids'])) {
            $sel = is_array($input['selected_ids']) ? $input['selected_ids'] : explode(',', (string)$input['selected_ids']);
            $sel = array_values(array_filter(array_map('intval', $sel), static fn($v) => $v > 0));
            if (!empty($sel)) {
                $filters['ids'] = implode(',', array_unique($sel));
            }
        }

        return $filters;
    }

    /**
     * Check whether a candidate URL belongs strictly to the same origin (scheme + host + port) as baseUrl
     */
    public static function isSameOriginUrl(string $candidateUrl, string $baseUrl): bool
    {
        $c = parse_url($candidateUrl);
        $b = parse_url($baseUrl);
        if (!$c || !$b || empty($c['scheme']) || empty($c['host']) || empty($b['scheme']) || empty($b['host'])) {
            return false;
        }
        $cPort = $c['port'] ?? (strtolower($c['scheme']) === 'https' ? 443 : 80);
        $bPort = $b['port'] ?? (strtolower($b['scheme']) === 'https' ? 443 : 80);

        return strtolower($c['scheme']) === strtolower($b['scheme'])
            && strtolower($c['host']) === strtolower($b['host'])
            && (int)$cPort === (int)$bPort;
    }

    /**
     * Safely download an image from the connected GLAIMAGAIN origin (with authenticated stream fallback)
     *
     * @return array{ok:bool, bytes?:string, ext?:string, error?:string}
     */
    private static function downloadProductImage(string $baseUrl, string $apiKey, array $img): array
    {
        $candidates = [];
        if (!empty($img['url']) && self::isSameOriginUrl((string)$img['url'], $baseUrl)) {
            $candidates[] = ['url' => (string)$img['url'], 'auth' => false];
        }
        if (!empty($img['stream_url']) && self::isSameOriginUrl((string)$img['stream_url'], $baseUrl)) {
            $candidates[] = ['url' => (string)$img['stream_url'], 'auth' => true];
        }

        if (empty($candidates)) {
            return ['ok' => false, 'error' => 'Image URL rejected (origin mismatch or missing).'];
        }

        $lastErr = 'Download failed.';
        foreach ($candidates as $cand) {
            $headers = ['User-Agent: BullerLeather-CatalogSync/1.0'];
            if ($cand['auth']) {
                $headers[] = 'X-API-Key: ' . $apiKey;
            }

            $ch = curl_init($cand['url']);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT        => 25,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => $headers,
            ]);
            $bytes = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $ctype = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
            $err = curl_error($ch);
            curl_close($ch);

            if ($bytes === false || $status !== 200 || $bytes === '') {
                $lastErr = $err ?: "HTTP {$status}";
                continue;
            }
            if (strlen($bytes) > self::MAX_IMAGE_BYTES) {
                return ['ok' => false, 'error' => 'Image exceeds 15 MB limit.'];
            }

            $ext = strtolower(pathinfo((string)parse_url($cand['url'], PHP_URL_PATH), PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true)) {
                $ext = match (true) {
                    str_contains($ctype, 'png') => 'png',
                    str_contains($ctype, 'webp') => 'webp',
                    str_contains($ctype, 'gif') => 'gif',
                    str_contains($ctype, 'svg') => 'svg',
                    default => 'jpg',
                };
            }

            return ['ok' => true, 'bytes' => $bytes, 'ext' => $ext];
        }

        return ['ok' => false, 'error' => $lastErr];
    }

    /**
     * Neutralize spreadsheet formula injection on string cells
     */
    private static function safeCsvCell($value)
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        $str = (string)$value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            // Keep clean negative numbers numeric
            if (is_numeric($str)) {
                return $str;
            }
            return "'" . $str;
        }
        return $str;
    }

    private static function safeSegment(string $text, string $fallback = 'item'): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9._-]+/', '-', trim($text)) ?? '';
        $clean = trim($clean, '-.');
        return $clean !== '' ? substr($clean, 0, 80) : $fallback;
    }

    private static function buildCsvString(array $headers, array $rows): string
    {
        $fp = fopen('php://temp', 'r+');
        // UTF-8 BOM so Microsoft Excel renders ₹, Unicode, and bullets properly
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            fputcsv($fp, array_map([self::class, 'safeCsvCell'], $row));
        }
        rewind($fp);
        $content = stream_get_contents($fp);
        fclose($fp);
        return $content === false ? '' : $content;
    }

    /**
     * Build and stream ZIP / CSV / JSON directly to user's desktop download folder
     *
     * @return array{ok:bool, error?:string, count?:int}
     */
    public static function streamExport(
        string $format,
        string $baseUrl,
        string $apiKey,
        array $products,
        array $selectedFields,
        array $options = []
    ): array {
        $format = in_array($format, ['zip', 'csv', 'json'], true) ? $format : 'zip';
        $includeImageFiles = ($format === 'zip') && !empty($options['download_images']) && in_array('images', $selectedFields, true);
        $stripHtml = !empty($options['strip_html']);
        $timestamp = date('Y-m-d_His');
        $folderName = 'glaimagain_export_' . $timestamp;

        // Clear any stray output buffers before streaming file download
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        // JSON-only export
        if ($format === 'json') {
            $payload = json_encode([
                'exported_at'    => gmdate('Y-m-d\TH:i:s\Z'),
                'source_url'     => $baseUrl,
                'source_timezone'=> $options['timezone'] ?? 'Asia/Kolkata',
                'total_products' => count($products),
                'filters'        => $options['filters'] ?? [],
                'products'       => $products,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $folderName . '.json"');
            header('Content-Length: ' . strlen($payload));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo $payload;
            exit;
        }

        // Download images into temp zip if requested
        $localImageMap = [];
        $skippedImages = [];
        $downloadedImagesCount = 0;

        $tmpZipPath = null;
        $zip = null;

        if ($format === 'zip') {
            if (!class_exists('ZipArchive')) {
                return ['ok' => false, 'error' => 'PHP ZipArchive extension is not enabled on this server. Choose CSV or JSON format.'];
            }
            $tmpZipPath = tempnam(sys_get_temp_dir(), 'gla_exp_');
            if ($tmpZipPath === false) {
                return ['ok' => false, 'error' => 'Unable to create temporary export file.'];
            }
            register_shutdown_function(static function () use ($tmpZipPath) {
                if ($tmpZipPath && file_exists($tmpZipPath)) {
                    @unlink($tmpZipPath);
                }
            });

            $zip = new ZipArchive();
            if ($zip->open($tmpZipPath, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
                return ['ok' => false, 'error' => 'Unable to initialize ZIP archive.'];
            }

            if ($includeImageFiles) {
                foreach ($products as $prod) {
                    $pid = (int)($prod['id'] ?? 0);
                    $skuFolder = self::safeSegment((string)($prod['sku'] ?? ('PROD-' . $pid)), 'PROD-' . $pid);
                    $images = $prod['images'] ?? [];
                    if (!is_array($images) || empty($images)) {
                        continue;
                    }
                    $idx = 1;
                    foreach ($images as $img) {
                        $dl = self::downloadProductImage($baseUrl, $apiKey, $img);
                        if (!$dl['ok']) {
                            $skippedImages[] = [
                                'sku'   => $prod['sku'] ?? null,
                                'url'   => $img['url'] ?? null,
                                'error' => $dl['error'] ?? 'Unknown error',
                            ];
                            continue;
                        }
                        $parts = [sprintf('%02d', $idx)];
                        if (!empty($img['is_primary'])) {
                            $parts[] = 'primary';
                        }
                        if (!empty($img['color'])) {
                            $parts[] = self::safeSegment(strtolower((string)$img['color']), 'color');
                        }
                        $entryRel = 'images/' . $skuFolder . '/' . implode('_', $parts) . '.' . $dl['ext'];
                        $zip->addFromString($folderName . '/' . $entryRel, $dl['bytes']);
                        $localImageMap[$pid][] = $entryRel;
                        $downloadedImagesCount++;
                        $idx++;
                    }
                }
            }
        }

        // Build products.csv (only selected columns, skipping nested arrays handled cleanly)
        $csvHeaders = [];
        foreach ($selectedFields as $f) {
            if ($f === 'variants') {
                $csvHeaders[] = 'variant_count';
            } elseif ($f === 'reviews') {
                $csvHeaders[] = 'review_count';
            } elseif ($f === 'images') {
                $csvHeaders[] = 'image_urls';
                if ($includeImageFiles) {
                    $csvHeaders[] = 'local_image_files';
                }
            } else {
                $csvHeaders[] = $f;
            }
        }

        $csvRows = [];
        foreach ($products as $prod) {
            $pid = (int)($prod['id'] ?? 0);
            $row = [];
            foreach ($selectedFields as $f) {
                if ($f === 'variants') {
                    $row[] = is_array($prod['variants'] ?? null) ? count($prod['variants']) : 0;
                } elseif ($f === 'reviews') {
                    $row[] = is_array($prod['reviews'] ?? null) ? count($prod['reviews']) : 0;
                } elseif ($f === 'images') {
                    $urls = [];
                    if (is_array($prod['images'] ?? null)) {
                        foreach ($prod['images'] as $im) {
                            if (!empty($im['url'])) {
                                $urls[] = $im['url'];
                            }
                        }
                    }
                    $row[] = implode(' | ', $urls);
                    if ($includeImageFiles) {
                        $row[] = implode(' | ', $localImageMap[$pid] ?? []);
                    }
                } elseif ($f === 'sizes' || $f === 'colors') {
                    $val = $prod[$f] ?? [];
                    $row[] = is_array($val) ? implode(', ', $val) : (string)$val;
                } else {
                    $row[] = $prod[$f] ?? '';
                }
            }
            $csvRows[] = $row;
        }

        $productsCsv = self::buildCsvString($csvHeaders, $csvRows);

        // CSV-only export
        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $folderName . '.csv"');
            header('Content-Length: ' . strlen($productsCsv));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo $productsCsv;
            exit;
        }

        // Add files into ZIP archive
        $zip->addFromString($folderName . '/products.csv', $productsCsv);

        $jsonPayload = json_encode([
            'exported_at'     => gmdate('Y-m-d\TH:i:s\Z'),
            'source_url'      => $baseUrl,
            'source_timezone' => $options['timezone'] ?? 'Asia/Kolkata',
            'total_products'  => count($products),
            'products'        => $products,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $zip->addFromString($folderName . '/products.json', $jsonPayload);

        // Optional variants.csv
        if (in_array('variants', $selectedFields, true)) {
            $vRows = [];
            foreach ($products as $prod) {
                if (!is_array($prod['variants'] ?? null)) continue;
                foreach ($prod['variants'] as $v) {
                    $vRows[] = [
                        $prod['id'] ?? '',
                        $prod['sku'] ?? '',
                        $prod['name'] ?? '',
                        $v['id'] ?? '',
                        $v['sku'] ?? '',
                        $v['size'] ?? '',
                        $v['color'] ?? '',
                        $v['stock'] ?? 0,
                        $v['additional_price'] ?? 0,
                        $v['status'] ?? '',
                    ];
                }
            }
            if (!empty($vRows)) {
                $zip->addFromString(
                    $folderName . '/variants.csv',
                    self::buildCsvString(
                        ['product_id', 'product_sku', 'product_name', 'variant_id', 'variant_sku', 'size', 'color', 'stock', 'additional_price', 'status'],
                        $vRows
                    )
                );
            }
        }

        // Optional reviews.csv
        if (in_array('reviews', $selectedFields, true)) {
            $rRows = [];
            foreach ($products as $prod) {
                if (!is_array($prod['reviews'] ?? null)) continue;
                foreach ($prod['reviews'] as $r) {
                    $rRows[] = [
                        $prod['id'] ?? '',
                        $prod['sku'] ?? '',
                        $prod['name'] ?? '',
                        $r['rating'] ?? '',
                        $r['title'] ?? '',
                        $r['comment'] ?? '',
                        $r['created_at'] ?? '',
                    ];
                }
            }
            if (!empty($rRows)) {
                $zip->addFromString(
                    $folderName . '/reviews.csv',
                    self::buildCsvString(
                        ['product_id', 'product_sku', 'product_name', 'rating', 'title', 'comment', 'created_at'],
                        $rRows
                    )
                );
            }
        }

        // Manifest summary
        $manifest = [
            'exported_at_utc'          => gmdate('Y-m-d\TH:i:s\Z'),
            'source_url'               => $baseUrl,
            'source_timezone'          => $options['timezone'] ?? 'Asia/Kolkata',
            'format'                   => 'zip',
            'strip_html_descriptions'  => $stripHtml,
            'selected_fields'          => array_values($selectedFields),
            'filters_used'             => $options['filters'] ?? [],
            'total_products_exported'  => count($products),
            'images_requested'         => $includeImageFiles,
            'images_downloaded'        => $downloadedImagesCount,
            'images_skipped_count'     => count($skippedImages),
            'skipped_images'           => $skippedImages,
        ];
        $zip->addFromString($folderName . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $zip->close();

        $fileSize = filesize($tmpZipPath);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $folderName . '.zip"');
        header('Content-Length: ' . $fileSize);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: public');
        readfile($tmpZipPath);
        @unlink($tmpZipPath);
        exit;
    }
}
