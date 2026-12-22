<?php
/**
 * Global helper functions for Buller Leather
 */

if (!function_exists('asset')) {
    function asset(string $path): string {
        return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string {
        return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('e')) {
    function e(?string $string): string {
        return htmlspecialchars((string)$string, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): void {
        header("Location: " . url($path));
        exit;
    }
}

if (!function_exists('flash')) {
    function flash(string $key, ?string $message = null) {
        if ($message !== null) {
            $_SESSION['flash'][$key] = $message;
            return null;
        }

        if (isset($_SESSION['flash'][$key])) {
            $msg = $_SESSION['flash'][$key];
            unset($_SESSION['flash'][$key]);
            return $msg;
        }

        return null;
    }
}

if (!function_exists('has_flash')) {
    function has_flash(string $key): bool {
        return isset($_SESSION['flash'][$key]);
    }
}

if (!function_exists('json_response')) {
    function json_response(array $data, int $statusCode = 200): void {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }
}

if (!function_exists('country_flag')) {
    function country_flag(?string $code, string $name = '', int $width = 24, string $class = ''): string {
        $cleanCode = strtolower(trim((string)$code));
        if (empty($cleanCode)) {
            return '';
        }
        
        $localPath = 'assets/images/flags/' . $cleanCode . '.png';
        $fullFsPath = dirname(__DIR__, 2) . '/' . $localPath;
        
        if (file_exists($fullFsPath)) {
            $src = asset($localPath);
        } else {
            $src = "https://flagcdn.com/w40/{$cleanCode}.png";
        }
        
        $height = round($width * 0.75);
        $escapedName = htmlspecialchars($name ?: strtoupper($cleanCode), ENT_QUOTES, 'UTF-8');
        return '<img src="' . $src . '" alt="' . $escapedName . '" width="' . $width . '" height="' . $height . '" class="rounded-1 align-middle ' . $class . '" style="object-fit: cover; border: 1px solid rgba(0,0,0,0.18); display: inline-block; vertical-align: middle;">';
    }
}

if (!function_exists('slugify')) {
    function slugify(string $text): string {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text) ?: $text;
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text);
        $text = strtolower($text);
        return empty($text) ? 'item-' . time() : $text;
    }
}

if (!function_exists('upload_image_file_with_error')) {
    /**
     * Validate and move a single uploaded image file, returning ['path' => ?string, 'error' => ?string].
     */
    function upload_image_file_with_error(array $file, string $subfolder = 'products'): array {
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        $origName = $file['name'] ?? 'image';
        if ($err === UPLOAD_ERR_NO_FILE) {
            return ['path' => null, 'error' => null];
        }
        if ($err !== UPLOAD_ERR_OK) {
            $errMsg = match ($err) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "'{$origName}' exceeds maximum allowed upload size.",
                UPLOAD_ERR_PARTIAL => "'{$origName}' was only partially uploaded. Please try again.",
                default => "Failed to upload '{$origName}' (code {$err})."
            };
            return ['path' => null, 'error' => $errMsg];
        }
        if (empty($file['tmp_name']) || !file_exists($file['tmp_name'])) {
            return ['path' => null, 'error' => "Temporary upload file missing for '{$origName}'."];
        }
        if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            return ['path' => null, 'error' => "'{$origName}' exceeds maximum 5 MB file size limit."];
        }

        $allowed = [
            'image/jpeg'  => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png'   => 'png',
            'image/x-png' => 'png',
            'image/webp'  => 'webp',
            'image/gif'   => 'gif',
            'image/avif'  => 'avif'
        ];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!isset($allowed[$mime])) {
            return ['path' => null, 'error' => "'{$origName}' has unsupported format ({$mime}). Use JPG, PNG, WEBP, GIF, or AVIF."];
        }
        if ($mime !== 'image/avif' && @getimagesize($file['tmp_name']) === false) {
            return ['path' => null, 'error' => "'{$origName}' failed image integrity verification."];
        }

        $ext = $allowed[$mime];
        $filename = uniqid('img_', true) . '.' . $ext;
        $targetDir = dirname(__DIR__, 2) . '/assets/images/' . trim($subfolder, '/');

        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $targetPath = $targetDir . '/' . $filename;
        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            return ['path' => 'assets/images/' . trim($subfolder, '/') . '/' . $filename, 'error' => null];
        }

        return ['path' => null, 'error' => "Could not save '{$origName}' to server storage."];
    }
}

if (!function_exists('upload_image_file')) {
    function upload_image_file(array $file, string $subfolder = 'products'): ?string {
        $res = upload_image_file_with_error($file, $subfolder);
        return $res['path'];
    }
}

if (!function_exists('upload_multiple_images_detailed')) {
    /**
     * Upload a multi-file input array and return ['uploaded' => [idx => path], 'errors' => [...]].
     */
    function upload_multiple_images_detailed(string $inputKey, string $subfolder = 'products'): array {
        $uploaded = [];
        $errors = [];
        if (!isset($_FILES[$inputKey]['name']) || !is_array($_FILES[$inputKey]['name'])) {
            return ['uploaded' => $uploaded, 'errors' => $errors];
        }
        foreach ($_FILES[$inputKey]['name'] as $i => $name) {
            if ($name === '' || $name === null) {
                continue;
            }
            $singleFile = [
                'name'     => $name,
                'type'     => $_FILES[$inputKey]['type'][$i] ?? '',
                'tmp_name' => $_FILES[$inputKey]['tmp_name'][$i] ?? '',
                'error'    => $_FILES[$inputKey]['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $_FILES[$inputKey]['size'][$i] ?? 0,
            ];
            $res = upload_image_file_with_error($singleFile, $subfolder);
            if ($res['path']) {
                $uploaded[$i] = $res['path'];
            } elseif ($res['error']) {
                $errors[] = $res['error'];
            }
        }
        return ['uploaded' => $uploaded, 'errors' => $errors];
    }
}

if (!function_exists('upload_multiple_images')) {
    function upload_multiple_images(string $inputKey, string $subfolder = 'products'): array {
        $res = upload_multiple_images_detailed($inputKey, $subfolder);
        return $res['uploaded'];
    }
}

if (!function_exists('upload_nested_color_images')) {
    /**
     * Supports both nested color_photos[rowIdx][fileIdx] and flat color_photos[rowIdx] uploads.
     * Returns ['by_row' => [rowIdx => [path, ...]], 'errors' => [...]].
     */
    function upload_nested_color_images(string $inputKey, string $subfolder = 'products'): array {
        $byRow = [];
        $errors = [];
        if (!isset($_FILES[$inputKey]['name']) || !is_array($_FILES[$inputKey]['name'])) {
            return ['by_row' => $byRow, 'errors' => $errors];
        }
        foreach ($_FILES[$inputKey]['name'] as $rowIdx => $namesOrName) {
            if (is_array($namesOrName)) {
                foreach ($namesOrName as $fileIdx => $fName) {
                    if ($fName === '' || $fName === null) continue;
                    $singleFile = [
                        'name'     => $fName,
                        'type'     => $_FILES[$inputKey]['type'][$rowIdx][$fileIdx] ?? '',
                        'tmp_name' => $_FILES[$inputKey]['tmp_name'][$rowIdx][$fileIdx] ?? '',
                        'error'    => $_FILES[$inputKey]['error'][$rowIdx][$fileIdx] ?? UPLOAD_ERR_NO_FILE,
                        'size'     => $_FILES[$inputKey]['size'][$rowIdx][$fileIdx] ?? 0,
                    ];
                    $res = upload_image_file_with_error($singleFile, $subfolder);
                    if ($res['path']) {
                        $byRow[$rowIdx][] = $res['path'];
                    } elseif ($res['error']) {
                        $errors[] = $res['error'];
                    }
                }
            } else {
                if ($namesOrName === '' || $namesOrName === null) continue;
                $singleFile = [
                    'name'     => $namesOrName,
                    'type'     => $_FILES[$inputKey]['type'][$rowIdx] ?? '',
                    'tmp_name' => $_FILES[$inputKey]['tmp_name'][$rowIdx] ?? '',
                    'error'    => $_FILES[$inputKey]['error'][$rowIdx] ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $_FILES[$inputKey]['size'][$rowIdx] ?? 0,
                ];
                $res = upload_image_file_with_error($singleFile, $subfolder);
                if ($res['path']) {
                    $byRow[$rowIdx][] = $res['path'];
                } elseif ($res['error']) {
                    $errors[] = $res['error'];
                }
            }
        }
        return ['by_row' => $byRow, 'errors' => $errors];
    }
}

if (!function_exists('get_swatch_color')) {
    function get_swatch_color(string $c): string {
        $lc = strtolower(trim($c));
        if (preg_match('/#([a-f0-9]{3}|[a-f0-9]{6})\b/i', $lc, $m)) {
            return '#' . $m[1];
        }
        if (str_contains($lc, 'black') || str_contains($lc, 'raven') || str_contains($lc, 'obsidian') || str_contains($lc, 'noir') || str_contains($lc, 'dark')) return '#181818';
        if (str_contains($lc, 'cognac') || str_contains($lc, 'tan') || str_contains($lc, 'caramel') || str_contains($lc, 'camel')) return '#9a532e';
        if (str_contains($lc, 'espresso') || str_contains($lc, 'chocolate')) return '#2e1c14';
        if (str_contains($lc, 'chestnut') || str_contains($lc, 'cedar') || str_contains($lc, 'wood') || str_contains($lc, 'brown')) return '#5c3a21';
        if (str_contains($lc, 'oxblood') || str_contains($lc, 'burgundy') || str_contains($lc, 'wine') || str_contains($lc, 'maroon') || str_contains($lc, 'bordeaux') || str_contains($lc, 'mahogany')) return '#4c1e1a';
        if (str_contains($lc, 'navy') || str_contains($lc, 'blue') || str_contains($lc, 'indigo') || str_contains($lc, 'sapphire')) return '#1c2833';
        if (str_contains($lc, 'olive') || str_contains($lc, 'green') || str_contains($lc, 'forest') || str_contains($lc, 'sage') || str_contains($lc, 'moss') || str_contains($lc, 'army')) return '#3d493a';
        if (str_contains($lc, 'grey') || str_contains($lc, 'gray') || str_contains($lc, 'slate') || str_contains($lc, 'charcoal') || str_contains($lc, 'graphite') || str_contains($lc, 'ash') || str_contains($lc, 'smoke')) return '#4f4f4f';
        if (str_contains($lc, 'sand') || str_contains($lc, 'beige') || str_contains($lc, 'cream') || str_contains($lc, 'ivory') || str_contains($lc, 'nude') || str_contains($lc, 'taupe') || str_contains($lc, 'khaki') || str_contains($lc, 'desert')) return '#d4b895';
        if (str_contains($lc, 'red') || str_contains($lc, 'ruby') || str_contains($lc, 'crimson') || str_contains($lc, 'scarlet')) return '#8b1e1a';
        if (str_contains($lc, 'gold') || str_contains($lc, 'yellow') || str_contains($lc, 'mustard') || str_contains($lc, 'honey')) return '#c5a059';
        if (str_contains($lc, 'orange') || str_contains($lc, 'rust') || str_contains($lc, 'copper') || str_contains($lc, 'amber')) return '#b85d19';
        if (str_contains($lc, 'white') || str_contains($lc, 'pearl') || str_contains($lc, 'snow') || str_contains($lc, 'chalk')) return '#f5f5f5';
        if (str_contains($lc, 'purple') || str_contains($lc, 'violet') || str_contains($lc, 'plum')) return '#4a235a';
        if (str_contains($lc, 'pink') || str_contains($lc, 'rose') || str_contains($lc, 'blush')) return '#c0392b';
        if (str_contains($lc, 'teal') || str_contains($lc, 'cyan') || str_contains($lc, 'turquoise')) return '#117864';
        return '#5c3a21';
    }
}

if (!function_exists('get_system_setting')) {
    function get_system_setting(string $key, ?string $default = null): ?string {
        static $cachedSettings = null;
        if ($cachedSettings === null) {
            try {
                $db = \App\Core\Database::getConnection();
                $stmt = $db->query("SELECT setting_key, setting_value FROM system_settings");
                $cachedSettings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
            } catch (\Throwable $t) {
                $cachedSettings = [];
            }
        }
        return $cachedSettings[$key] ?? $default;
    }
}

if (!function_exists('get_social_links')) {
    function get_social_links(): array {
        $standard = [
            'social_instagram' => ['title' => 'Instagram', 'icon' => 'bi bi-instagram', 'default' => 'https://instagram.com/bullerleather'],
            'social_facebook'  => ['title' => 'Facebook',  'icon' => 'bi bi-facebook',  'default' => 'https://facebook.com/bullerleather'],
            'social_youtube'   => ['title' => 'YouTube',   'icon' => 'bi bi-youtube',   'default' => ''],
            'social_twitter'   => ['title' => 'X (Twitter)', 'icon' => 'bi bi-twitter-x', 'default' => ''],
            'social_pinterest' => ['title' => 'Pinterest', 'icon' => 'bi bi-pinterest', 'default' => 'https://pinterest.com/bullerleather'],
            'social_tiktok'    => ['title' => 'TikTok',    'icon' => 'bi bi-tiktok',    'default' => ''],
            'social_linkedin'  => ['title' => 'LinkedIn',  'icon' => 'bi bi-linkedin',  'default' => ''],
            'social_whatsapp'  => ['title' => 'WhatsApp',  'icon' => 'bi bi-whatsapp',  'default' => ''],
        ];

        $links = [];
        foreach ($standard as $key => $meta) {
            $url = trim(get_system_setting($key, $meta['default']) ?? '');
            if (!empty($url) && $url !== '#') {
                $links[] = [
                    'title' => $meta['title'],
                    'icon'  => $meta['icon'],
                    'url'   => $url,
                    'type'  => 'standard'
                ];
            }
        }

        // Custom channels saved as JSON in system_settings
        $customJson = get_system_setting('custom_social_channels', '[]');
        $customArr = json_decode($customJson ?: '[]', true);
        if (is_array($customArr)) {
            foreach ($customArr as $item) {
                $url = trim($item['url'] ?? '');
                $title = trim($item['title'] ?? 'Social Link');
                $rawIcon = trim($item['icon'] ?? 'bi-link-45deg');
                $icon = str_starts_with($rawIcon, 'bi ') ? $rawIcon : ('bi ' . $rawIcon);
                if (!empty($url) && $url !== '#') {
                    $links[] = [
                        'title' => $title,
                        'icon'  => $icon,
                        'url'   => $url,
                        'type'  => 'custom'
                    ];
                }
            }
        }

        return $links;
    }
}

if (!function_exists('category_icon')) {
    /**
     * Resolve a matching Bootstrap Icons v1.11.3 class for a product category.
     */
    function category_icon(string $slug, string $name = ''): string {
        $exactMap = [
            'leather-trolley-bags' => 'bi-suitcase-lg',
            'pouches'              => 'bi-bag',
            'leather-accesories'   => 'bi-gem',
            'leather-accessories'  => 'bi-gem',
            'leather-handbags'     => 'bi-handbag',
            'bagpack'              => 'bi-backpack2',
            'backpack'             => 'bi-backpack2',
            'backpacks'            => 'bi-backpack2',
            'duffel-bags'          => 'bi-duffle',
            'clutches'             => 'bi-bag-heart',
            'leather-jackets'      => 'bi-tag',
            'bags-briefcases'      => 'bi-briefcase',
            'wallets-accessories'  => 'bi-wallet2',
            'handcrafted-belts'    => 'bi-link-45deg',
            'travel-accessories'   => 'bi-compass',
            'footwear-boots'       => 'bi-award',
        ];

        $normSlug = strtolower(trim($slug));
        if (isset($exactMap[$normSlug])) {
            return $exactMap[$normSlug];
        }

        // Smart keyword matching for any newly added categories
        $haystack = strtolower($normSlug . ' ' . $name);
        $rules = [
            ['keywords' => ['trolley', 'suitcase', 'luggage', 'carry-on'], 'icon' => 'bi-suitcase-lg'],
            ['keywords' => ['duffel', 'duffle', 'weekender'],              'icon' => 'bi-duffle'],
            ['keywords' => ['backpack', 'bagpack', 'rucksack'],            'icon' => 'bi-backpack2'],
            ['keywords' => ['handbag', 'tote', 'satchel', 'shoulder bag'], 'icon' => 'bi-handbag'],
            ['keywords' => ['clutch', 'purse'],                            'icon' => 'bi-bag-heart'],
            ['keywords' => ['pouch', 'kit', 'organizer'],                  'icon' => 'bi-bag'],
            ['keywords' => ['briefcase', 'laptop', 'sling', 'messenger'],  'icon' => 'bi-briefcase'],
            ['keywords' => ['wallet', 'card', 'folio'],                    'icon' => 'bi-wallet2'],
            ['keywords' => ['jacket', 'coat', 'bomber', 'biker', 'vest'],  'icon' => 'bi-tag'],
            ['keywords' => ['belt', 'strap'],                              'icon' => 'bi-link-45deg'],
            ['keywords' => ['watch'],                                      'icon' => 'bi-watch'],
            ['keywords' => ['travel', 'desk', 'passport'],                 'icon' => 'bi-compass'],
            ['keywords' => ['accessor', 'accesor', 'gift', 'key'],         'icon' => 'bi-gem'],
            ['keywords' => ['boot', 'shoe', 'footwear', 'loafer'],         'icon' => 'bi-award'],
        ];

        foreach ($rules as $rule) {
            foreach ($rule['keywords'] as $kw) {
                if (str_contains($haystack, $kw)) {
                    return $rule['icon'];
                }
            }
        }

        return 'bi-bag-check';
    }
}
