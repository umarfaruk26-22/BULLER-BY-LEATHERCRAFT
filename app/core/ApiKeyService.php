<?php
namespace App\Core;

use PDO;

/**
 * Buller Leather - Universal Read-Only API Key Service & Metadata Catalog
 * Used by both Super Admin API Keys UI and stateless /api/v1/* endpoints.
 */
class ApiKeyService
{
    public const API_VERSION = '1.0.0';
    public const KEY_PREFIX_LABEL = 'bl_live_';

    /**
     * Available read-only permission scopes
     */
    public static function availableScopes(): array
    {
        return [
            'read:products' => [
                'label' => 'Products & Specs',
                'description' => 'Read product titles, SKUs, leather specs, dimensions, colors, sizes, descriptions, care notes, and flags.',
            ],
            'read:categories' => [
                'label' => 'Categories',
                'description' => 'Read category hierarchy, slugs, images, and product counts.',
            ],
            'read:pricing' => [
                'label' => 'Country Pricing & Stock',
                'description' => 'Read regional original/discount prices, discount dates, stock quantities, and availability.',
            ],
            'read:countries' => [
                'label' => 'Countries & Currencies',
                'description' => 'Read active market codes, currency symbols, tax rates, and exchange rates.',
            ],
            'read:images' => [
                'label' => 'Images',
                'description' => 'Read product gallery URLs, color tags, alt text, and stream image files.',
            ],
            'read:reviews' => [
                'label' => 'Approved Reviews',
                'description' => 'Read approved customer product reviews (rating, title, body, date).',
            ],
        ];
    }

    /**
     * Exportable Buller Leather fields catalog (single source of truth for projection & /meta)
     */
    public static function exportableFields(): array
    {
        return [
            ['key' => 'id',                     'label' => 'Product ID',            'group' => 'basic',       'default' => true],
            ['key' => 'sku',                    'label' => 'SKU',                   'group' => 'basic',       'default' => true],
            ['key' => 'title',                  'label' => 'Product Title',         'group' => 'basic',       'default' => true],
            ['key' => 'slug',                   'label' => 'URL Slug',              'group' => 'basic',       'default' => true],
            ['key' => 'category_id',            'label' => 'Category ID',           'group' => 'basic',       'default' => true],
            ['key' => 'category_name',          'label' => 'Category Name',         'group' => 'basic',       'default' => true],
            ['key' => 'category_slug',          'label' => 'Category Slug',         'group' => 'basic',       'default' => false],
            ['key' => 'status',                 'label' => 'Status',                'group' => 'basic',       'default' => true],
            ['key' => 'created_at',             'label' => 'Created Date',          'group' => 'basic',       'default' => true],
            ['key' => 'updated_at',             'label' => 'Updated Date',          'group' => 'basic',       'default' => true],
            ['key' => 'leather_type',           'label' => 'Leather Type',          'group' => 'specs',       'default' => true],
            ['key' => 'hardware_finish',        'label' => 'Hardware Finish',       'group' => 'specs',       'default' => true],
            ['key' => 'color',                  'label' => 'Colors',                'group' => 'specs',       'default' => true],
            ['key' => 'sizes',                  'label' => 'Sizes',                 'group' => 'specs',       'default' => true],
            ['key' => 'dimensions',             'label' => 'Dimensions / Cut',      'group' => 'specs',       'default' => true],
            ['key' => 'has_personalization',    'label' => 'Has Personalization',   'group' => 'specs',       'default' => false],
            ['key' => 'personalization_config', 'label' => 'Personalization Config','group' => 'specs',       'default' => false],
            ['key' => 'short_description',      'label' => 'Short Description',     'group' => 'description', 'default' => true],
            ['key' => 'detailed_description',   'label' => 'Detailed Description',  'group' => 'description', 'default' => true],
            ['key' => 'care_instructions',      'label' => 'Care Instructions',     'group' => 'description', 'default' => true],
            ['key' => 'pricing',                'label' => 'Country Pricing & Stock','group' => 'pricing',    'default' => true],
            ['key' => 'is_featured',            'label' => 'Featured Flag',         'group' => 'flags',       'default' => true],
            ['key' => 'is_bestseller',          'label' => 'Bestseller Flag',       'group' => 'flags',       'default' => true],
            ['key' => 'is_new_arrival',         'label' => 'New Arrival Flag',      'group' => 'flags',       'default' => true],
            ['key' => 'images',                 'label' => 'Product Images',        'group' => 'media',       'default' => true],
            ['key' => 'reviews',                'label' => 'Approved Reviews',      'group' => 'extras',      'default' => false],
        ];
    }

    /**
     * Ensure api_keys & api_logs tables exist (idempotent auto-migration)
     */
    public static function ensureTables(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `api_keys` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(120) NOT NULL,
                `key_prefix` VARCHAR(24) NOT NULL,
                `key_hash` CHAR(64) NOT NULL UNIQUE,
                `scopes` JSON NOT NULL,
                `allowed_countries` VARCHAR(255) DEFAULT NULL,
                `allowed_ips` VARCHAR(500) DEFAULT NULL,
                `status` ENUM('active', 'revoked') NOT NULL DEFAULT 'active',
                `expires_at` DATETIME DEFAULT NULL,
                `last_used_at` DATETIME DEFAULT NULL,
                `last_used_ip` VARCHAR(45) DEFAULT NULL,
                `total_requests` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_by` INT DEFAULT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_api_keys_status` (`status`),
                INDEX `idx_api_keys_prefix` (`key_prefix`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `api_logs` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `api_key_id` INT DEFAULT NULL,
                `endpoint` VARCHAR(100) NOT NULL,
                `method` VARCHAR(10) NOT NULL DEFAULT 'GET',
                `filters_json` TEXT DEFAULT NULL,
                `records_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 200,
                `ip_address` VARCHAR(45) DEFAULT NULL,
                `user_agent` VARCHAR(255) DEFAULT NULL,
                `duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_api_logs_key_time` (`api_key_id`, `created_at`),
                INDEX `idx_api_logs_created` (`created_at`),
                CONSTRAINT `fk_bl_api_logs_key` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys`(`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Generate a cryptographically secure raw key, display prefix, and SHA-256 hash
     */
    public static function generateKeyPair(): array
    {
        $rawKey = self::KEY_PREFIX_LABEL . bin2hex(random_bytes(32));
        return [
            'raw_key' => $rawKey,
            'prefix'  => substr($rawKey, 0, 14),
            'hash'    => hash('sha256', $rawKey),
        ];
    }

    /**
     * Defensive check: does `products.sizes` column exist in this DB?
     */
    public static function hasSizesColumn(PDO $pdo): bool
    {
        static $hasSizes = null;
        if ($hasSizes !== null) {
            return $hasSizes;
        }
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM `products` LIKE 'sizes'");
            $hasSizes = (bool)$stmt->fetch();
        } catch (\Throwable $e) {
            $hasSizes = false;
        }
        return $hasSizes;
    }

    public static function parseCsvParam(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }
        $parts = array_map('trim', explode(',', $value));
        $parts = array_filter($parts, static fn($v) => $v !== '');
        return array_values(array_unique($parts));
    }

    public static function htmlToPlainText(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }
        $text = preg_replace('/<\s*br\s*\/?>/i', "\n", $html);
        $text = preg_replace('/<\s*\/p\s*>/i', "\n\n", $text);
        $text = preg_replace('/<\s*li\s*>/i', '• ', $text);
        $text = preg_replace('/<\s*\/li\s*>/i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        return trim($text);
    }
}
