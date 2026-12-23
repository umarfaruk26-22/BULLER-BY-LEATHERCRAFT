<?php
/**
 * BULLER LEATHER — MASTER FRONT CONTROLLER & ROUTER
 */

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/app/config/config.php';
require_once __DIR__ . '/app/core/Helpers.php';

use App\Core\Database;
use App\Core\Auth;
use App\Core\MarketContext;
use App\Core\Cart;
use App\Core\Wishlist;
use App\Core\AuditLogger;
use App\Core\GlaimAgainClient;

// Initialize market context
$activeCountry = MarketContext::init();
$db = Database::getConnection();

// Determine current route
$route = $_GET['route'] ?? '';
$route = trim($route, '/');
if (empty($route)) {
    $route = 'home';
}
if (str_starts_with($route, 'product/')) {
    $_GET['slug'] = substr($route, strlen('product/'));
    $route = 'product';
}

// Inform Auth of current route context for isolated multi-role sessions
Auth::setRoute($route);

// Prevent browser/proxy/BFcache caching on admin & superadmin pages
if ($route === 'admin' || str_starts_with($route, 'admin/') || $route === 'superadmin' || str_starts_with($route, 'superadmin/')) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
}

// Global Category Helper
$catStmt = $db->query("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order ASC");
$categories = $catStmt->fetchAll();

// =========================================================================
// ROUTE HANDLING
// =========================================================================

switch ($route) {
    // ---------------------------------------------------------------------
    // 1. STOREFRONT: HOMEPAGE
    // ---------------------------------------------------------------------
    case 'home':
        $countryId = (int)$activeCountry['id'];

        // Featured Products
        $featStmt = $db->prepare("SELECT p.*, pcp.original_price, pcp.discount_price, pcp.discount_start_date, pcp.discount_end_date, pcp.stock_quantity 
                                  FROM products p 
                                  JOIN product_country_pricing pcp ON p.id = pcp.product_id 
                                  WHERE pcp.country_id = ? AND pcp.is_available = 1 AND p.is_featured = 1 AND p.status = 'published' 
                                  ORDER BY p.id ASC LIMIT 4");
        $featStmt->execute([$countryId]);
        $featuredProducts = $featStmt->fetchAll();

        // Bestseller Products
        $bestStmt = $db->prepare("SELECT p.*, pcp.original_price, pcp.discount_price, pcp.discount_start_date, pcp.discount_end_date, pcp.stock_quantity 
                                  FROM products p 
                                  JOIN product_country_pricing pcp ON p.id = pcp.product_id 
                                  WHERE pcp.country_id = ? AND pcp.is_available = 1 AND p.is_bestseller = 1 AND p.status = 'published' 
                                  ORDER BY p.id DESC LIMIT 8");
        $bestStmt->execute([$countryId]);
        $bestsellerProducts = $bestStmt->fetchAll();

        // Customer Reviews (100% database-driven, synced with Admin Panel)
        $revStmt = $db->query("SELECT pr.*, 
                                      COALESCE(NULLIF(pr.reviewer_name, ''), u.full_name) as user_name, 
                                      COALESCE(NULLIF(pr.reviewer_location, ''), c.name) as country_name 
                               FROM product_reviews pr 
                               JOIN users u ON pr.user_id = u.id 
                               JOIN countries c ON pr.country_id = c.id 
                               WHERE pr.status = 'approved' ORDER BY pr.id DESC LIMIT 20");
        $reviews = $revStmt->fetchAll();

        require __DIR__ . '/app/views/storefront/home.php';
        break;

    // ---------------------------------------------------------------------
    // 2. STOREFRONT: SHOP / CATALOG
    // ---------------------------------------------------------------------
    case 'shop':
    case 'sale':
        $countryId = (int)$activeCountry['id'];
        $categorySlug = $_GET['category'] ?? null;
        $filter = $_GET['filter'] ?? (($route === 'sale') ? 'sale' : null);
        $search = $_GET['q'] ?? null;
        $sort = $_GET['sort'] ?? 'newest';

        $sql = "SELECT p.*, c.name as category_name, c.slug as category_slug,
                       pcp.original_price, pcp.discount_price, pcp.discount_start_date, pcp.discount_end_date, pcp.stock_quantity
                FROM products p
                JOIN categories c ON p.category_id = c.id
                JOIN product_country_pricing pcp ON p.id = pcp.product_id
                WHERE pcp.country_id = ? AND pcp.is_available = 1 AND p.status = 'published'";

        $params = [$countryId];

        if ($categorySlug) {
            $sql .= " AND c.slug = ?";
            $params[] = $categorySlug;

            $catInfoStmt = $db->prepare("SELECT * FROM categories WHERE slug = ? LIMIT 1");
            $catInfoStmt->execute([$categorySlug]);
            $activeCategory = $catInfoStmt->fetch();
        }

        if ($filter === 'sale') {
            $sql .= " AND pcp.discount_price IS NOT NULL AND pcp.discount_price < pcp.original_price";
        } elseif ($filter === 'bestseller') {
            $sql .= " AND p.is_bestseller = 1";
        } elseif ($filter === 'new') {
            $sql .= " AND p.is_new_arrival = 1";
        }

        if ($search) {
            $sql .= " AND (p.title LIKE ? OR p.short_description LIKE ? OR p.leather_type LIKE ? OR p.sku LIKE ?)";
            $searchTerm = "%$search%";
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
        }

        // Sorting
        if ($sort === 'price_asc') {
            $sql .= " ORDER BY COALESCE(pcp.discount_price, pcp.original_price) ASC";
        } elseif ($sort === 'price_desc') {
            $sql .= " ORDER BY COALESCE(pcp.discount_price, pcp.original_price) DESC";
        } elseif ($sort === 'featured') {
            $sql .= " ORDER BY p.is_featured DESC, p.id DESC";
        } else {
            $sql .= " ORDER BY p.id DESC";
        }

        $prodStmt = $db->prepare($sql);
        $prodStmt->execute($params);
        $products = $prodStmt->fetchAll();

        require __DIR__ . '/app/views/storefront/shop.php';
        break;

    // ---------------------------------------------------------------------
    // 3. STOREFRONT: PRODUCT DETAIL & TESTIMONIAL SUBMISSION
    // ---------------------------------------------------------------------
    case 'product':
        $slug = $_GET['slug'] ?? '';
        $countryId = (int)$activeCountry['id'];

        $stmt = $db->prepare("SELECT p.*, c.name as category_name, c.slug as category_slug,
                                     pcp.original_price, pcp.discount_price, pcp.discount_start_date, pcp.discount_end_date, 
                                     pcp.stock_quantity, pcp.low_stock_threshold, pcp.is_available
                              FROM products p
                              JOIN categories c ON p.category_id = c.id
                              JOIN product_country_pricing pcp ON p.id = pcp.product_id
                              WHERE p.slug = ? AND pcp.country_id = ? AND p.status = 'published' LIMIT 1");
        $stmt->execute([$slug, $countryId]);
        $product = $stmt->fetch();

        if (!$product) {
            http_response_code(404);
            require __DIR__ . '/app/views/errors/404.php';
            exit;
        }

        // Multi-angle Gallery Images
        $imgStmt = $db->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC");
        $imgStmt->execute([$product['id']]);
        $galleryImages = $imgStmt->fetchAll();

        // Fallback if gallery empty
        if (empty($galleryImages)) {
            $galleryImages = [
                ['image_url' => $product['primary_image'], 'alt_text' => $product['title'] . ' Primary View', 'sort_order' => 1]
            ];
        }

        // Approved Reviews for this product
        $revStmt = $db->prepare("SELECT pr.*, 
                                        COALESCE(NULLIF(pr.reviewer_name, ''), u.full_name) as user_name, 
                                        COALESCE(NULLIF(pr.reviewer_location, ''), c.name) as country_name, 
                                        c.code as country_code 
                                 FROM product_reviews pr 
                                 JOIN users u ON pr.user_id = u.id 
                                 JOIN countries c ON pr.country_id = c.id 
                                 WHERE pr.product_id = ? AND pr.status = 'approved' ORDER BY pr.id DESC");
        $revStmt->execute([$product['id']]);
        $reviews = $revStmt->fetchAll();

        $avgRating = !empty($reviews) ? round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) : 5.0;

        // Related Curations in Active Market
        $relStmt = $db->prepare("SELECT p.*, c.name as category_name,
                                        pcp.original_price, pcp.discount_price, pcp.discount_start_date, pcp.discount_end_date, pcp.stock_quantity 
                                 FROM products p 
                                 JOIN categories c ON p.category_id = c.id
                                 JOIN product_country_pricing pcp ON p.id = pcp.product_id 
                                 WHERE pcp.country_id = ? AND pcp.is_available = 1 AND p.status = 'published' AND p.id != ? 
                                 ORDER BY (p.category_id = ?) DESC, p.is_bestseller DESC, p.id ASC LIMIT 4");
        $relStmt->execute([$countryId, $product['id'], $product['category_id']]);
        $relatedProducts = $relStmt->fetchAll();

        require __DIR__ . '/app/views/storefront/product.php';
        break;

    case 'product/review/submit':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                die("CSRF Security Token Verification Failed.");
            }

            $productId = (int)($_POST['product_id'] ?? 0);
            $slug = trim($_POST['product_slug'] ?? '');
            $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
            $title = trim($_POST['review_title'] ?? 'Exceptional Masterpiece');
            $body = trim($_POST['review_body'] ?? '');
            $authorName = trim($_POST['patron_name'] ?? '');
            $countryId = (int)$activeCountry['id'];

            if ($productId <= 0 || empty($body)) {
                flash('review_error', 'Please provide your honest impressions and rating.');
                redirect('product?slug=' . urlencode($slug));
            }

            $userId = Auth::id();
            if (!$userId) {
                $email = trim($_POST['patron_email'] ?? 'patron@bullerleather.com');
                $chk = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $chk->execute([$email]);
                $existingUser = $chk->fetch();
                if ($existingUser) {
                    $userId = (int)$existingUser['id'];
                } else {
                    $insU = $db->prepare("INSERT INTO users (full_name, email, password_hash, role, default_country_id, status) VALUES (?, ?, ?, 'customer', ?, 'active')");
                    $insU->execute([$authorName ?: 'Verified Buyer', $email, password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT), $countryId]);
                    $userId = (int)$db->lastInsertId();
                }
            }

            $insRev = $db->prepare("INSERT INTO product_reviews (product_id, user_id, country_id, rating, review_title, review_body, status) VALUES (?, ?, ?, ?, ?, ?, 'approved')");
            $insRev->execute([$productId, $userId, $countryId, $rating, $title, $body]);
            $newRevId = (int)$db->lastInsertId();

            AuditLogger::log($userId, 'submit_review', 'product_reviews', $newRevId, ['product_id' => $productId, 'rating' => $rating]);
            flash('review_success', 'Thank you! Your product review has been submitted successfully.');
            redirect('product?slug=' . urlencode($slug) . '#reviewsTab');
        }
        break;

    // ---------------------------------------------------------------------
    // 4. STOREFRONT: CART & CHECKOUT
    // ---------------------------------------------------------------------
    case 'cart':
        require __DIR__ . '/app/views/storefront/cart.php';
        break;

    case 'checkout':
        require __DIR__ . '/app/views/storefront/checkout.php';
        break;

    case 'coupon/apply':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                flash('coupon_error', 'Invalid security token. Please refresh and try again.');
                redirect('checkout');
            }
            $code = strtoupper(trim($_POST['coupon_code'] ?? ''));
            $countryId = (int)$activeCountry['id'];

            $cpnStmt = $db->prepare("SELECT * FROM coupons 
                                     WHERE code = ? AND status = 'active' 
                                       AND (country_id IS NULL OR country_id = ?) 
                                       AND (valid_from IS NULL OR valid_from <= CURDATE()) 
                                       AND (valid_until IS NULL OR valid_until >= CURDATE()) 
                                       AND (usage_limit = 0 OR times_used < usage_limit) 
                                     LIMIT 1");
            $cpnStmt->execute([$code, $countryId]);
            $coupon = $cpnStmt->fetch();

            if ($coupon) {
                $summaryCheck = Cart::getSummary();
                if ($summaryCheck['subtotal'] < (float)$coupon['min_spend']) {
                    unset($_SESSION['applied_coupon']);
                    flash('coupon_error', "Minimum spend of " . MarketContext::formatPrice((float)$coupon['min_spend']) . " is required for code '" . e($code) . "'.");
                    redirect('checkout');
                }
                if (Auth::isLoggedIn() && Auth::id()) {
                    $uUsed = $db->prepare("SELECT id FROM coupon_usages WHERE coupon_id = ? AND (user_id = ? OR customer_email = ?) LIMIT 1");
                    $uUsed->execute([(int)$coupon['id'], Auth::id(), strtolower(Auth::user()['email'] ?? '')]);
                    if ($uUsed->fetch()) {
                        unset($_SESSION['applied_coupon']);
                        flash('coupon_error', "Coupon code '" . e($code) . "' has already been redeemed on your account.");
                        redirect('checkout');
                    }
                }
                $_SESSION['applied_coupon'] = $coupon;
                flash('coupon_success', "Coupon code '" . e($code) . "' applied successfully!");
            } else {
                unset($_SESSION['applied_coupon']);
                flash('coupon_error', "The coupon code '" . e($code) . "' is invalid, expired, or has reached its redemption limit.");
            }
            redirect('checkout');
        }
        break;

    case 'order/process':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                flash('checkout_error', 'Session security token expired. Please submit your order again.');
                redirect('checkout');
            }

            $summary = Cart::getSummary();
            if (empty($summary['items'])) {
                redirect('shop');
            }

            $countryId = (int)$activeCountry['id'];
            $orderNumber = 'BL-' . $activeCountry['code'] . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $customerName = trim($_POST['customer_name'] ?? '');
            $customerEmail = strtolower(trim($_POST['customer_email'] ?? ''));
            $customerPhone = trim($_POST['customer_phone'] ?? '');
            $paymentMethod = $_POST['payment_method'] ?? 'stripe';

            if (empty($customerName) || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
                flash('checkout_error', 'Please enter a valid full name and email address.');
                redirect('checkout');
            }
            if (!in_array($paymentMethod, ['razorpay', 'stripe', 'cod'], true)) {
                flash('checkout_error', 'Invalid payment method selected.');
                redirect('checkout');
            }

            $shippingAddress = [
                'recipient' => $customerName,
                'phone' => $customerPhone,
                'street_1' => trim($_POST['street_address_1'] ?? ''),
                'street_2' => trim($_POST['street_address_2'] ?? ''),
                'city' => trim($_POST['city'] ?? ''),
                'state' => trim($_POST['state'] ?? ''),
                'postal_code' => trim($_POST['postal_code'] ?? ''),
                'country' => $activeCountry['name'],
                'country_code' => $activeCountry['code']
            ];

            $customerId = Auth::id();
            $carrier = ($activeCountry['code'] === 'IN') ? 'Blue Dart Express' : 'DHL Express Worldwide';

            try {
                $db->beginTransaction();

                // 1. Lock and recompute authoritative pricing & stock inside transaction
                $lockPcp = $db->prepare("SELECT p.id, p.title, p.sku, p.primary_image, pcp.original_price, pcp.discount_price, pcp.discount_start_date, pcp.discount_end_date, pcp.stock_quantity, pcp.is_available
                                         FROM products p
                                         JOIN product_country_pricing pcp ON p.id = pcp.product_id
                                         WHERE p.id = ? AND pcp.country_id = ? AND p.status = 'published' FOR UPDATE");
                $decStmt = $db->prepare("UPDATE product_country_pricing SET stock_quantity = stock_quantity - ? WHERE product_id = ? AND country_id = ? AND stock_quantity >= ?");

                $verifiedItems = [];
                $subtotal = 0.0;
                foreach ($summary['items'] as $it) {
                    $qty = (int)$it['quantity'];
                    if ($qty < 1 || $qty > 100) {
                        throw new \RuntimeException('Invalid item quantity.');
                    }
                    $lockPcp->execute([(int)$it['product_id'], $countryId]);
                    $row = $lockPcp->fetch();
                    if (!$row || !$row['is_available'] || (int)$row['stock_quantity'] < $qty) {
                        throw new \RuntimeException("Insufficient stock for '" . ($it['title'] ?? 'selected item') . "'.");
                    }
                    $eval = MarketContext::evaluatePricing(
                        (float)$row['original_price'],
                        $row['discount_price'] ? (float)$row['discount_price'] : null,
                        $row['discount_start_date'],
                        $row['discount_end_date']
                    );
                    $lineTotal = $eval['final_price'] * $qty;
                    $subtotal += $lineTotal;
                    $verifiedItems[] = [
                        'product_id' => (int)$row['id'],
                        'sku' => $row['sku'],
                        'title' => $row['title'],
                        'primary_image' => $row['primary_image'],
                        'unit_price' => $eval['final_price'],
                        'quantity' => $qty,
                        'total_price' => $lineTotal,
                    ];
                }

                // 2. Lock and validate single-use coupon atomically if applied
                $discountAmount = 0.0;
                $couponCodeUsed = null;
                $couponIdUsed = null;
                if (!empty($summary['coupon']['id'])) {
                    $cLock = $db->prepare("SELECT * FROM coupons WHERE id = ? AND status = 'active'
                                           AND (country_id IS NULL OR country_id = ?)
                                           AND (valid_from IS NULL OR valid_from <= CURDATE())
                                           AND (valid_until IS NULL OR valid_until >= CURDATE())
                                           AND (usage_limit = 0 OR times_used < usage_limit)
                                           FOR UPDATE");
                    $cLock->execute([(int)$summary['coupon']['id'], $countryId]);
                    $lockedCpn = $cLock->fetch();
                    if (!$lockedCpn || $subtotal < (float)$lockedCpn['min_spend']) {
                        throw new \RuntimeException('Applied coupon is no longer valid or minimum spend not met.');
                    }
                    $chkUsed = $db->prepare("SELECT id FROM coupon_usages WHERE coupon_id = ? AND (customer_email = ? OR (? IS NOT NULL AND user_id = ?)) LIMIT 1");
                    $chkUsed->execute([(int)$lockedCpn['id'], $customerEmail, $customerId, $customerId]);
                    if ($chkUsed->fetch()) {
                        unset($_SESSION['applied_coupon']);
                        throw new \RuntimeException('This coupon has already been used by this customer.');
                    }
                    $couponIdUsed = (int)$lockedCpn['id'];
                    $couponCodeUsed = $lockedCpn['code'];
                    $discountAmount = ($lockedCpn['discount_type'] === 'percentage')
                        ? ($subtotal * (float)$lockedCpn['discount_value']) / 100
                        : (float)$lockedCpn['discount_value'];
                    if ($discountAmount > $subtotal) $discountAmount = $subtotal;
                }

                $taxableAmount = max(0.0, $subtotal - $discountAmount);
                $taxAmount = ($taxableAmount * (float)$activeCountry['tax_rate_percent']) / 100;
                $freeThreshold = (float)$activeCountry['free_shipping_threshold'];
                $shippingAmount = ($subtotal >= $freeThreshold && $freeThreshold > 0) ? 0.0 : (float)$activeCountry['flat_shipping_rate'];
                $grandTotal = $taxableAmount + $taxAmount + $shippingAmount;

                // Never mark online payments 'paid' without verified provider callback/webhook
                $orderStatus = 'placed';
                $paymentStatus = 'pending';

                $orderStmt = $db->prepare("INSERT INTO orders (order_number, customer_id, country_id, customer_name, customer_email, customer_phone, shipping_address_json, currency_code, currency_symbol, subtotal, tax_amount, shipping_amount, discount_amount, coupon_code, grand_total, payment_status, order_status, shipping_carrier, customer_notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $orderStmt->execute([
                    $orderNumber, $customerId, $countryId, $customerName, $customerEmail, $customerPhone,
                    json_encode($shippingAddress), $activeCountry['currency_code'], $activeCountry['currency_symbol'],
                    $subtotal, $taxAmount, $shippingAmount, $discountAmount, $couponCodeUsed, $grandTotal,
                    $paymentStatus, $orderStatus, $carrier, trim($_POST['customer_notes'] ?? '')
                ]);
                $orderId = (int)$db->lastInsertId();

                $itemStmt = $db->prepare("INSERT INTO order_items (order_id, product_id, sku, product_title, product_image, unit_price, quantity, total_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($verifiedItems as $it) {
                    $itemStmt->execute([$orderId, $it['product_id'], $it['sku'], $it['title'], $it['primary_image'], $it['unit_price'], $it['quantity'], $it['total_price']]);
                    $decStmt->execute([$it['quantity'], $it['product_id'], $countryId, $it['quantity']]);
                    if ($decStmt->rowCount() === 0) {
                        throw new \RuntimeException("Stock race condition detected for '{$it['title']}'.");
                    }
                }

                if ($couponIdUsed !== null) {
                    $upCpn = $db->prepare("UPDATE coupons SET times_used = times_used + 1 WHERE id = ? AND (usage_limit = 0 OR times_used < usage_limit)");
                    $upCpn->execute([$couponIdUsed]);
                    if ($upCpn->rowCount() === 0) {
                        throw new \RuntimeException('Coupon usage limit reached.');
                    }
                    $db->prepare("INSERT INTO coupon_usages (coupon_id, order_id, user_id, customer_email) VALUES (?, ?, ?, ?)")
                       ->execute([$couponIdUsed, $orderId, $customerId, $customerEmail]);
                }

                $payStmt = $db->prepare("INSERT INTO payments (order_id, payment_method, transaction_reference, amount, currency, status) VALUES (?, ?, ?, ?, ?, 'initiated')");
                $payStmt->execute([
                    $orderId,
                    $paymentMethod,
                    'TXN-' . strtoupper(bin2hex(random_bytes(6))),
                    $grandTotal,
                    $activeCountry['currency_code']
                ]);

                $db->commit();
            } catch (\Throwable $orderEx) {
                if ($db->inTransaction()) $db->rollBack();
                flash('checkout_error', $orderEx->getMessage());
                redirect('checkout');
            }

            // Track order ownership in current browser session for guest confirmation receipt
            if (!isset($_SESSION['recent_order_ids']) || !is_array($_SESSION['recent_order_ids'])) {
                $_SESSION['recent_order_ids'] = [];
            }
            $_SESSION['recent_order_ids'][] = $orderId;

            // Clear Cart
            Cart::clear();

            // Dispatch Country-Specific / FastAPI Order Confirmation
            try {
                \App\Core\Mailer::sendOrderConfirmation($orderId);
            } catch (\Throwable $mailErr) {
                error_log("Order confirmation email error for order #{$orderId}: " . $mailErr->getMessage());
            }

            // Redirect to Confirmation
            redirect('order/confirmation?id=' . $orderId);
        }
        break;

    case 'payment/verify':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $payloadRaw = file_get_contents('php://input');
            $input = json_decode($payloadRaw, true) ?? $_POST;
            $orderId = (int)($input['order_id'] ?? 0);
            $gatewayOrderId = (string)($input['razorpay_order_id'] ?? $input['gateway_order_id'] ?? '');
            $gatewayPaymentId = (string)($input['razorpay_payment_id'] ?? $input['gateway_payment_id'] ?? '');
            $signature = (string)($input['razorpay_signature'] ?? $input['signature'] ?? '');

            $secret = get_system_setting('razorpay_key_secret', '') ?? '';
            if (empty($secret) || empty($gatewayOrderId) || empty($gatewayPaymentId) || empty($signature) || $orderId <= 0) {
                json_response(['success' => false, 'message' => 'Missing payment verification parameters.'], 400);
            }

            $expectedSig = hash_hmac('sha256', $gatewayOrderId . '|' . $gatewayPaymentId, $secret);
            if (!hash_equals($expectedSig, $signature)) {
                AuditLogger::log(Auth::id(), 'payment_signature_failed', 'orders', $orderId, ['gateway_payment_id' => $gatewayPaymentId]);
                json_response(['success' => false, 'message' => 'Invalid payment signature.'], 400);
            }

            $db->beginTransaction();
            $db->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'processing' WHERE id = ? AND payment_status = 'pending'")->execute([$orderId]);
            $db->prepare("UPDATE payments SET status = 'captured', gateway_order_id = ?, gateway_payment_id = ?, gateway_signature = ? WHERE order_id = ?")
               ->execute([$gatewayOrderId, $gatewayPaymentId, $signature, $orderId]);
            $db->commit();

            AuditLogger::log(Auth::id(), 'payment_verified', 'orders', $orderId, ['gateway_payment_id' => $gatewayPaymentId]);
            json_response(['success' => true, 'message' => 'Payment signature verified and order confirmed.']);
        }
        break;

    case 'order/confirmation':
        $orderId = (int)($_GET['id'] ?? 0);
        $ordStmt = $db->prepare("SELECT o.*, c.name as country_name FROM orders o JOIN countries c ON o.country_id = c.id WHERE o.id = ?");
        $ordStmt->execute([$orderId]);
        $order = $ordStmt->fetch();

        if (!$order) {
            redirect('shop');
        }

        // Strict IDOR protection: only order owner, guest session who created it, or authorized admin
        $recentIds = $_SESSION['recent_order_ids'] ?? [];
        $isOwner = Auth::isSuperAdmin()
            || (Auth::isCountryAdmin() && Auth::hasCountryAccess((int)$order['country_id']))
            || (Auth::isLoggedIn() && !empty($order['customer_id']) && (int)$order['customer_id'] === Auth::id())
            || in_array($orderId, $recentIds, true);

        if (!$isOwner) {
            http_response_code(403);
            require __DIR__ . '/app/views/errors/403.php';
            exit;
        }

        $itemsStmt = $db->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $itemsStmt->execute([$orderId]);
        $orderItems = $itemsStmt->fetchAll();

        require __DIR__ . '/app/views/storefront/order_confirmation.php';
        break;

    case 'wishlist':
        $countryId = (int)$activeCountry['id'];
        $wIds = [];
        if (Auth::isLoggedIn()) {
            $wStmt = $db->prepare("SELECT product_id FROM wishlists WHERE user_id = ?");
            $wStmt->execute([Auth::id()]);
            $wIds = $wStmt->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $wIds = $_SESSION['guest_wishlist'] ?? [];
        }

        $products = [];
        if (!empty($wIds)) {
            $inPlace = implode(',', array_fill(0, count($wIds), '?'));
            $sql = "SELECT p.*, pcp.original_price, pcp.discount_price, pcp.discount_start_date, pcp.discount_end_date 
                    FROM products p 
                    JOIN product_country_pricing pcp ON p.id = pcp.product_id 
                    WHERE pcp.country_id = ? AND p.id IN ($inPlace) AND p.status = 'published'";
            $pStmt = $db->prepare($sql);
            $pStmt->execute(array_merge([$countryId], $wIds));
            $products = $pStmt->fetchAll();
        }

        require __DIR__ . '/app/views/storefront/wishlist.php';
        break;

    // ---------------------------------------------------------------------
    // 5. AUTHENTICATION & CUSTOMER PORTAL
    // ---------------------------------------------------------------------
    case 'login':
        if (Auth::isLoggedIn()) {
            if (Auth::isSuperAdmin()) redirect('superadmin/dashboard');
            if (Auth::isCountryAdmin()) redirect('admin/dashboard');
            redirect('customer/dashboard');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                die("Invalid security token.");
            }
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            if (Auth::isLoginRateLimited($email)) {
                flash('login_error', 'Too many failed login attempts. Please wait 15 minutes before trying again.');
                redirect('login');
            }

            if (Auth::attempt($email, $password)) {
                // Remove admin login from user side: admins must authenticate via /admin
                if (Auth::isSuperAdmin() || Auth::isCountryAdmin()) {
                    Auth::logout();
                    flash('login_error', 'Administrative accounts cannot sign in through the customer portal. Please navigate to /admin to access the Admin Portal.');
                    redirect('login');
                }
                redirect('customer/dashboard');
            } else {
                $errMsg = Auth::isLoginRateLimited($email)
                    ? 'Too many failed login attempts. Account sign-in temporarily locked for 15 minutes.'
                    : 'Invalid email credentials or unauthorized account status.';
                flash('login_error', $errMsg);
                redirect('login');
            }
        }

        require __DIR__ . '/app/views/auth/login.php';
        break;

    case 'register':
        if (Auth::isLoggedIn()) {
            redirect('customer/dashboard');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                die("Invalid security token.");
            }

            $fullName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $countryId = (int)($_POST['default_country_id'] ?? 1);
            $password = $_POST['password'] ?? '';
            $confirm = $_POST['password_confirm'] ?? '';

            if (empty($fullName) || empty($email) || empty($password)) {
                flash('register_error', 'Please fill in all mandatory fields.');
                redirect('register');
            }

            if ($password !== $confirm) {
                flash('register_error', 'Password confirmation does not match.');
                redirect('register');
            }

            // Check existing
            $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $checkStmt->execute([$email]);
            if ($checkStmt->fetch()) {
                flash('register_error', 'An account with this email address already exists.');
                redirect('register');
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $insStmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, phone, role, default_country_id, status) VALUES (?, ?, ?, ?, 'customer', ?, 'active')");
            $insStmt->execute([$fullName, $email, $hash, $phone, $countryId]);

            Auth::attempt($email, $password);
            redirect('customer/dashboard');
        }

        $countries = MarketContext::getAllActiveCountries();
        require __DIR__ . '/app/views/auth/register.php';
        break;

    case 'logout':
        $requestedRole = $_GET['role'] ?? null;
        $wasAdmin = Auth::hasSuperAdminSlot() || Auth::hasRegionalAdminSlot();
        Auth::logout($requestedRole);
        if ($wasAdmin) {
            flash('admin_login_success', 'You have been securely signed out of the administrative session.');
            redirect('admin');
        }
        redirect('');
        break;

    case 'customer/dashboard':
    case 'customer/orders':
        if (!Auth::isLoggedIn()) {
            redirect('login');
        }

        $userId = Auth::id();
        $uStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $uStmt->execute([$userId]);
        $user = $uStmt->fetch();

        $ordStmt = $db->prepare("SELECT o.*, COUNT(oi.id) as item_count 
                                 FROM orders o 
                                 LEFT JOIN order_items oi ON o.id = oi.order_id 
                                 WHERE o.customer_id = ? 
                                 GROUP BY o.id ORDER BY o.id DESC");
        $ordStmt->execute([$userId]);
        $recentOrders = $ordStmt->fetchAll();

        require __DIR__ . '/app/views/customer/dashboard.php';
        break;

    // ---------------------------------------------------------------------
    // SECURE DEDICATED ADMIN PORTAL ROUTE (/admin, /admin/login, /superadmin)
    // ---------------------------------------------------------------------
    case 'admin':
    case 'admin/login':
    case 'superadmin':
        if ($route === 'superadmin') {
            if (Auth::hasSuperAdminSlot()) {
                redirect('superadmin/dashboard');
            }
        } else {
            if (Auth::hasRegionalAdminSlot()) {
                redirect('admin/dashboard');
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                die("Invalid security token.");
            }
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            if (Auth::isLoginRateLimited($email)) {
                flash('admin_login_error', 'Too many failed login attempts. Please wait 15 minutes before trying again.');
                redirect('admin');
            }

            if (Auth::attempt($email, $password)) {
                $user = Auth::user();
                if ($user && $user['role'] === 'super_admin') {
                    redirect('superadmin/dashboard');
                }
                if ($user && $user['role'] === 'country_admin') {
                    redirect('admin/dashboard');
                }
                // If a customer attempts to sign in via /admin:
                Auth::logout('customer');
                flash('admin_login_error', 'Access Restricted: This portal is exclusively for authorized administrators. Customers please sign in via customer portal.');
                redirect('admin');
            } else {
                $errMsg = Auth::isLoginRateLimited($email)
                    ? 'Too many failed login attempts. Account sign-in temporarily locked for 15 minutes.'
                    : 'Invalid administrator credentials or unauthorized account status.';
                flash('admin_login_error', $errMsg);
                redirect('admin');
            }
        }

        require __DIR__ . '/app/views/admin/login.php';
        break;

    // ---------------------------------------------------------------------
    // 6. SUPER ADMIN MANAGEMENT
    // ---------------------------------------------------------------------
    case 'superadmin/dashboard':
        if (!Auth::hasSuperAdminSlot()) {
            redirect('admin');
        }

        // Global KPIs
        $revTotal = (float)$db->query("SELECT SUM(grand_total) FROM orders WHERE payment_status = 'paid'")->fetchColumn();
        $orderCount = (int)$db->query("SELECT COUNT(*) FROM orders")->fetchColumn();
        $custCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
        $adminCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'country_admin' AND status = 'active'")->fetchColumn();

        $kpis = [
            'gross_revenue' => $revTotal,
            'total_orders' => $orderCount,
            'total_customers' => $custCount,
            'total_admins' => $adminCount
        ];

        // Country-wise sales breakdown
        $csStmt = $db->query("SELECT c.*, 
                                     COALESCE(COUNT(o.id), 0) as order_count, 
                                     COALESCE(SUM(o.grand_total), 0) as total_revenue
                              FROM countries c
                              LEFT JOIN orders o ON c.id = o.country_id AND o.payment_status = 'paid'
                              GROUP BY c.id ORDER BY total_revenue DESC");
        $countrySales = $csStmt->fetchAll();

        // Low stock products across all countries
        $lsStmt = $db->query("SELECT p.title, p.sku, c.code as country_code, c.name as country_name, c.flag_icon, pcp.stock_quantity, pcp.low_stock_threshold
                              FROM product_country_pricing pcp
                              JOIN products p ON pcp.product_id = p.id
                              JOIN countries c ON pcp.country_id = c.id
                              WHERE pcp.stock_quantity <= pcp.low_stock_threshold
                              ORDER BY pcp.stock_quantity ASC LIMIT 5");
        $lowStockProducts = $lsStmt->fetchAll();

        // Recent Audit logs
        $audStmt = $db->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 5");
        $recentAudits = $audStmt->fetchAll();

        require __DIR__ . '/app/views/superadmin/dashboard.php';
        break;

    case 'superadmin/countries':
        if (!Auth::isSuperAdmin()) redirect('admin');
        $cStmt = $db->query("SELECT * FROM countries ORDER BY id ASC");
        $countries = $cStmt->fetchAll();
        require __DIR__ . '/app/views/superadmin/countries.php';
        break;

    case 'superadmin/countries/create':
        if (!Auth::isSuperAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");

            $name = trim($_POST['name'] ?? '');
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $flag = trim($_POST['flag_icon'] ?? '');
            $currCode = strtoupper(trim($_POST['currency_code'] ?? 'USD'));
            $currSym = trim($_POST['currency_symbol'] ?? '$');
            $currName = trim($_POST['currency_name'] ?? 'US Dollar');
            $taxName = trim($_POST['tax_name'] ?? 'VAT / Tax');
            $taxRate = (float)($_POST['tax_rate_percent'] ?? 0);
            $flatShip = (float)($_POST['flat_shipping_rate'] ?? 20);
            $freeThresh = (float)($_POST['free_shipping_threshold'] ?? 200);
            $returnWin = (int)($_POST['return_window_days'] ?? 30);
            $phoneCode = trim($_POST['phone_code'] ?? '+1');

            $address = trim($_POST['address'] ?? '');
            $contactEmail = trim($_POST['contact_email'] ?? '');
            $contactPhone = trim($_POST['contact_phone'] ?? '');
            $contactWhatsapp = trim($_POST['contact_whatsapp'] ?? '');
            $city = trim($_POST['city'] ?? '');
            $atelierTitle = trim($_POST['atelier_title'] ?? '');
            $supportHours = trim($_POST['support_hours'] ?? '');
            $shippingPartner = trim($_POST['shipping_partner'] ?? '');

            if (empty($name) || empty($code)) {
                flash('admin_error', 'Country Name and ISO Code are required.');
                redirect('superadmin/countries');
            }

            // Check if country already exists by code or name
            $chk = $db->prepare("SELECT id, name, code, is_active FROM countries WHERE code = ? OR name = ? LIMIT 1");
            $chk->execute([$code, $name]);
            $existing = $chk->fetch();

            if ($existing) {
                if (!$existing['is_active']) {
                    // Reactivate and update specs
                    $up = $db->prepare("UPDATE countries SET name = ?, code = ?, currency_code = ?, currency_symbol = ?, currency_name = ?, tax_rate_percent = ?, tax_name = ?, flat_shipping_rate = ?, free_shipping_threshold = ?, return_window_days = ?, phone_code = ?, flag_icon = ?, address = ?, contact_email = ?, contact_phone = ?, contact_whatsapp = ?, city = ?, atelier_title = ?, support_hours = ?, shipping_partner = ?, is_active = 1 WHERE id = ?");
                    $up->execute([$name, $code, $currCode, $currSym, $currName, $taxRate, $taxName, $flatShip, $freeThresh, $returnWin, $phoneCode, $flag, $address, $contactEmail, $contactPhone, $contactWhatsapp, $city, $atelierTitle, $supportHours, $shippingPartner, $existing['id']]);
                    flash('admin_success', "Market '{$name}' was previously inactive and has now been updated & re-activated.");
                    redirect('superadmin/countries');
                } else {
                    flash('admin_error', "Country market '{$existing['name']}' (ISO Code: '{$existing['code']}') already exists in your catalog!");
                    redirect('superadmin/countries');
                }
            }

            try {
                $stmt = $db->prepare("INSERT INTO countries (code, name, currency_code, currency_symbol, currency_name, tax_rate_percent, tax_name, flat_shipping_rate, free_shipping_threshold, return_window_days, phone_code, flag_icon, address, contact_email, contact_phone, contact_whatsapp, city, atelier_title, support_hours, shipping_partner, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
                $stmt->execute([$code, $name, $currCode, $currSym, $currName, $taxRate, $taxName, $flatShip, $freeThresh, $returnWin, $phoneCode, $flag, $address, $contactEmail, $contactPhone, $contactWhatsapp, $city, $atelierTitle, $supportHours, $shippingPartner]);
                $newCountryId = (int)$db->lastInsertId();

                // Populate product_country_pricing for all existing master products
                $allProd = $db->query("SELECT id FROM products")->fetchAll(PDO::FETCH_COLUMN);
                $pcpIns = $db->prepare("INSERT IGNORE INTO product_country_pricing (product_id, country_id, original_price, stock_quantity, low_stock_threshold, is_available) VALUES (?, ?, 100.00, 20, 5, 1)");
                foreach ($allProd as $pid) {
                    $pcpIns->execute([$pid, $newCountryId]);
                }

                AuditLogger::log(Auth::id(), 'create_country', 'countries', $newCountryId, ['name' => $name, 'code' => $code]);
                flash('admin_success', "International market '{$name}' ({$code}) successfully provisioned with default catalog pricing.");
                redirect('superadmin/countries');
            } catch (\PDOException $e) {
                if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'Duplicate entry')) {
                    flash('admin_error', "Cannot add '{$name}': A country market with code '{$code}' already exists in your store.");
                } else {
                    flash('admin_error', "Database error provisioning country: " . $e->getMessage());
                }
                redirect('superadmin/countries');
            }
        }
        break;

    case 'superadmin/countries/edit':
        if (!Auth::isSuperAdmin()) redirect('admin');

        $countryId = (int)($_GET['id'] ?? $_POST['country_id'] ?? 0);
        $stmt = $db->prepare("SELECT * FROM countries WHERE id = ?");
        $stmt->execute([$countryId]);
        $country = $stmt->fetch();

        if (!$country) {
            flash('admin_error', 'Country market not found.');
            redirect('superadmin/countries');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");

            $name = trim($_POST['name'] ?? $country['name']);
            $flag = trim($_POST['flag_icon'] ?? ($country['flag_icon'] ?? ''));
            $currCode = strtoupper(trim($_POST['currency_code'] ?? $country['currency_code']));
            $currSym = trim($_POST['currency_symbol'] ?? $country['currency_symbol']);
            $currName = trim($_POST['currency_name'] ?? $country['currency_name']);
            $taxName = trim($_POST['tax_name'] ?? $country['tax_name']);
            $taxRate = (float)($_POST['tax_rate_percent'] ?? $country['tax_rate_percent']);
            $flatShip = (float)($_POST['flat_shipping_rate'] ?? $country['flat_shipping_rate']);
            $freeThresh = (float)($_POST['free_shipping_threshold'] ?? $country['free_shipping_threshold']);
            $returnWin = (int)($_POST['return_window_days'] ?? $country['return_window_days']);
            $phoneCode = trim($_POST['phone_code'] ?? $country['phone_code']);
            $address = trim($_POST['address'] ?? ($country['address'] ?? ''));
            $contactEmail = trim($_POST['contact_email'] ?? ($country['contact_email'] ?? ''));
            $contactPhone = trim($_POST['contact_phone'] ?? ($country['contact_phone'] ?? ''));
            $contactWhatsapp = trim($_POST['contact_whatsapp'] ?? ($country['contact_whatsapp'] ?? ''));
            $city = trim($_POST['city'] ?? ($country['city'] ?? ''));
            $atelierTitle = trim($_POST['atelier_title'] ?? ($country['atelier_title'] ?? ''));
            $supportHours = trim($_POST['support_hours'] ?? ($country['support_hours'] ?? ''));
            $shippingPartner = trim($_POST['shipping_partner'] ?? ($country['shipping_partner'] ?? ''));
            $isActive = isset($_POST['is_active']) ? (int)$_POST['is_active'] : $country['is_active'];

            $emailServiceType = trim($_POST['email_service_type'] ?? ($country['email_service_type'] ?? 'global_default'));
            $emailSenderName = trim($_POST['email_sender_name'] ?? ($country['email_sender_name'] ?? ''));
            // Common single regional email for everything (support, sender from, and admin alerts)
            $emailSenderAddress = !empty($_POST['email_sender_address']) ? trim($_POST['email_sender_address']) : $contactEmail;
            $adminNotifyEmail = !empty($_POST['admin_notify_email']) ? trim($_POST['admin_notify_email']) : $contactEmail;
            $emailApiEndpoint = trim($_POST['email_api_endpoint'] ?? ($country['email_api_endpoint'] ?? ''));
            $emailApiKey = trim($_POST['email_api_key'] ?? ($country['email_api_key'] ?? ''));

            try {
                $up = $db->prepare("UPDATE countries SET name = ?, currency_code = ?, currency_symbol = ?, currency_name = ?, tax_rate_percent = ?, tax_name = ?, flat_shipping_rate = ?, free_shipping_threshold = ?, return_window_days = ?, phone_code = ?, flag_icon = ?, address = ?, contact_email = ?, contact_phone = ?, contact_whatsapp = ?, city = ?, atelier_title = ?, support_hours = ?, shipping_partner = ?, email_service_type = ?, email_sender_name = ?, email_sender_address = ?, email_api_endpoint = ?, email_api_key = ?, admin_notify_email = ?, is_active = ? WHERE id = ?");
                $up->execute([$name, $currCode, $currSym, $currName, $taxRate, $taxName, $flatShip, $freeThresh, $returnWin, $phoneCode, $flag, $address, $contactEmail, $contactPhone, $contactWhatsapp, $city, $atelierTitle, $supportHours, $shippingPartner, $emailServiceType, $emailSenderName, $emailSenderAddress, $emailApiEndpoint, $emailApiKey, $adminNotifyEmail, $isActive, $countryId]);

                AuditLogger::log(Auth::id(), 'update_country', 'countries', $countryId, ['name' => $name, 'code' => $country['code']]);
                flash('admin_success', "Regional specifications, address, and support details for '{$name}' updated successfully.");
                redirect('superadmin/countries');
            } catch (\PDOException $e) {
                flash('admin_error', "Error updating country: " . $e->getMessage());
                redirect('superadmin/countries/edit?id=' . $countryId);
            }
        }

        // GET: Render dedicated edit page
        require __DIR__ . '/app/views/superadmin/country_edit.php';
        break;

    case 'superadmin/countries/toggle':
        if (!Auth::isSuperAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $countryId = (int)($_POST['country_id'] ?? 0);
            $db->prepare("UPDATE countries SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?")->execute([$countryId]);
            AuditLogger::log(Auth::id(), 'toggle_country_status', 'countries', $countryId);
            flash('admin_success', 'Regional market status updated.');
            redirect('superadmin/countries');
        }
        break;

    case 'superadmin/admins':
        if (!Auth::isSuperAdmin()) redirect('admin');
        
        $admStmt = $db->query("SELECT u.* FROM users u WHERE u.role IN ('super_admin', 'country_admin') ORDER BY u.id ASC");
        $admins = $admStmt->fetchAll();

        foreach ($admins as &$admin) {
            $cStmt = $db->prepare("SELECT c.id, c.name, c.code, c.flag_icon FROM admin_country_access aca JOIN countries c ON aca.country_id = c.id WHERE aca.admin_id = ?");
            $cStmt->execute([$admin['id']]);
            $admin['assigned_countries'] = $cStmt->fetchAll();
        }

        $allCountriesStmt = $db->query("SELECT * FROM countries WHERE is_active = 1");
        $allCountries = $allCountriesStmt->fetchAll();

        require __DIR__ . '/app/views/superadmin/admins.php';
        break;

    case 'superadmin/admins/create':
        if (!Auth::isSuperAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");

            $name = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $phone = trim($_POST['phone'] ?? '');
            $assignedCountries = $_POST['assigned_countries'] ?? [];

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, phone, role, status) VALUES (?, ?, ?, ?, 'country_admin', 'active')");
            $stmt->execute([$name, $email, $hash, $phone]);
            $adminId = (int)$db->lastInsertId();

            // Assign country access
            $acaStmt = $db->prepare("INSERT INTO admin_country_access (admin_id, country_id, can_manage_products, can_manage_orders, can_manage_discounts, can_moderate_reviews) VALUES (?, ?, 1, 1, 1, 1)");
            foreach ($assignedCountries as $cid) {
                $acaStmt->execute([$adminId, (int)$cid]);
            }

            AuditLogger::log(Auth::id(), 'create_admin', 'users', $adminId, ['email' => $email, 'assigned_countries' => $assignedCountries]);
            flash('admin_success', "Administrator '$name' successfully created and scoped to designated markets.");
            redirect('superadmin/admins');
        }
        break;

        case 'superadmin/admins/update':
        if (!Auth::isSuperAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");

            $adminId = (int)($_POST['admin_id'] ?? 0);
            $name = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $password = $_POST['password'] ?? '';
            $assignedCountries = $_POST['assigned_countries'] ?? [];

            if (empty($name) || empty($email) || $adminId <= 0) {
                flash('admin_error', 'Administrator name and email address are required.');
                redirect('superadmin/admins');
            }

            // Check if email already used by another user
            $chk = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $chk->execute([$email, $adminId]);
            if ($chk->fetch()) {
                flash('admin_error', 'Email address is already in use by another account.');
                redirect('superadmin/admins');
            }

            $targetStmt = $db->prepare("SELECT role FROM users WHERE id = ?");
            $targetStmt->execute([$adminId]);
            $targetRole = $targetStmt->fetchColumn();

            if (!empty($password)) {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, password_hash = ? WHERE id = ?");
                $stmt->execute([$name, $email, $phone, $hash, $adminId]);
            } else {
                $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
                $stmt->execute([$name, $email, $phone, $adminId]);
            }

            // Update country assignments for country_admin
            if ($targetRole === 'country_admin') {
                $db->prepare("DELETE FROM admin_country_access WHERE admin_id = ?")->execute([$adminId]);
                $acaStmt = $db->prepare("INSERT INTO admin_country_access (admin_id, country_id, can_manage_products, can_manage_orders, can_manage_discounts, can_moderate_reviews) VALUES (?, ?, 1, 1, 1, 1)");
                foreach ($assignedCountries as $cid) {
                    $acaStmt->execute([$adminId, (int)$cid]);
                }
            }

            AuditLogger::log(Auth::id(), 'update_admin', 'users', $adminId, ['email' => $email, 'assigned_countries' => $assignedCountries]);
            flash('admin_success', "Administrator account for '{$name}' was successfully updated.");
            redirect('superadmin/admins');
        }
        break;

    case 'superadmin/admins/toggle':
        if (!Auth::isSuperAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $adminId = (int)($_POST['admin_id'] ?? 0);
            if ($adminId !== Auth::id()) {
                $db->prepare("UPDATE users SET status = IF(status = 'active', 'suspended', 'active') WHERE id = ?")->execute([$adminId]);
                AuditLogger::log(Auth::id(), 'toggle_admin_status', 'users', $adminId);
                flash('admin_success', 'Administrator account status updated.');
            }
            redirect('superadmin/admins');
        }
        break;

    case 'superadmin/products':
        Auth::requireSuperAdmin();
        $catStmt = $db->query("SELECT p.*, COALESCE(c.name, 'Uncategorized') as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.id DESC");
        $catalog = $catStmt->fetchAll();
        $imgStmt = $db->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
        foreach ($catalog as &$prod) {
            $prStmt = $db->prepare("SELECT pcp.*, co.name as country_name, co.code as country_code, co.currency_symbol, co.currency_code 
                                    FROM product_country_pricing pcp 
                                    JOIN countries co ON pcp.country_id = co.id 
                                    WHERE pcp.product_id = ? ORDER BY co.id ASC");
            $prStmt->execute([$prod['id']]);
            $prod['country_prices'] = $prStmt->fetchAll();

            $imgStmt->execute([$prod['id']]);
            $prod['gallery_images'] = $imgStmt->fetchAll();
        }
        $allCategories = $db->query("SELECT * FROM categories ORDER BY sort_order ASC, name ASC")->fetchAll();
        require __DIR__ . '/app/views/superadmin/products.php';
        break;

    case 'superadmin/orders':
        Auth::requireSuperAdmin();
        $allCountries = $db->query("SELECT * FROM countries ORDER BY name ASC")->fetchAll();
        $countryFilter = $_GET['country_id'] ?? '';
        $statusFilter = $_GET['status'] ?? '';
        
        $filterCountryName = '';
        $sql = "SELECT o.*, c.name as country_name, c.code as country_code FROM orders o JOIN countries c ON o.country_id = c.id WHERE 1=1";
        $params = [];
        if (!empty($countryFilter)) {
            $sql .= " AND o.country_id = ?";
            $params[] = (int)$countryFilter;
            foreach ($allCountries as $ac) {
                if ($ac['id'] == $countryFilter) {
                    $filterCountryName = $ac['name'];
                    break;
                }
            }
        }
        if (!empty($statusFilter)) {
            $sql .= " AND o.order_status = ?";
            $params[] = $statusFilter;
        }
        $sql .= " ORDER BY o.id DESC";
        $ordStmt = $db->prepare($sql);
        $ordStmt->execute($params);
        $orders = $ordStmt->fetchAll();
        require __DIR__ . '/app/views/superadmin/orders.php';
        break;

    case 'superadmin/settings':
    case 'superadmin/settings/save':
        Auth::requireSuperAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                AuditLogger::log(Auth::id(), 'csrf_violation', 'system_settings');
                die("CSRF Security Validation Failed.");
            }
            $upStmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");

            // Handle custom social media channels
            if (isset($_POST['has_custom_social_section'])) {
                $customChannels = [];
                if (isset($_POST['custom_social_title']) && is_array($_POST['custom_social_title'])) {
                    $titles = $_POST['custom_social_title'];
                    $icons = $_POST['custom_social_icon'] ?? [];
                    $urls = $_POST['custom_social_url'] ?? [];
                    for ($i = 0; $i < count($titles); $i++) {
                        $t = trim((string)($titles[$i] ?? ''));
                        $u = trim((string)($urls[$i] ?? ''));
                        $ic = trim((string)($icons[$i] ?? 'bi-link-45deg'));
                        if (!empty($t) && !empty($u)) {
                            $customChannels[] = [
                                'title' => $t,
                                'icon'  => $ic,
                                'url'   => $u
                            ];
                        }
                    }
                }
                $upStmt->execute(['custom_social_channels', json_encode($customChannels, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
            }

            $allowedSettingKeys = [
                'site_name', 'site_tagline', 'default_country_code', 'order_prefix', 'free_shipping_notice',
                'contact_email', 'contact_phone', 'contact_whatsapp', 'contact_address',
                'social_instagram', 'social_facebook', 'social_youtube', 'social_twitter',
                'social_pinterest', 'social_tiktok', 'social_linkedin', 'social_whatsapp',
                'razorpay_key_id', 'razorpay_key_secret',
                'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_from_name'
            ];
            $secretKeys = ['razorpay_key_secret', 'smtp_pass'];
            $updatedKeys = [];

            foreach ($allowedSettingKeys as $k) {
                if (!array_key_exists($k, $_POST) || is_array($_POST[$k])) continue;
                $val = trim((string)$_POST[$k]);
                // Keep existing secret intact if left blank in the masked form field
                if (in_array($k, $secretKeys, true) && $val === '') continue;
                $upStmt->execute([$k, $val]);
                $updatedKeys[] = $k;
            }
            AuditLogger::log(Auth::id(), 'update_settings', 'system_settings', null, ['keys' => $updatedKeys]);
            flash('admin_success', 'Global system configuration successfully updated.');
            redirect('superadmin/settings');
        }
        $settStmt = $db->query("SELECT setting_key, setting_value FROM system_settings");
        $settings = $settStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        require __DIR__ . '/app/views/superadmin/settings.php';
        break;

    case 'superadmin/audit-logs':
        Auth::requireSuperAdmin();
        $actionFilter = $_GET['action'] ?? '';
        if (!empty($actionFilter)) {
            $stmt = $db->prepare("SELECT * FROM audit_logs WHERE action = ? ORDER BY id DESC LIMIT 200");
            $stmt->execute([$actionFilter]);
        } else {
            $stmt = $db->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 200");
        }
        $logs = $stmt->fetchAll();
        require __DIR__ . '/app/views/superadmin/audit_logs.php';
        break;

    // ---------------------------------------------------------------------
    // 6b. SUPER ADMIN: GLAIMAGAIN EXTERNAL CATALOG SYNC & EXPORT
    // ---------------------------------------------------------------------
    case 'superadmin/glaimagain-sync':
        Auth::requireSuperAdmin();
        $syncStatus = GlaimAgainClient::getMaskedStatus($db);
        $autoConnect = $syncStatus['has_saved'];
        require __DIR__ . '/app/views/superadmin/glaimagain_sync.php';
        break;

    case 'superadmin/glaimagain-sync/connect':
        if (!Auth::hasSuperAdminSlot()) {
            json_response(['success' => false, 'message' => 'Super Admin authorization required.'], 403);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
        }
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
        if (!Auth::verifyCsrfToken($csrf)) {
            AuditLogger::log(Auth::id(), 'csrf_violation', 'glaimagain_sync');
            json_response(['success' => false, 'message' => 'Invalid security token. Please refresh the page.'], 403);
        }

        $saved = GlaimAgainClient::getActiveCredentials($db);
        $rawUrl = trim((string)($input['base_url'] ?? ($saved['base_url'] ?? '')));
        $rawKey = trim((string)($input['api_key'] ?? ''));
        $useSaved = ($rawKey === '' && !empty($saved['api_key']) && !empty($input['use_saved']));
        if ($useSaved) {
            $rawKey = $saved['api_key'];
            if ($rawUrl === '') {
                $rawUrl = $saved['base_url'];
            }
        }
        $persistEncrypted = !empty($input['save_encrypted']);

        $urlCheck = GlaimAgainClient::normalizeBaseUrl($rawUrl);
        if (!$urlCheck['ok']) {
            json_response(['success' => false, 'message' => $urlCheck['error']], 400);
        }
        $baseUrl = $urlCheck['url'];

        if ($rawKey === '') {
            json_response(['success' => false, 'message' => 'Please paste your GLAIMAGAIN API key.'], 400);
        }

        $ping = GlaimAgainClient::ping($baseUrl, $rawKey);
        if (!$ping['ok']) {
            AuditLogger::log(Auth::id(), 'glaimagain_connect_failed', 'external_sync', null, ['url' => $baseUrl, 'status' => $ping['status']]);
            json_response(['success' => false, 'message' => $ping['error'] ?? 'Connection failed.'], $ping['status'] >= 400 ? $ping['status'] : 502);
        }

        $meta = GlaimAgainClient::meta($baseUrl, $rawKey);
        $cats = GlaimAgainClient::categories($baseUrl, $rawKey);

        // Save credentials (encrypted in DB if checked, else session-only)
        $shouldPersist = $useSaved ? (bool)($saved['persisted'] ?? $persistEncrypted) : $persistEncrypted;
        GlaimAgainClient::saveCredentials($db, $baseUrl, $rawKey, $shouldPersist);

        AuditLogger::log(Auth::id(), 'glaimagain_connected', 'external_sync', null, [
            'base_url'  => $baseUrl,
            'persisted' => $shouldPersist,
            'scopes'    => $ping['data']['scopes'] ?? [],
        ]);

        json_response([
            'success'    => true,
            'base_url'   => $baseUrl,
            'key_prefix' => substr($rawKey, 0, 15),
            'persisted'  => $shouldPersist,
            'ping'       => $ping['data'],
            'meta'       => $meta['ok'] ? $meta['data'] : null,
            'meta_error' => $meta['ok'] ? null : ($meta['error'] ?? null),
            'categories' => $cats['ok'] ? ($cats['data']['categories'] ?? []) : [],
            'cats_error' => $cats['ok'] ? null : ($cats['error'] ?? null),
        ]);
        break;

    case 'superadmin/glaimagain-sync/disconnect':
        if (!Auth::hasSuperAdminSlot()) {
            json_response(['success' => false, 'message' => 'Super Admin authorization required.'], 403);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
        }
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
        if (!Auth::verifyCsrfToken($csrf)) {
            json_response(['success' => false, 'message' => 'Invalid security token. Please refresh the page.'], 403);
        }
        GlaimAgainClient::clearCredentials($db);
        AuditLogger::log(Auth::id(), 'glaimagain_disconnected', 'external_sync');
        json_response(['success' => true, 'message' => 'Disconnected and saved API key removed.']);
        break;

    case 'superadmin/glaimagain-sync/preview':
        if (!Auth::hasSuperAdminSlot()) {
            json_response(['success' => false, 'message' => 'Super Admin authorization required.'], 403);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
        }
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
        if (!Auth::verifyCsrfToken($csrf)) {
            json_response(['success' => false, 'message' => 'Invalid security token. Please refresh the page.'], 403);
        }

        $creds = GlaimAgainClient::getActiveCredentials($db);
        if (!$creds) {
            json_response(['success' => false, 'message' => 'Not connected. Please enter your GLAIMAGAIN API key first.'], 401);
        }

        $filters = GlaimAgainClient::buildApiFiltersFromInput($input);
        unset($filters['ids']); // Preview shows all matching filter rows
        $filters['page'] = max(1, (int)($input['page'] ?? 1));
        $filters['per_page'] = min(100, max(10, (int)($input['per_page'] ?? 20)));
        $filters['include_images'] = '1';
        $filters['include_variants'] = '1';
        $filters['include_reviews'] = '0';

        $res = GlaimAgainClient::products($creds['base_url'], $creds['api_key'], $filters);
        if (!$res['ok']) {
            json_response(['success' => false, 'message' => $res['error'] ?? 'Failed to fetch products.'], $res['status'] >= 400 ? $res['status'] : 502);
        }

        json_response([
            'success'  => true,
            'meta'     => $res['data']['meta'] ?? [],
            'products' => $res['data']['products'] ?? [],
        ]);
        break;

    case 'superadmin/glaimagain-sync/download':
        Auth::requireSuperAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('admin_error', 'Invalid export request method.');
            redirect('superadmin/glaimagain-sync');
        }
        if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            AuditLogger::log(Auth::id(), 'csrf_violation', 'glaimagain_download');
            die('CSRF Security Validation Failed.');
        }

        $creds = GlaimAgainClient::getActiveCredentials($db);
        if (!$creds) {
            flash('admin_error', 'Please connect to GLAIMAGAIN with your API key before downloading.');
            redirect('superadmin/glaimagain-sync');
        }

        @set_time_limit(180);

        $format = in_array(($_POST['format'] ?? 'zip'), ['zip', 'csv', 'json'], true) ? $_POST['format'] : 'zip';
        $allowedFields = [
            'id', 'sku', 'name', 'slug', 'category_id', 'category_name', 'category_slug',
            'status', 'created_at', 'updated_at', 'short_description', 'detailed_description',
            'original_price', 'selling_price', 'discount_percent', 'stock',
            'sizes', 'colors', 'variants', 'is_featured', 'is_new_arrival', 'is_best_seller',
            'views_count', 'images', 'reviews',
        ];
        $postedFields = isset($_POST['fields']) && is_array($_POST['fields']) ? $_POST['fields'] : [];
        $selectedFields = array_values(array_intersect($postedFields, $allowedFields));
        if (empty($selectedFields)) {
            flash('admin_error', 'Please select at least one product field to export.');
            redirect('superadmin/glaimagain-sync');
        }

        $filters = GlaimAgainClient::buildApiFiltersFromInput($_POST);
        $selectionMode = ($_POST['selection_mode'] ?? 'all') === 'selected' ? 'selected' : 'all';
        if ($selectionMode === 'selected' && empty($filters['ids'])) {
            flash('admin_error', 'Please check at least one product or switch to "All Matching Products".');
            redirect('superadmin/glaimagain-sync');
        }

        $stripHtml = !empty($_POST['strip_html']);
        $downloadImages = !empty($_POST['download_images']);

        $queryParams = array_merge($filters, [
            'fields'           => implode(',', $selectedFields),
            'include_images'   => in_array('images', $selectedFields, true) ? '1' : '0',
            'include_variants' => in_array('variants', $selectedFields, true) ? '1' : '0',
            'include_reviews'  => in_array('reviews', $selectedFields, true) ? '1' : '0',
            'strip_html'       => $stripHtml ? '1' : '0',
        ]);

        $fetch = GlaimAgainClient::fetchAllProducts($creds['base_url'], $creds['api_key'], $queryParams);
        if (!$fetch['ok']) {
            flash('admin_error', 'Export failed: ' . ($fetch['error'] ?? 'Unknown error'));
            redirect('superadmin/glaimagain-sync');
        }

        if (empty($fetch['products'])) {
            flash('admin_error', 'No products matched your selected filters.');
            redirect('superadmin/glaimagain-sync');
        }

        AuditLogger::log(Auth::id(), 'glaimagain_export_downloaded', 'external_sync', null, [
            'format'         => $format,
            'product_count'  => count($fetch['products']),
            'fields_count'   => count($selectedFields),
            'download_images'=> $downloadImages,
            'selection_mode' => $selectionMode,
        ]);

        $result = GlaimAgainClient::streamExport(
            $format,
            $creds['base_url'],
            $creds['api_key'],
            $fetch['products'],
            $selectedFields,
            [
                'download_images' => $downloadImages,
                'strip_html'      => $stripHtml,
                'timezone'        => $fetch['meta']['timezone'] ?? 'Asia/Kolkata',
                'filters'         => $filters,
            ]
        );

        if (!$result['ok']) {
            flash('admin_error', $result['error'] ?? 'Unable to generate download file.');
            redirect('superadmin/glaimagain-sync');
        }
        break;


    // ---------------------------------------------------------------------
    // 7. COUNTRY ADMIN (SCOPED ACCESS CONTROL)
    // ---------------------------------------------------------------------
    case 'admin/dashboard':
    case 'admin/products':
    case 'admin/orders':
        // Super Admin dashboard redirect (Only if NOT logged in as a country admin)
        if (Auth::hasSuperAdminSlot() && !Auth::hasRegionalAdminSlot() && $route === 'admin/dashboard') {
            redirect('superadmin/dashboard');
        }

        if (!Auth::isCountryAdmin()) {
            redirect('admin');
        }

        $permittedIds = Auth::getPermittedCountryIds();
        if (empty($permittedIds)) {
            die("Access Denied: You do not have permissions assigned to any regional markets.");
        }

        // Selected country resolution
        $selectedCountryId = isset($_GET['country_id']) ? (int)$_GET['country_id'] : (int)$permittedIds[0];

        // STRICT BACKEND VERIFICATION: Enforce that admin has access to this country!
        Auth::enforceCountryAccess($selectedCountryId);

        // Fetch current country details
        $ccStmt = $db->prepare("SELECT * FROM countries WHERE id = ?");
        $ccStmt->execute([$selectedCountryId]);
        $currentCountry = $ccStmt->fetch();

        // Permitted countries list for header switch dropdown
        $inPerm = implode(',', array_fill(0, count($permittedIds), '?'));
        $pStmt = $db->prepare("SELECT * FROM countries WHERE id IN ($inPerm) ORDER BY name ASC");
        $pStmt->execute($permittedIds);
        $permittedCountries = $pStmt->fetchAll();

        if ($route === 'admin/dashboard') {
            // Scoped KPIs (parameterized)
            $revStmt = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE country_id = ? AND payment_status = 'paid'");
            $revStmt->execute([$selectedCountryId]);
            $scopedRev = (float)$revStmt->fetchColumn();

            $ordStmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE country_id = ?");
            $ordStmt->execute([$selectedCountryId]);
            $scopedOrders = (int)$ordStmt->fetchColumn();

            $pendStmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE country_id = ? AND order_status IN ('placed', 'processing')");
            $pendStmt->execute([$selectedCountryId]);
            $pendingOrders = (int)$pendStmt->fetchColumn();

            $availStmt = $db->prepare("SELECT COUNT(*) FROM product_country_pricing WHERE country_id = ? AND is_available = 1");
            $availStmt->execute([$selectedCountryId]);
            $availProd = (int)$availStmt->fetchColumn();

            $lowStmt = $db->prepare("SELECT COUNT(*) FROM product_country_pricing WHERE country_id = ? AND stock_quantity <= low_stock_threshold");
            $lowStmt->execute([$selectedCountryId]);
            $lowStock = (int)$lowStmt->fetchColumn();

            $kpis = [
                'revenue' => $scopedRev,
                'total_orders' => $scopedOrders,
                'pending_orders' => $pendingOrders,
                'available_products' => $availProd,
                'low_stock_count' => $lowStock
            ];

            $recOrdStmt = $db->prepare("SELECT * FROM orders WHERE country_id = ? ORDER BY id DESC LIMIT 5");
            $recOrdStmt->execute([$selectedCountryId]);
            $recentOrders = $recOrdStmt->fetchAll();

            require __DIR__ . '/app/views/admin/dashboard.php';
        } elseif ($route === 'admin/products') {
            $prodSql = "SELECT p.*, COALESCE(c.name, 'Uncategorized') as category_name, 
                               pcp.original_price, pcp.discount_price, pcp.discount_start_date, pcp.discount_end_date, 
                               pcp.stock_quantity, pcp.low_stock_threshold, pcp.is_available
                        FROM products p
                        LEFT JOIN categories c ON p.category_id = c.id
                        LEFT JOIN product_country_pricing pcp ON p.id = pcp.product_id AND pcp.country_id = ?
                        ORDER BY p.id DESC";
            $prodStmt = $db->prepare($prodSql);
            $prodStmt->execute([$selectedCountryId]);
            $products = $prodStmt->fetchAll();

            $imgStmt = $db->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
            foreach ($products as &$p) {
                $imgStmt->execute([$p['id']]);
                $p['gallery_images'] = $imgStmt->fetchAll();
            }

            $allCategories = $db->query("SELECT * FROM categories ORDER BY sort_order ASC, name ASC")->fetchAll();

            require __DIR__ . '/app/views/admin/products.php';
        } elseif ($route === 'admin/orders') {
            $ordSql = "SELECT * FROM orders WHERE country_id = ? ORDER BY id DESC";
            $ordStmt = $db->prepare($ordSql);
            $ordStmt->execute([$selectedCountryId]);
            $orders = $ordStmt->fetchAll();

            require __DIR__ . '/app/views/admin/orders.php';
        }
        break;

    // ---------------------------------------------------------------------
    // PRODUCT CRUD ACTIONS (COUNTRY ADMIN & SUPER ADMIN)
    // ---------------------------------------------------------------------
    case 'superadmin/products/create':
    case 'admin/products/create':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("Security token mismatch.");

            $currentCountryId = (int)($_POST['country_id'] ?? 1);
            if (!Auth::isSuperAdmin()) {
                Auth::enforceCountryAccess($currentCountryId);
            }
            $targetRedirect = Auth::isSuperAdmin() ? 'superadmin/products' : ('admin/products?country_id=' . $currentCountryId);

            $title = trim($_POST['title'] ?? '');
            if (empty($title)) {
                flash('admin_error', 'Product Title is required.');
                redirect($targetRedirect);
            }

            $sku = strtoupper(trim($_POST['sku'] ?? ''));
            if (empty($sku)) {
                $sku = 'BLR-' . strtoupper(substr(md5(uniqid()), 0, 8));
            }

            // Strict Duplicate Title Check: Prevent duplicate product entries
            $chkTitle = $db->prepare("SELECT id FROM products WHERE LOWER(title) = LOWER(?) LIMIT 1");
            $chkTitle->execute([$title]);
            if ($existingTitle = $chkTitle->fetch()) {
                flash('admin_error', "A product titled '{$title}' already exists in your catalogue (ID #{$existingTitle['id']}). Duplicate product entries are strictly prevented. Please edit the existing product instead.");
                redirect($targetRedirect);
            }

            // Strict Duplicate SKU Check: Prevent duplicate SKU assignments
            $chkSku = $db->prepare("SELECT id, title FROM products WHERE sku = ? LIMIT 1");
            $chkSku->execute([$sku]);
            if ($existingSku = $chkSku->fetch()) {
                flash('admin_error', "The SKU code '{$sku}' is already assigned to '{$existingSku['title']}' (ID #{$existingSku['id']}). Please assign a unique SKU or edit the existing product.");
                redirect($targetRedirect);
            }

            $slug = slugify(trim($_POST['slug'] ?? '') ?: $title);
            // Ensure unique slug
            $chkSlug = $db->prepare("SELECT id FROM products WHERE slug = ? LIMIT 1");
            $chkSlug->execute([$slug]);
            if ($chkSlug->fetch()) {
                $slug .= '-' . rand(100, 999);
            }

            $categoryId = (int)($_POST['category_id'] ?? 1);
            $leatherType = trim($_POST['leather_type'] ?? 'Full-Grain Artisan Leather');
            $hardwareFinish = trim($_POST['hardware_finish'] ?? 'Antique Brass');
            $sizes = trim($_POST['sizes'] ?? 'S, M, L, XL, XXL');
            $color = trim($_POST['color'] ?? 'Espresso Brown, Cognac Tan, Classic Black');
            if (!empty($_POST['color_names']) && is_array($_POST['color_names'])) {
                $cleanNames = array_values(array_filter(array_map('trim', $_POST['color_names'])));
                if (!empty($cleanNames)) {
                    $color = implode(', ', array_unique($cleanNames));
                }
            }
            $dimensions = trim($_POST['dimensions'] ?? '');
            $shortDesc = trim($_POST['short_description'] ?? '');
            $detailedDesc = trim($_POST['detailed_description'] ?? '');
            $careInstructions = trim($_POST['care_instructions'] ?? '');
            $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
            $isBestseller = isset($_POST['is_bestseller']) ? 1 : 0;
            $isNewArrival = isset($_POST['is_new_arrival']) ? 1 : 0;
            $status = in_array($_POST['status'] ?? '', ['published', 'draft', 'archived']) ? $_POST['status'] : 'published';

            $uploadErrors = [];

            // Upload dedicated color photos (supports multiple photos per color row & flat arrays)
            $uploadedColorPhotosByRow = [];
            if (isset($_FILES['color_photos'])) {
                $cRes = upload_nested_color_images('color_photos', 'products');
                $uploadedColorPhotosByRow = $cRes['by_row'];
                $uploadErrors = array_merge($uploadErrors, $cRes['errors']);
            }

            // Upload gallery images
            $uploadedGallery = [];
            if (isset($_FILES['gallery_images'])) {
                $gRes = upload_multiple_images_detailed('gallery_images', 'products');
                $uploadedGallery = $gRes['uploaded'];
                $uploadErrors = array_merge($uploadErrors, $gRes['errors']);
            }

            $galleryColors = $_POST['gallery_colors'] ?? [];
            $galleryAngles = $_POST['gallery_angles'] ?? [];
            $colorNamesMap = $_POST['color_names'] ?? [];

            // Primary image upload, selected gallery index, or clean fallback
            $primaryImage = null;
            $primaryColor = !empty($color) ? trim(explode(',', $color)[0]) : null;
            $primaryAlt = $title . ' Primary View';

            if (isset($_FILES['primary_image']) && $_FILES['primary_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $pRes = upload_image_file_with_error($_FILES['primary_image'], 'products');
                if ($pRes['path']) {
                    $primaryImage = $pRes['path'];
                } elseif ($pRes['error']) {
                    $uploadErrors[] = $pRes['error'];
                }
            } elseif (!empty($_POST['primary_image_url'])) {
                $primaryImage = trim($_POST['primary_image_url']);
            }

            if (!$primaryImage) {
                $prefGalIdx = isset($_POST['primary_gallery_index']) ? (int)$_POST['primary_gallery_index'] : null;
                if ($prefGalIdx !== null && isset($uploadedGallery[$prefGalIdx])) {
                    $primaryImage = $uploadedGallery[$prefGalIdx];
                    $primaryColor = !empty($galleryColors[$prefGalIdx]) ? trim($galleryColors[$prefGalIdx]) : null;
                    $primaryAlt = !empty($galleryAngles[$prefGalIdx]) ? ($title . ' - ' . trim($galleryAngles[$prefGalIdx])) : $primaryAlt;
                } elseif (!empty($uploadedGallery)) {
                    $firstIdx = array_key_first($uploadedGallery);
                    $primaryImage = $uploadedGallery[$firstIdx];
                    $primaryColor = !empty($galleryColors[$firstIdx]) ? trim($galleryColors[$firstIdx]) : null;
                    $primaryAlt = !empty($galleryAngles[$firstIdx]) ? ($title . ' - ' . trim($galleryAngles[$firstIdx])) : $primaryAlt;
                } elseif (!empty($uploadedColorPhotosByRow)) {
                    $firstRowIdx = array_key_first($uploadedColorPhotosByRow);
                    $primaryImage = $uploadedColorPhotosByRow[$firstRowIdx][0];
                    $primaryColor = !empty($colorNamesMap[$firstRowIdx]) ? trim($colorNamesMap[$firstRowIdx]) : $primaryColor;
                } else {
                    $primaryImage = 'assets/images/products/briefcase-1.jpg';
                }
            }

            // Personalization Config
            $hasPersonalization = isset($_POST['has_personalization']) ? 1 : 0;
            $personalizationConfig = null;
            if ($hasPersonalization) {
                $pConfigData = [
                    'title' => trim($_POST['personalization_title'] ?? 'Personalization / Add-On') ?: 'Personalization / Add-On',
                    'description' => trim($_POST['personalization_description'] ?? 'Custom personalization and bespoke foil stamping.') ?: 'Custom personalization and bespoke foil stamping.',
                    'options' => array_values(array_filter(array_map('trim', explode(',', $_POST['personalization_options'] ?? '24k Gold Hot Foil, Blind Debossed Heat Stamp, Silver Foil Stamp')))),
                    'price' => (float)($_POST['personalization_price'] ?? 0.0)
                ];
                $personalizationConfig = json_encode($pConfigData);
            }

            $db->beginTransaction();
            try {
            $insProd = $db->prepare("INSERT INTO products (sku, title, slug, category_id, leather_type, hardware_finish, color, sizes, dimensions, short_description, detailed_description, care_instructions, has_personalization, personalization_config, primary_image, is_featured, is_bestseller, is_new_arrival, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $insProd->execute([$sku, $title, $slug, $categoryId, $leatherType, $hardwareFinish, $color, $sizes, $dimensions, $shortDesc, $detailedDesc, $careInstructions, $hasPersonalization, $personalizationConfig, $primaryImage, $isFeatured, $isBestseller, $isNewArrival, $status]);
            $productId = (int)$db->lastInsertId();

            // Populate product_country_pricing
            $basePrice = (float)($_POST['original_price'] ?? 150.00);
            $sellPrice = !empty($_POST['selling_price']) ? (float)$_POST['selling_price'] : (!empty($_POST['discount_price']) ? (float)$_POST['discount_price'] : null);
            $discountPrice = ($sellPrice !== null && $sellPrice < $basePrice) ? $sellPrice : null;
            $discStart = !empty($_POST['discount_start_date']) ? $_POST['discount_start_date'] : null;
            $discEnd = !empty($_POST['discount_end_date']) ? $_POST['discount_end_date'] : null;
            $stockQty = (int)($_POST['stock_quantity'] ?? 25);
            $threshold = (int)($_POST['low_stock_threshold'] ?? 5);
            $currentCountryId = (int)($_POST['country_id'] ?? 1);

            $allCountries = $db->query("SELECT id, currency_code FROM countries")->fetchAll();
            $insPcp = $db->prepare("INSERT INTO product_country_pricing (product_id, country_id, original_price, discount_price, discount_start_date, discount_end_date, stock_quantity, low_stock_threshold, is_available) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
            foreach ($allCountries as $c) {
                $cPrice = $basePrice;
                if ($c['currency_code'] === 'INR' && $basePrice < 5000) $cPrice = $basePrice * 80;
                elseif ($c['currency_code'] === 'GBP') $cPrice = round($basePrice * 0.8, 2);
                elseif ($c['currency_code'] === 'AED') $cPrice = round($basePrice * 3.67, 2);
                if ((int)$c['id'] === $currentCountryId) {
                    $cPrice = $basePrice;
                }
                $insPcp->execute([$productId, $c['id'], $cPrice, ((int)$c['id'] === $currentCountryId ? $discountPrice : null), ((int)$c['id'] === $currentCountryId ? $discStart : null), ((int)$c['id'] === $currentCountryId ? $discEnd : null), $stockQty, $threshold]);
            }

            // Gallery images & color assignments
            $insImg = $db->prepare("INSERT INTO product_images (product_id, image_url, alt_text, color_name, sort_order) VALUES (?, ?, ?, ?, ?)");
            $insImg->execute([$productId, $primaryImage, $primaryAlt, $primaryColor, 0]);

            $order = 1;
            // Insert color-dedicated photos (multiple photos per color supported)
            if (!empty($uploadedColorPhotosByRow)) {
                foreach ($uploadedColorPhotosByRow as $rIdx => $paths) {
                    $cTag = !empty($colorNamesMap[$rIdx]) ? trim($colorNamesMap[$rIdx]) : null;
                    foreach ($paths as $imgPath) {
                        if ($imgPath === $primaryImage) continue;
                        $insImg->execute([$productId, $imgPath, $title . ' - ' . ($cTag ?: 'Color ' . $order), $cTag, $order]);
                        $order++;
                    }
                }
            }

            // Gallery images support
            if (!empty($uploadedGallery)) {
                foreach ($uploadedGallery as $idx => $imgPath) {
                    if ($imgPath === $primaryImage) continue;
                    $colorTag = !empty($galleryColors[$idx]) ? trim($galleryColors[$idx]) : null;
                    $angleTag = !empty($galleryAngles[$idx]) ? trim($galleryAngles[$idx]) : ($colorTag ?: 'Angle ' . $order);
                    $insImg->execute([$productId, $imgPath, $title . ' - ' . $angleTag, $colorTag, $order]);
                    $order++;
                }
            }

            $db->commit();
            AuditLogger::log(Auth::id(), 'create_product', 'products', $productId, ['title' => $title, 'sku' => $sku]);
            flash('admin_success', "Product '{$title}' successfully published to the catalog!");
            if (!empty($uploadErrors)) {
                flash('admin_error', 'Some photos could not be uploaded: ' . implode(' | ', $uploadErrors));
            }
            } catch (\Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                flash('admin_error', 'Product creation failed: ' . $e->getMessage());
            }
            
            $defaultRedirect = Auth::isSuperAdmin() ? 'superadmin/products' : ('admin/products?country_id=' . $currentCountryId);
            $redirectTarget = !empty($_POST['redirect_route']) ? $_POST['redirect_route'] : $defaultRedirect;
            redirect($redirectTarget);
        }

        // GET: Dedicated Product Create Page
        $currentCountryId = isset($_GET['country_id']) ? (int)$_GET['country_id'] : (int)(Auth::getPermittedCountryIds()[0] ?? 1);
        if (!Auth::isSuperAdmin()) {
            Auth::enforceCountryAccess($currentCountryId);
        }
        $permittedIds = Auth::getPermittedCountryIds();
        $inPerm = implode(',', array_fill(0, count($permittedIds), '?'));
        $pStmt = $db->prepare("SELECT * FROM countries WHERE id IN ($inPerm) ORDER BY name ASC");
        $pStmt->execute($permittedIds);
        $permittedCountries = $pStmt->fetchAll();

        $ccStmt = $db->prepare("SELECT * FROM countries WHERE id = ?");
        $ccStmt->execute([$currentCountryId]);
        $currentCountry = $ccStmt->fetch() ?: $permittedCountries[0];

        $categories = $db->query("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order ASC, name ASC")->fetchAll();
        require __DIR__ . '/app/views/admin/product_create.php';
        break;

    case 'superadmin/products/edit':
    case 'admin/products/edit':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("Security token mismatch.");
            $productId = (int)($_POST['product_id'] ?? 0);
            $currentCountryId = (int)($_POST['country_id'] ?? 1);
            if (!Auth::isSuperAdmin()) {
                Auth::enforceCountryAccess($currentCountryId);
            }

            $stmt = $db->prepare("SELECT * FROM products WHERE id = ?");
            $stmt->execute([$productId]);
            $product = $stmt->fetch();
            if (!$product) {
                flash('admin_error', 'Product not found.');
                $defaultRedirect = Auth::isSuperAdmin() ? 'superadmin/products' : ('admin/products?country_id=' . $currentCountryId);
                redirect(!empty($_POST['redirect_route']) ? $_POST['redirect_route'] : $defaultRedirect);
            }

            $title = trim($_POST['title'] ?? $product['title']);
            $slug = slugify(trim($_POST['slug'] ?? '') ?: $title);
            $sku = strtoupper(trim($_POST['sku'] ?? $product['sku']));
            $categoryId = (int)($_POST['category_id'] ?? $product['category_id']);
            $leatherType = trim($_POST['leather_type'] ?? ($product['leather_type'] ?? 'Full-Grain Artisan Leather'));
            $hardwareFinish = trim($_POST['hardware_finish'] ?? ($product['hardware_finish'] ?? 'Antique Brass'));
            $sizes = trim($_POST['sizes'] ?? ($product['sizes'] ?? 'S, M, L, XL, XXL'));
            $color = trim($_POST['color'] ?? $product['color']);
            $allActiveColors = [];
            $deletedIds = $_POST['delete_image_ids'] ?? [];

            if (!empty($_POST['existing_color_name']) && is_array($_POST['existing_color_name'])) {
                foreach ($_POST['existing_color_name'] as $imgId => $cName) {
                    if (!in_array((string)$imgId, array_map('strval', $deletedIds)) && trim($cName)) {
                        $allActiveColors[] = trim($cName);
                    }
                }
            }
            if (!empty($_POST['new_color_names']) && is_array($_POST['new_color_names'])) {
                foreach ($_POST['new_color_names'] as $cName) {
                    if (trim($cName)) {
                        $allActiveColors[] = trim($cName);
                    }
                }
            }
            if (!empty($allActiveColors)) {
                $color = implode(', ', array_unique($allActiveColors));
            }
            $dimensions = trim($_POST['dimensions'] ?? $product['dimensions']);
            $shortDesc = trim($_POST['short_description'] ?? $product['short_description']);
            $detailedDesc = trim($_POST['detailed_description'] ?? $product['detailed_description']);
            $careInstructions = trim($_POST['care_instructions'] ?? $product['care_instructions']);
            $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
            $isBestseller = isset($_POST['is_bestseller']) ? 1 : 0;
            $isNewArrival = isset($_POST['is_new_arrival']) ? 1 : 0;
            $status = in_array($_POST['status'] ?? '', ['published', 'draft', 'archived']) ? $_POST['status'] : $product['status'];

            $primaryImage = $product['primary_image'];
            if (isset($_FILES['primary_image']) && $_FILES['primary_image']['error'] === UPLOAD_ERR_OK) {
                $uploaded = upload_image_file($_FILES['primary_image'], 'products');
                if ($uploaded) {
                    $primaryImage = $uploaded;
                }
            }

            // Personalization Config
            $hasPersonalization = isset($_POST['has_personalization']) ? 1 : 0;
            $personalizationConfig = null;
            if ($hasPersonalization) {
                $pConfigData = [
                    'title' => trim($_POST['personalization_title'] ?? 'Personalization / Add-On') ?: 'Personalization / Add-On',
                    'description' => trim($_POST['personalization_description'] ?? 'Custom personalization and bespoke foil stamping.') ?: 'Custom personalization and bespoke foil stamping.',
                    'options' => array_values(array_filter(array_map('trim', explode(',', $_POST['personalization_options'] ?? '24k Gold Hot Foil, Blind Debossed Heat Stamp, Silver Foil Stamp')))),
                    'price' => (float)($_POST['personalization_price'] ?? 0.0)
                ];
                $personalizationConfig = json_encode($pConfigData);
            }

            // Update master product
            $upProd = $db->prepare("UPDATE products SET title = ?, slug = ?, sku = ?, category_id = ?, leather_type = ?, hardware_finish = ?, color = ?, sizes = ?, dimensions = ?, short_description = ?, detailed_description = ?, care_instructions = ?, has_personalization = ?, personalization_config = ?, primary_image = ?, is_featured = ?, is_bestseller = ?, is_new_arrival = ?, status = ? WHERE id = ?");
            $upProd->execute([$title, $slug, $sku, $categoryId, $leatherType, $hardwareFinish, $color, $sizes, $dimensions, $shortDesc, $detailedDesc, $careInstructions, $hasPersonalization, $personalizationConfig, $primaryImage, $isFeatured, $isBestseller, $isNewArrival, $status, $productId]);

            // Update country pricing & stock for current country
            if (isset($_POST['original_price'])) {
                $origPrice = (float)$_POST['original_price'];
                $sellPrice = !empty($_POST['selling_price']) ? (float)$_POST['selling_price'] : (!empty($_POST['discount_price']) ? (float)$_POST['discount_price'] : null);
                $discPrice = ($sellPrice !== null && $sellPrice < $origPrice) ? $sellPrice : null;
                $discStart = !empty($_POST['discount_start_date']) ? $_POST['discount_start_date'] : null;
                $discEnd = !empty($_POST['discount_end_date']) ? $_POST['discount_end_date'] : null;
                $stockQty = (int)($_POST['stock_quantity'] ?? 0);
                $threshold = (int)($_POST['low_stock_threshold'] ?? 5);
                $isAvailable = isset($_POST['is_available']) ? 1 : 1;

                $upPcp = $db->prepare("INSERT INTO product_country_pricing (product_id, country_id, original_price, discount_price, discount_start_date, discount_end_date, stock_quantity, low_stock_threshold, is_available) 
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) 
                                       ON DUPLICATE KEY UPDATE original_price = VALUES(original_price), discount_price = VALUES(discount_price), discount_start_date = VALUES(discount_start_date), discount_end_date = VALUES(discount_end_date), stock_quantity = VALUES(stock_quantity), low_stock_threshold = VALUES(low_stock_threshold), is_available = VALUES(is_available)");
                $upPcp->execute([$productId, $currentCountryId, $origPrice, $discPrice, $discStart, $discEnd, $stockQty, $threshold, $isAvailable]);
            }

            // 1. Delete removed photos
            if (!empty($deletedIds) && is_array($deletedIds)) {
                $delStmt = $db->prepare("DELETE FROM product_images WHERE id = ? AND product_id = ?");
                foreach ($deletedIds as $dId) {
                    $delStmt->execute([(int)$dId, $productId]);
                }
            }

            // Update sort order and alt text on existing images
            if (!empty($_POST['existing_image_sort']) && is_array($_POST['existing_image_sort'])) {
                $upImgSort = $db->prepare("UPDATE product_images SET sort_order = ? WHERE id = ? AND product_id = ?");
                foreach ($_POST['existing_image_sort'] as $imgId => $sOrd) {
                    $upImgSort->execute([(int)$sOrd, (int)$imgId, $productId]);
                }
            }
            if (!empty($_POST['existing_image_alt']) && is_array($_POST['existing_image_alt'])) {
                $upImgAlt = $db->prepare("UPDATE product_images SET alt_text = ? WHERE id = ? AND product_id = ?");
                foreach ($_POST['existing_image_alt'] as $imgId => $aTxt) {
                    $upImgAlt->execute([trim($aTxt), (int)$imgId, $productId]);
                }
            }

            // 2. Update color names on existing images
            if (!empty($_POST['existing_color_name']) && is_array($_POST['existing_color_name'])) {
                $upImgColor = $db->prepare("UPDATE product_images SET color_name = ? WHERE id = ? AND product_id = ?");
                foreach ($_POST['existing_color_name'] as $imgId => $cName) {
                    if (!in_array((string)$imgId, array_map('strval', $deletedIds))) {
                        $cVal = trim($cName) ?: null;
                        $upImgColor->execute([$cVal, (int)$imgId, $productId]);
                    }
                }
            }
            if (!empty($_POST['existing_image_color']) && is_array($_POST['existing_image_color'])) {
                $upImgColor = $db->prepare("UPDATE product_images SET color_name = ? WHERE id = ? AND product_id = ?");
                foreach ($_POST['existing_image_color'] as $imgId => $cName) {
                    $cVal = trim($cName) ?: null;
                    $upImgColor->execute([$cVal, (int)$imgId, $productId]);
                }
            }

            $uploadErrors = [];

            // 3. Replace existing photos if new file was selected
            if (isset($_FILES['replace_color_photo']) && is_array($_FILES['replace_color_photo']['name'])) {
                $upImgUrl = $db->prepare("UPDATE product_images SET image_url = ? WHERE id = ? AND product_id = ?");
                foreach ($_FILES['replace_color_photo']['name'] as $imgId => $rName) {
                    if (!empty($rName) && ($_FILES['replace_color_photo']['error'][$imgId] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $singleFile = [
                            'name'     => $_FILES['replace_color_photo']['name'][$imgId],
                            'type'     => $_FILES['replace_color_photo']['type'][$imgId],
                            'tmp_name' => $_FILES['replace_color_photo']['tmp_name'][$imgId],
                            'error'    => $_FILES['replace_color_photo']['error'][$imgId],
                            'size'     => $_FILES['replace_color_photo']['size'][$imgId],
                        ];
                        $rRes = upload_image_file_with_error($singleFile, 'products');
                        if ($rRes['path']) {
                            $upImgUrl->execute([$rRes['path'], (int)$imgId, $productId]);
                        } elseif ($rRes['error']) {
                            $uploadErrors[] = $rRes['error'];
                        }
                    }
                }
            }

            // 4. Upload any new dedicated color photos (multiple photos per color supported)
            if (isset($_FILES['new_color_photos'])) {
                $ncRes = upload_nested_color_images('new_color_photos', 'products');
                $uploadErrors = array_merge($uploadErrors, $ncRes['errors']);
                $newNames = $_POST['new_color_names'] ?? [];
                $insImg = $db->prepare("INSERT INTO product_images (product_id, image_url, alt_text, color_name, sort_order) VALUES (?, ?, ?, ?, ?)");
                
                $maxStmt = $db->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = ?");
                $maxStmt->execute([$productId]);
                $currMax = (int)$maxStmt->fetchColumn();

                foreach ($ncRes['by_row'] as $rIdx => $paths) {
                    $cTag = !empty($newNames[$rIdx]) ? trim($newNames[$rIdx]) : null;
                    foreach ($paths as $imgPath) {
                        $currMax++;
                        $insImg->execute([$productId, $imgPath, $title . ' - ' . ($cTag ?: 'Variant'), $cTag, $currMax]);
                    }
                }
            }

            // 5. Additional multi-angle gallery photos support
            if (isset($_FILES['gallery_images'])) {
                $gRes = upload_multiple_images_detailed('gallery_images', 'products');
                $uploadErrors = array_merge($uploadErrors, $gRes['errors']);
                $newGalleryColors = $_POST['gallery_colors'] ?? [];
                $newGalleryAngles = $_POST['gallery_angles'] ?? [];
                $insImg = $db->prepare("INSERT INTO product_images (product_id, image_url, alt_text, color_name, sort_order) VALUES (?, ?, ?, ?, ?)");
                
                $maxStmt = $db->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = ?");
                $maxStmt->execute([$productId]);
                $currMax = (int)$maxStmt->fetchColumn();

                foreach ($gRes['uploaded'] as $idx => $imgPath) {
                    $currMax++;
                    $cTag = !empty($newGalleryColors[$idx]) ? trim($newGalleryColors[$idx]) : null;
                    $aTag = !empty($newGalleryAngles[$idx]) ? trim($newGalleryAngles[$idx]) : ($cTag ?: 'Gallery');
                    $insImg->execute([$productId, $imgPath, $title . ' - ' . $aTag, $cTag, $currMax]);
                }
            }

            // 6. Sync Primary Image if explicitly chosen or if old primary image was deleted
            if (!empty($_POST['set_primary_image_id'])) {
                $primId = (int)$_POST['set_primary_image_id'];
                if (!in_array((string)$primId, array_map('strval', $deletedIds))) {
                    $pUrlStmt = $db->prepare("SELECT image_url FROM product_images WHERE id = ? AND product_id = ? LIMIT 1");
                    $pUrlStmt->execute([$primId, $productId]);
                    $chosenUrl = $pUrlStmt->fetchColumn();
                    if ($chosenUrl) {
                        $db->prepare("UPDATE products SET primary_image = ? WHERE id = ?")->execute([$chosenUrl, $productId]);
                    }
                }
            } else {
                // If current primary_image is no longer in remaining product_images and user didn't upload a new primary_image, promote first remaining photo
                $remStmt = $db->prepare("SELECT image_url FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
                $remStmt->execute([$productId]);
                $remUrls = $remStmt->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($remUrls) && !in_array($primaryImage, $remUrls)) {
                    $db->prepare("UPDATE products SET primary_image = ? WHERE id = ?")->execute([$remUrls[0], $productId]);
                }
            }

            AuditLogger::log(Auth::id(), 'update_product', 'products', $productId, ['title' => $title]);
            flash('admin_success', "Product '{$title}' updated successfully!");
            if (!empty($uploadErrors)) {
                flash('admin_error', 'Some photos could not be uploaded: ' . implode(' | ', $uploadErrors));
            }

            $defaultRedirect = Auth::isSuperAdmin() ? 'superadmin/products' : ('admin/products?country_id=' . $currentCountryId);
            $redirectTarget = !empty($_POST['redirect_route']) ? $_POST['redirect_route'] : $defaultRedirect;
            redirect($redirectTarget);
        }

        // GET: Dedicated Product Edit Page
        $productId = (int)($_GET['id'] ?? 0);
        $stmt = $db->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product) {
            flash('admin_error', 'Product not found.');
            redirect('admin/products');
        }

        $currentCountryId = isset($_GET['country_id']) ? (int)$_GET['country_id'] : (int)(Auth::getPermittedCountryIds()[0] ?? 1);
        if (!Auth::isSuperAdmin()) {
            Auth::enforceCountryAccess($currentCountryId);
        }
        $permittedIds = Auth::getPermittedCountryIds();
        $inPerm = implode(',', array_fill(0, count($permittedIds), '?'));
        $pStmt = $db->prepare("SELECT * FROM countries WHERE id IN ($inPerm) ORDER BY name ASC");
        $pStmt->execute($permittedIds);
        $permittedCountries = $pStmt->fetchAll();

        $ccStmt = $db->prepare("SELECT * FROM countries WHERE id = ?");
        $ccStmt->execute([$currentCountryId]);
        $currentCountry = $ccStmt->fetch() ?: $permittedCountries[0];

        // Fetch pricing for this country
        $pcpStmt = $db->prepare("SELECT * FROM product_country_pricing WHERE product_id = ? AND country_id = ?");
        $pcpStmt->execute([$productId, $currentCountryId]);
        $pricing = $pcpStmt->fetch() ?: [
            'original_price' => 0,
            'discount_price' => null,
            'discount_start_date' => null,
            'discount_end_date' => null,
            'stock_quantity' => 0,
            'low_stock_threshold' => 5,
            'is_available' => 1
        ];

        // Fetch gallery images
        $imgStmt = $db->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
        $imgStmt->execute([$productId]);
        $galleryImages = $imgStmt->fetchAll();

        $categories = $db->query("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order ASC, name ASC")->fetchAll();
        require __DIR__ . '/app/views/admin/product_edit.php';
        break;

    case 'superadmin/products/delete':
    case 'admin/products/delete':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $currentCountryId = (int)($_POST['country_id'] ?? 1);
            if (!Auth::isSuperAdmin()) {
                Auth::enforceCountryAccess($currentCountryId);
            }
            $defaultRedirect = Auth::isSuperAdmin() ? 'superadmin/products' : ('admin/products?country_id=' . $currentCountryId);
            $redirectTarget = !empty($_POST['redirect_route']) ? $_POST['redirect_route'] : $defaultRedirect;

            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                flash('admin_error', 'Session security token expired. Please try deleting the product again.');
                redirect($redirectTarget);
            }
            $productId = (int)($_POST['product_id'] ?? 0);
            if ($productId <= 0) {
                flash('admin_error', 'Invalid product selected for deletion.');
                redirect($redirectTarget);
            }

            $stmt = $db->prepare("SELECT title, primary_image FROM products WHERE id = ?");
            $stmt->execute([$productId]);
            $prodRow = $stmt->fetch();
            if (!$prodRow) {
                flash('admin_error', 'Product already deleted or not found.');
                redirect($redirectTarget);
            }
            $title = $prodRow['title'] ?: 'Product';

            // Collect image paths before deleting DB rows so orphan uploaded files can be cleaned from disk
            $imgPathsStmt = $db->prepare("SELECT image_url FROM product_images WHERE product_id = ?");
            $imgPathsStmt->execute([$productId]);
            $candidateFiles = $imgPathsStmt->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($prodRow['primary_image'])) {
                $candidateFiles[] = $prodRow['primary_image'];
            }
            $candidateFiles = array_unique(array_filter($candidateFiles));

            try {
                $db->beginTransaction();
                $db->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$productId]);
                $db->prepare("DELETE FROM product_country_pricing WHERE product_id = ?")->execute([$productId]);
                $db->prepare("DELETE FROM wishlists WHERE product_id = ?")->execute([$productId]);
                $db->prepare("DELETE FROM product_reviews WHERE product_id = ?")->execute([$productId]);
                $db->prepare("UPDATE order_items SET product_id = NULL WHERE product_id = ?")->execute([$productId]);
                $db->prepare("DELETE FROM products WHERE id = ?")->execute([$productId]);
                $db->commit();

                // Remove orphan uploaded files (only generated img_* files inside assets/images/products/)
                foreach ($candidateFiles as $relPath) {
                    if (str_starts_with($relPath, 'assets/images/products/img_')) {
                        $chkRef = $db->prepare("SELECT (SELECT COUNT(*) FROM products WHERE primary_image = ?) + (SELECT COUNT(*) FROM product_images WHERE image_url = ?)");
                        $chkRef->execute([$relPath, $relPath]);
                        if ((int)$chkRef->fetchColumn() === 0) {
                            $fullPath = __DIR__ . '/' . $relPath;
                            if (file_exists($fullPath) && is_file($fullPath)) {
                                @unlink($fullPath);
                            }
                        }
                    }
                }

                AuditLogger::log(Auth::id(), 'delete_product', 'products', $productId, ['title' => $title]);
                flash('admin_success', "Product '{$title}' permanently removed from catalog.");
            } catch (\Throwable $ex) {
                if ($db->inTransaction()) $db->rollBack();
                flash('admin_error', "Error deleting product: " . $ex->getMessage());
            }

            redirect($redirectTarget);
        }
        break;

    case 'admin/products/delete-image':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $imageId = (int)($_POST['image_id'] ?? 0);
            $productId = (int)($_POST['product_id'] ?? 0);
            $currentCountryId = (int)($_POST['country_id'] ?? 1);
            if (!Auth::isSuperAdmin()) {
                Auth::enforceCountryAccess($currentCountryId);
            }

            $db->prepare("DELETE FROM product_images WHERE id = ? AND product_id = ?")->execute([$imageId, $productId]);
            AuditLogger::log(Auth::id(), 'delete_product_image', 'product_images', $imageId, ['product_id' => $productId]);
            flash('admin_success', 'Gallery photo removed.');

            $defaultRedirect = Auth::isSuperAdmin() ? 'superadmin/products' : ('admin/products?country_id=' . $currentCountryId);
            $redirectTarget = !empty($_POST['redirect_route']) ? $_POST['redirect_route'] : $defaultRedirect;
            redirect($redirectTarget);
        }
        break;

    case 'admin/products/update-pricing':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $countryId = (int)($_POST['country_id'] ?? 0);
            $productId = (int)($_POST['product_id'] ?? 0);

            Auth::enforceCountryAccess($countryId);

            $originalPrice = (float)($_POST['original_price'] ?? 0);
            $discountPrice = !empty($_POST['discount_price']) ? (float)$_POST['discount_price'] : null;
            $startDate = !empty($_POST['discount_start_date']) ? $_POST['discount_start_date'] : null;
            $endDate = !empty($_POST['discount_end_date']) ? $_POST['discount_end_date'] : null;
            $stock = (int)($_POST['stock_quantity'] ?? 0);
            $threshold = (int)($_POST['low_stock_threshold'] ?? 5);
            $isAvailable = isset($_POST['is_available']) ? 1 : 0;

            $stmt = $db->prepare("UPDATE product_country_pricing 
                                  SET original_price = ?, discount_price = ?, discount_start_date = ?, discount_end_date = ?, stock_quantity = ?, low_stock_threshold = ?, is_available = ? 
                                  WHERE product_id = ? AND country_id = ?");
            $stmt->execute([$originalPrice, $discountPrice, $startDate, $endDate, $stock, $threshold, $isAvailable, $productId, $countryId]);

            AuditLogger::log(Auth::id(), 'update_pricing', 'product_country_pricing', $productId, ['country_id' => $countryId, 'price' => $originalPrice, 'discount' => $discountPrice]);
            flash('admin_success', 'Regional pricing and stock levels successfully updated.');
            redirect('admin/products?country_id=' . $countryId);
        }
        break;

    // ---------------------------------------------------------------------
    // CATEGORY CRUD ACTIONS (COUNTRY ADMIN & SUPER ADMIN)
    // ---------------------------------------------------------------------
    case 'superadmin/categories':
    case 'admin/categories':
        if (Auth::isSuperAdmin() && $route === 'admin/categories') {
            redirect('superadmin/categories');
        }
        if (!Auth::isCountryAdmin()) redirect('admin');
        $catSql = "SELECT c.*, COUNT(p.id) as product_count 
                   FROM categories c 
                   LEFT JOIN products p ON c.id = p.category_id 
                   GROUP BY c.id 
                   ORDER BY c.sort_order ASC, c.name ASC";
        $categories = $db->query($catSql)->fetchAll();
        require __DIR__ . '/app/views/admin/categories.php';
        break;

    case 'superadmin/categories/create':
    case 'admin/categories/create':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF validation error.");
            $name = trim($_POST['name'] ?? '');
            if (empty($name)) {
                flash('admin_error', 'Category Name is required.');
                redirect(Auth::isSuperAdmin() ? 'superadmin/categories' : 'admin/categories');
            }
            $slug = slugify(trim($_POST['slug'] ?? '') ?: $name);
            $description = trim($_POST['description'] ?? '');
            $sortOrder = (int)($_POST['sort_order'] ?? 0);
            $status = in_array($_POST['status'] ?? '', ['active', 'inactive']) ? $_POST['status'] : 'active';

            $check = $db->prepare("SELECT id FROM categories WHERE slug = ? LIMIT 1");
            $check->execute([$slug]);
            if ($check->fetch()) {
                $slug .= '-' . time();
            }

            $imageUrl = null;
            if (isset($_FILES['category_image']) && $_FILES['category_image']['error'] === UPLOAD_ERR_OK) {
                $imageUrl = upload_image_file($_FILES['category_image'], 'categories');
            }

            $stmt = $db->prepare("INSERT INTO categories (name, slug, description, image_url, sort_order, status) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $slug, $description, $imageUrl, $sortOrder, $status]);
            $newCatId = (int)$db->lastInsertId();

            AuditLogger::log(Auth::id(), 'create_category', 'categories', $newCatId, ['name' => $name, 'slug' => $slug]);
            flash('admin_success', "Category '{$name}' successfully created.");
            redirect(Auth::isSuperAdmin() ? 'superadmin/categories' : 'admin/categories');
        }
        break;

    case 'superadmin/categories/edit':
    case 'admin/categories/edit':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF validation error.");
            $catId = (int)($_POST['category_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $slug = slugify(trim($_POST['slug'] ?? '') ?: $name);
            $description = trim($_POST['description'] ?? '');
            $sortOrder = (int)($_POST['sort_order'] ?? 0);
            $status = in_array($_POST['status'] ?? '', ['active', 'inactive']) ? $_POST['status'] : 'active';

            $exStmt = $db->prepare("SELECT * FROM categories WHERE id = ?");
            $exStmt->execute([$catId]);
            $existing = $exStmt->fetch();
            if (!$existing) {
                flash('admin_error', 'Category not found.');
                redirect(Auth::isSuperAdmin() ? 'superadmin/categories' : 'admin/categories');
            }

            $check = $db->prepare("SELECT id FROM categories WHERE slug = ? AND id != ? LIMIT 1");
            $check->execute([$slug, $catId]);
            if ($check->fetch()) {
                $slug .= '-' . time();
            }

            $imageUrl = $existing['image_url'];
            if (isset($_FILES['category_image']) && $_FILES['category_image']['error'] === UPLOAD_ERR_OK) {
                $uploaded = upload_image_file($_FILES['category_image'], 'categories');
                if ($uploaded) {
                    $imageUrl = $uploaded;
                }
            }

            $stmt = $db->prepare("UPDATE categories SET name = ?, slug = ?, description = ?, image_url = ?, sort_order = ?, status = ? WHERE id = ?");
            $stmt->execute([$name, $slug, $description, $imageUrl, $sortOrder, $status, $catId]);

            AuditLogger::log(Auth::id(), 'update_category', 'categories', $catId, ['name' => $name, 'slug' => $slug]);
            flash('admin_success', "Category '{$name}' successfully updated.");
            redirect(Auth::isSuperAdmin() ? 'superadmin/categories' : 'admin/categories');
        }
        break;

    case 'superadmin/categories/delete':
    case 'admin/categories/delete':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF validation error.");
            $catId = (int)($_POST['category_id'] ?? 0);

            $chkStmt = $db->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
            $chkStmt->execute([$catId]);
            $pCount = (int)$chkStmt->fetchColumn();

            if ($pCount > 0) {
                flash('admin_error', "Cannot delete category: {$pCount} products are currently assigned to this category. Please reassign those products first.");
                redirect(Auth::isSuperAdmin() ? 'superadmin/categories' : 'admin/categories');
            }

            $db->prepare("DELETE FROM categories WHERE id = ?")->execute([$catId]);
            AuditLogger::log(Auth::id(), 'delete_category', 'categories', $catId);
            flash('admin_success', "Category permanently deleted.");
            redirect(Auth::isSuperAdmin() ? 'superadmin/categories' : 'admin/categories');
        }
        break;

    case 'superadmin/orders/update-status':
    case 'admin/orders/update-status':
        if (!Auth::isCountryAdmin()) redirect('admin');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $orderId = (int)($_POST['order_id'] ?? 0);
            $countryId = (int)($_POST['country_id'] ?? 0);

            // Strict country scoping check (only for regional admins)
            if (!Auth::isSuperAdmin()) {
                Auth::enforceCountryAccess($countryId);
            }

            $orderStatus = $_POST['order_status'] ?? 'placed';
            $paymentStatus = $_POST['payment_status'] ?? 'pending';
            $carrier = trim($_POST['shipping_carrier'] ?? '');
            $trackingNum = trim($_POST['tracking_number'] ?? '');
            $trackingUrl = trim($_POST['tracking_url'] ?? '');

            $stmt = $db->prepare("UPDATE orders SET order_status = ?, payment_status = ?, shipping_carrier = ?, tracking_number = ?, tracking_url = ? WHERE id = ? AND country_id = ?");
            $stmt->execute([$orderStatus, $paymentStatus, $carrier, $trackingNum, $trackingUrl, $orderId, $countryId]);

            AuditLogger::log(Auth::id(), 'update_order_status', 'orders', $orderId, ['status' => $orderStatus, 'tracking' => $trackingNum]);
            flash('admin_success', "Order #$orderId fulfillment status successfully updated.");
            redirect(Auth::isSuperAdmin() ? 'superadmin/orders' : ('admin/orders?country_id=' . $countryId));
        }
        break;

    case 'superadmin/coupons':
    case 'admin/coupons':
        if (Auth::isSuperAdmin() && $route === 'admin/coupons') {
            redirect('superadmin/coupons');
        }
        if (!Auth::isSuperAdmin() && $route === 'superadmin/coupons') {
            redirect('admin/coupons');
        }

        Auth::requireCountryAdmin();
        $permittedIds = Auth::getPermittedCountryIds();
        $allCountries = $db->query("SELECT * FROM countries ORDER BY name ASC")->fetchAll();
        $selectedCountryId = isset($_GET['country_id']) && !empty($_GET['country_id']) ? (int)$_GET['country_id'] : null;
        
        if ($selectedCountryId) {
            Auth::enforceCountryAccess($selectedCountryId);
        }

        $filterCountryName = '';
        if ($selectedCountryId) {
            foreach ($allCountries as $ac) {
                if ($ac['id'] == $selectedCountryId) {
                    $filterCountryName = $ac['name'];
                    break;
                }
            }
        }

        if (Auth::isSuperAdmin()) {
            $permittedCountries = $allCountries;
        } else {
            $inPerm = implode(',', array_fill(0, count($permittedIds), '?'));
            $pStmt = $db->prepare("SELECT * FROM countries WHERE id IN ($inPerm) ORDER BY name ASC");
            $pStmt->execute($permittedIds);
            $permittedCountries = $pStmt->fetchAll();
        }

        $sql = "SELECT cp.*, c.name as country_name, c.code as country_code, c.currency_symbol 
                FROM coupons cp 
                LEFT JOIN countries c ON cp.country_id = c.id 
                WHERE 1=1";
        $params = [];

        if (!Auth::isSuperAdmin()) {
            if (!empty($permittedIds)) {
                $inPerm = implode(',', array_fill(0, count($permittedIds), '?'));
                $sql .= " AND (cp.country_id IS NULL OR cp.country_id IN ($inPerm))";
                $params = array_merge($params, $permittedIds);
            } else {
                $sql .= " AND cp.country_id IS NULL";
            }
        }

        if ($selectedCountryId) {
            $sql .= " AND cp.country_id = ?";
            $params[] = $selectedCountryId;
        }

        $sql .= " ORDER BY cp.id DESC";
        $cpnStmt = $db->prepare($sql);
        $cpnStmt->execute($params);
        $coupons = $cpnStmt->fetchAll();

        require __DIR__ . '/app/views/admin/coupons.php';
        break;

    case 'superadmin/coupons/create':
    case 'admin/coupons/create':
        Auth::requireCountryAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                AuditLogger::log(Auth::id(), 'csrf_violation', 'coupons');
                die("CSRF Security Validation Failed.");
            }

            $code = strtoupper(trim($_POST['code'] ?? ''));
            $countryId = !empty($_POST['country_id']) ? (int)$_POST['country_id'] : null;
            $discType = $_POST['discount_type'] ?? 'percentage';
            $discVal = (float)($_POST['discount_value'] ?? 0);
            $minSpend = (float)($_POST['min_spend'] ?? 0);
            $usageLimit = (int)($_POST['usage_limit'] ?? 0);
            $validFrom = !empty($_POST['valid_from']) ? $_POST['valid_from'] : date('Y-m-d');
            $validUntil = !empty($_POST['valid_until']) ? $_POST['valid_until'] : null;

            if ($countryId) {
                Auth::enforceCountryAccess($countryId);
            } elseif (!Auth::isSuperAdmin()) {
                AuditLogger::log(Auth::id(), 'security_violation', 'coupons', null, ['message' => 'Country admin attempted to create global coupon']);
                die("Only Super Admin can create Global coupons.");
            }

            $targetRoute = Auth::isSuperAdmin() ? 'superadmin/coupons' : 'admin/coupons';

            if (empty($code) || $discVal <= 0) {
                flash('admin_error', 'Invalid coupon code or discount value.');
                redirect($targetRoute);
            }

            $chkStmt = $db->prepare("SELECT id FROM coupons WHERE code = ? AND (country_id = ? OR (country_id IS NULL AND ? IS NULL)) LIMIT 1");
            $chkStmt->execute([$code, $countryId, $countryId]);
            if ($chkStmt->fetch()) {
                flash('admin_error', "Coupon voucher code '$code' already exists for this market.");
                redirect($targetRoute);
            }

            $insStmt = $db->prepare("INSERT INTO coupons (code, country_id, discount_type, discount_value, min_spend, valid_from, valid_until, usage_limit, times_used, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'active')");
            $insStmt->execute([$code, $countryId, $discType, $discVal, $minSpend, $validFrom, $validUntil, $usageLimit]);
            $newCouponId = (int)$db->lastInsertId();

            AuditLogger::log(Auth::id(), 'create_coupon', 'coupons', $newCouponId, ['code' => $code, 'country_id' => $countryId, 'value' => $discVal]);
            flash('admin_success', "Coupon voucher '$code' created successfully.");
            
            $redirectUrl = Auth::isSuperAdmin() ? 'superadmin/coupons' : ('admin/coupons' . ($countryId ? '?country_id=' . $countryId : ''));
            redirect($redirectUrl);
        }
        break;

    case 'superadmin/coupons/toggle':
    case 'admin/coupons/toggle':
        Auth::requireCountryAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $cpnId = (int)($_POST['coupon_id'] ?? 0);

            $chkStmt = $db->prepare("SELECT * FROM coupons WHERE id = ?");
            $chkStmt->execute([$cpnId]);
            $coupon = $chkStmt->fetch();

            if ($coupon) {
                if ($coupon['country_id']) {
                    Auth::enforceCountryAccess((int)$coupon['country_id']);
                } elseif (!Auth::isSuperAdmin()) {
                    die("Access Denied to Global Coupon.");
                }

                $newStatus = ($coupon['status'] === 'active') ? 'inactive' : 'active';
                $db->prepare("UPDATE coupons SET status = ? WHERE id = ?")->execute([$newStatus, $cpnId]);
                AuditLogger::log(Auth::id(), 'toggle_coupon_status', 'coupons', $cpnId, ['status' => $newStatus]);
                flash('admin_success', "Coupon voucher status updated to '$newStatus'.");
            }
            $redirectUrl = Auth::isSuperAdmin() ? 'superadmin/coupons' : ('admin/coupons' . (!empty($coupon['country_id']) ? '?country_id=' . $coupon['country_id'] : ''));
            redirect($redirectUrl);
        }
        break;

    case 'superadmin/coupons/delete':
    case 'admin/coupons/delete':
        Auth::requireCountryAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $cpnId = (int)($_POST['coupon_id'] ?? 0);

            $chkStmt = $db->prepare("SELECT * FROM coupons WHERE id = ?");
            $chkStmt->execute([$cpnId]);
            $coupon = $chkStmt->fetch();

            if ($coupon) {
                if ($coupon['country_id']) {
                    Auth::enforceCountryAccess((int)$coupon['country_id']);
                } elseif (!Auth::isSuperAdmin()) {
                    die("Access Denied to Global Coupon.");
                }

                $db->prepare("DELETE FROM coupons WHERE id = ?")->execute([$cpnId]);
                AuditLogger::log(Auth::id(), 'delete_coupon', 'coupons', $cpnId, ['code' => $coupon['code']]);
                flash('admin_success', "Coupon voucher '{$coupon['code']}' permanently deleted.");
            }
            $redirectUrl = Auth::isSuperAdmin() ? 'superadmin/coupons' : ('admin/coupons' . (!empty($coupon['country_id']) ? '?country_id=' . $coupon['country_id'] : ''));
            redirect($redirectUrl);
        }
        break;

    case 'superadmin/reviews':
    case 'admin/reviews':
        if (Auth::isSuperAdmin() && $route === 'admin/reviews') {
            redirect('superadmin/reviews');
        }
        if (!Auth::isSuperAdmin() && $route === 'superadmin/reviews') {
            redirect('admin/reviews');
        }

        Auth::requireCountryAdmin();
        $permittedIds = Auth::getPermittedCountryIds();
        $allCountries = $db->query("SELECT * FROM countries ORDER BY name ASC")->fetchAll();
        $selectedCountryId = isset($_GET['country_id']) && !empty($_GET['country_id']) ? (int)$_GET['country_id'] : null;
        $statusFilter = $_GET['status'] ?? 'all';

        if ($selectedCountryId) {
            Auth::enforceCountryAccess($selectedCountryId);
        }

        $filterCountryName = '';
        if ($selectedCountryId) {
            foreach ($allCountries as $ac) {
                if ($ac['id'] == $selectedCountryId) {
                    $filterCountryName = $ac['name'];
                    break;
                }
            }
        }

        if (Auth::isSuperAdmin()) {
            $permittedCountries = $allCountries;
        } else {
            $inPerm = implode(',', array_fill(0, count($permittedIds), '?'));
            $pStmt = $db->prepare("SELECT * FROM countries WHERE id IN ($inPerm) ORDER BY name ASC");
            $pStmt->execute($permittedIds);
            $permittedCountries = $pStmt->fetchAll();
        }

        $countSql = "SELECT 
                        COUNT(*) as total,
                        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
                        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
                        AVG(rating) as avg_rating
                     FROM product_reviews WHERE 1=1";
        $countParams = [];
        if (!Auth::isSuperAdmin() && !empty($permittedIds)) {
            $inPerm = implode(',', array_fill(0, count($permittedIds), '?'));
            $countSql .= " AND country_id IN ($inPerm)";
            $countParams = $permittedIds;
        }
        $cStmt = $db->prepare($countSql);
        $cStmt->execute($countParams);
        $statusCounts = $cStmt->fetch();

        $sql = "SELECT pr.*, p.title as product_title, p.sku, p.primary_image as product_image,
                       COALESCE(NULLIF(pr.reviewer_name, ''), u.full_name) as user_name, u.email as user_email,
                       COALESCE(NULLIF(pr.reviewer_location, ''), c.name) as display_location,
                       c.name as country_name, c.code as country_code
                FROM product_reviews pr
                JOIN products p ON pr.product_id = p.id
                JOIN users u ON pr.user_id = u.id
                JOIN countries c ON pr.country_id = c.id
                WHERE 1=1";
        $params = [];

        if (!Auth::isSuperAdmin() && !empty($permittedIds)) {
            $inPerm = implode(',', array_fill(0, count($permittedIds), '?'));
            $sql .= " AND pr.country_id IN ($inPerm)";
            $params = array_merge($params, $permittedIds);
        }

        if ($selectedCountryId) {
            $sql .= " AND pr.country_id = ?";
            $params[] = $selectedCountryId;
        }

        if ($statusFilter !== 'all' && in_array($statusFilter, ['pending', 'approved', 'rejected'])) {
            $sql .= " AND pr.status = ?";
            $params[] = $statusFilter;
        }

        $sql .= " ORDER BY pr.id DESC";
        $rStmt = $db->prepare($sql);
        $rStmt->execute($params);
        $reviews = $rStmt->fetchAll();

        $reviewProducts = $db->query("SELECT id, title, sku FROM products ORDER BY title ASC")->fetchAll();

        require __DIR__ . '/app/views/admin/reviews.php';
        break;

    case 'superadmin/reviews/create':
    case 'admin/reviews/create':
        Auth::requireCountryAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $productId = (int)($_POST['product_id'] ?? 0);
            $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
            $status = $_POST['status'] ?? 'approved';
            if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
                $status = 'approved';
            }
            $reviewerName = trim($_POST['reviewer_name'] ?? '');
            $reviewerLocation = trim($_POST['reviewer_location'] ?? '');
            $title = trim($_POST['review_title'] ?? '');
            $body = trim($_POST['review_body'] ?? '');

            $targetCountryId = (int)($_POST['country_id'] ?? 0);
            if (Auth::isSuperAdmin()) {
                if (!$targetCountryId) {
                    $targetCountryId = (int)($db->query("SELECT id FROM countries WHERE is_active = 1 ORDER BY (code = 'IN') DESC, id ASC LIMIT 1")->fetchColumn() ?: 1);
                }
            } else {
                $permittedIds = Auth::permittedCountryIds();
                if ($targetCountryId && in_array($targetCountryId, $permittedIds, true)) {
                    Auth::enforceCountryAccess($targetCountryId);
                } else {
                    $targetCountryId = (int)($permittedIds[0] ?? 1);
                }
            }

            $chkProd = $db->prepare("SELECT id FROM products WHERE id = ? LIMIT 1");
            $chkProd->execute([$productId]);
            if (!$chkProd->fetchColumn() || $title === '' || $body === '') {
                flash('admin_error', 'Please select a valid product and fill in both review title and message.');
                redirect(Auth::isSuperAdmin() ? 'superadmin/reviews' : 'admin/reviews');
            }

            $ins = $db->prepare("INSERT INTO product_reviews (product_id, user_id, country_id, reviewer_name, reviewer_location, rating, review_title, review_body, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $ins->execute([
                $productId,
                (int)Auth::id(),
                $targetCountryId,
                $reviewerName !== '' ? mb_substr($reviewerName, 0, 120) : null,
                $reviewerLocation !== '' ? mb_substr($reviewerLocation, 0, 100) : null,
                $rating,
                mb_substr($title, 0, 150),
                $body,
                $status
            ]);
            $newRevId = (int)$db->lastInsertId();
            AuditLogger::log(Auth::id(), 'create_review', 'product_reviews', $newRevId, ['product_id' => $productId, 'rating' => $rating, 'status' => $status]);
            flash('admin_success', 'New customer review added and synced with the storefront.');
            redirect(Auth::isSuperAdmin() ? 'superadmin/reviews' : 'admin/reviews');
        }
        break;

    case 'superadmin/reviews/edit':
    case 'admin/reviews/edit':
        Auth::requireCountryAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $revId = (int)($_POST['review_id'] ?? 0);
            $chkStmt = $db->prepare("SELECT * FROM product_reviews WHERE id = ?");
            $chkStmt->execute([$revId]);
            $review = $chkStmt->fetch();

            if (!$review) {
                flash('admin_error', 'Review not found.');
                redirect(Auth::isSuperAdmin() ? 'superadmin/reviews' : 'admin/reviews');
            }

            if (!Auth::isSuperAdmin()) {
                Auth::enforceCountryAccess((int)$review['country_id']);
            }

            $productId = (int)($_POST['product_id'] ?? $review['product_id']);
            $rating = max(1, min(5, (int)($_POST['rating'] ?? $review['rating'])));
            $status = $_POST['status'] ?? $review['status'];
            if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
                $status = $review['status'];
            }
            $reviewerName = trim($_POST['reviewer_name'] ?? '');
            $reviewerLocation = trim($_POST['reviewer_location'] ?? '');
            $title = trim($_POST['review_title'] ?? '');
            $body = trim($_POST['review_body'] ?? '');

            $chkProd = $db->prepare("SELECT id FROM products WHERE id = ? LIMIT 1");
            $chkProd->execute([$productId]);
            if (!$chkProd->fetchColumn() || $title === '' || $body === '') {
                flash('admin_error', 'Please select a valid product and ensure review title and message are not empty.');
                redirect(Auth::isSuperAdmin() ? 'superadmin/reviews' : 'admin/reviews');
            }

            $upd = $db->prepare("UPDATE product_reviews 
                                 SET product_id = ?, reviewer_name = ?, reviewer_location = ?, rating = ?, review_title = ?, review_body = ?, status = ? 
                                 WHERE id = ?");
            $upd->execute([
                $productId,
                $reviewerName !== '' ? mb_substr($reviewerName, 0, 120) : null,
                $reviewerLocation !== '' ? mb_substr($reviewerLocation, 0, 100) : null,
                $rating,
                mb_substr($title, 0, 150),
                $body,
                $status,
                $revId
            ]);
            AuditLogger::log(Auth::id(), 'edit_review', 'product_reviews', $revId, ['product_id' => $productId, 'rating' => $rating, 'status' => $status]);
            flash('admin_success', 'Customer review updated successfully.');
            redirect(Auth::isSuperAdmin() ? 'superadmin/reviews' : 'admin/reviews');
        }
        break;

    case 'superadmin/reviews/update-status':
    case 'admin/reviews/update-status':
        Auth::requireCountryAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $revId = (int)($_POST['review_id'] ?? 0);
            $newStatus = $_POST['status'] ?? '';

            if (!in_array($newStatus, ['pending', 'approved', 'rejected'])) {
                die("Invalid review status.");
            }

            $chkStmt = $db->prepare("SELECT * FROM product_reviews WHERE id = ?");
            $chkStmt->execute([$revId]);
            $review = $chkStmt->fetch();

            if ($review) {
                if (!Auth::isSuperAdmin()) {
                    Auth::enforceCountryAccess((int)$review['country_id']);
                }
                $db->prepare("UPDATE product_reviews SET status = ? WHERE id = ?")->execute([$newStatus, $revId]);
                AuditLogger::log(Auth::id(), 'moderate_review', 'product_reviews', $revId, ['status' => $newStatus]);
                flash('admin_success', "Testimonial review status updated to '$newStatus'.");
            }
            redirect(Auth::isSuperAdmin() ? 'superadmin/reviews' : 'admin/reviews');
        }
        break;

    case 'superadmin/reviews/delete':
    case 'admin/reviews/delete':
        Auth::requireCountryAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) die("CSRF error");
            $revId = (int)($_POST['review_id'] ?? 0);

            $chkStmt = $db->prepare("SELECT * FROM product_reviews WHERE id = ?");
            $chkStmt->execute([$revId]);
            $review = $chkStmt->fetch();

            if ($review) {
                if (!Auth::isSuperAdmin()) {
                    Auth::enforceCountryAccess((int)$review['country_id']);
                }
                $db->prepare("DELETE FROM product_reviews WHERE id = ?")->execute([$revId]);
                AuditLogger::log(Auth::id(), 'delete_review', 'product_reviews', $revId);
                flash('admin_success', "Customer testimonial permanently removed.");
            }
            redirect(Auth::isSuperAdmin() ? 'superadmin/reviews' : 'admin/reviews');
        }
        break;


    // ---------------------------------------------------------------------
    // 8. STATIC BRAND & POLICY PAGES
    // ---------------------------------------------------------------------
    case 'about':
    case 'heritage':
        require __DIR__ . '/app/views/storefront/about.php';
        break;

    case 'contact':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                die("Security Verification Notice: Invalid or expired CSRF token.");
            }

            $countryCode = strtoupper(trim($_POST['country_code'] ?? 'IN'));
            $fullName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $inquiryType = trim($_POST['inquiry_type'] ?? 'General Inquiries');
            $preferredChannel = trim($_POST['preferred_channel'] ?? 'Email');
            $subject = trim($_POST['subject'] ?? 'Atelier Contact Inquiry');
            $message = trim($_POST['message'] ?? '');
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

            if (empty($fullName) || empty($email) || empty($message)) {
                flash('contact_error', 'Please provide your name, valid email address, and message particulars.');
                redirect('contact?country=' . urlencode($countryCode));
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('contact_error', 'Please provide a valid executive email address.');
                redirect('contact?country=' . urlencode($countryCode));
            }

            // Append preferred contact channel into message metadata
            $fullMessage = $message . "\n\n[Client Channel Preference: " . $preferredChannel . " | Direct Phone: " . $phone . "]";

            $insStmt = $db->prepare("INSERT INTO contact_inquiries (country_code, full_name, email, phone, inquiry_type, subject, message, status, ip_address) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?, 'new', ?)");
            $insStmt->execute([$countryCode, $fullName, $email, $phone, $inquiryType, $subject, $fullMessage, $ipAddress]);
            $inquiryId = (int)$db->lastInsertId();

            // Log event in audit logs
            AuditLogger::log(Auth::id() ?? 0, 'contact_inquiry_submitted', 'contact_inquiries', $inquiryId, [
                'country_code' => $countryCode,
                'inquiry_type' => $inquiryType,
                'email' => $email
            ]);

            $countryNames = ['IN' => 'Mumbai (India)', 'US' => 'New York (United States)', 'GB' => 'London (United Kingdom)', 'AE' => 'Dubai (United Arab Emirates)'];
            $destName = $countryNames[$countryCode] ?? $countryCode;

            flash('contact_success', "Thank you, " . e($fullName) . ". Your message (#REF-" . str_pad($inquiryId, 4, '0', STR_PAD_LEFT) . ") has been received by our " . $destName . " Support Team. A customer care specialist will respond within 4 business hours.");
            redirect('contact?country=' . urlencode($countryCode) . '#inquiryConfirmed');
        }

        require __DIR__ . '/app/views/storefront/contact.php';
        break;

    // ---------------------------------------------------------------------
    // 9. 404 NOT FOUND
    // ---------------------------------------------------------------------
    default:
        http_response_code(404);
        require __DIR__ . '/app/views/errors/404.php';
        break;
}
