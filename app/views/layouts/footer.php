<?php
use App\Core\Auth;
use App\Core\MarketContext;
$activeCountry = MarketContext::getCountry();
?>
    <!-- Global Luxury Footer -->
    <footer class="buller-footer py-4 py-md-5">
        <div class="container">
            <div class="row g-4 mb-4 mb-md-5">
                <!-- Brand Heritage -->
                <div class="col-12 col-md-12 col-lg-5 mb-1 mb-lg-0">
                    <a href="<?= url('') ?>" class="navbar-brand-logo mb-3" title="Buller Leather - Return to Storefront">
                        <img src="<?= asset('assets/images/buller-logo-gold.svg') ?>?v=<?= file_exists(dirname(__DIR__, 3) . '/assets/images/buller-logo-gold.svg') ? filemtime(dirname(__DIR__, 3) . '/assets/images/buller-logo-gold.svg') : '2.0.0' ?>" alt="Buller Leather Logo" class="brand-logo-icon">
                        <div class="brand-text-group">
                            <span class="brand-main" style="color: var(--color-gold-bright);">BULLER</span>
                            <span class="brand-sub" style="color: var(--color-gold);">By leathercraft</span>
                        </div>
                    </a>
                    <p class="mb-3 mb-md-4 text-light-50" style="font-size: 0.86rem; line-height: 1.65; opacity: 0.85; max-width: 460px;">
                        Forged with unyielding dedication to ancestral leathercraft. We source exclusively prime full-grain hides, vegetable-tanned over months in European tanneries and constructed to outlast generations.
                    </p>
                    <?php
                    $socialLinks = function_exists('get_social_links') ? get_social_links() : [];
                    if (!empty($socialLinks)):
                    ?>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <?php foreach ($socialLinks as $s): ?>
                            <a href="<?= e($s['url']) ?>" class="footer-social-icon" target="_blank" rel="noopener noreferrer" title="<?= e($s['title']) ?>" aria-label="<?= e($s['title']) ?>">
                                <i class="<?= e($s['icon']) ?>"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Dynamic Shop Categories under Collections -->
                <?php
                $footerCategories = $categories ?? [];
                if (empty($footerCategories)) {
                    try {
                        $footerDb = \App\Core\Database::getConnection();
                        $footerCategories = $footerDb->query("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
                    } catch (\Throwable $t) {
                        $footerCategories = [];
                    }
                }
                ?>
                <div class="col-12 col-md-8 col-lg-4 footer-section-divider">
                    <h6 class="footer-heading mb-3">Collections</h6>
                    <ul class="list-unstyled mb-0 footer-links-list footer-collections-grid">
                        <?php foreach ($footerCategories as $fCat): ?>
                            <li><a href="<?= url('shop?category=' . urlencode($fCat['slug'])) ?>" class="footer-link"><?= e($fCat['name']) ?></a></li>
                        <?php endforeach; ?>
                        <li><a href="<?= url('shop?filter=new') ?>" class="footer-link">New Arrivals</a></li>
                        <li><a href="<?= url('shop') ?>" class="footer-link fw-semibold" style="color: var(--color-gold-bright) !important;">View All &rarr;</a></li>
                    </ul>
                </div>

                <!-- Client Concierge -->
                <div class="col-12 col-md-4 col-lg-3 footer-section-divider">
                    <h6 class="footer-heading mb-3">Client Care</h6>
                    <ul class="list-unstyled mb-0 footer-links-list footer-care-grid">
                        <li><a href="<?= url('about') ?>" class="footer-link">About Us</a></li>
                        <li><a href="<?= url('track') ?>" class="footer-link">Track Delivery</a></li>
                        <li><a href="<?= url('customer/orders') ?>" class="footer-link">Order Invoices</a></li>
                        <li><a href="<?= url('shipping-policy') ?>" class="footer-link">Shipping Policy</a></li>
                        <li><a href="<?= url('returns-policy') ?>" class="footer-link">Returns Policy</a></li>
                        <li><a href="<?= url('contact') ?>" class="footer-link">Support Desk</a></li>
                    </ul>
                </div>
            </div>

            <!-- Bottom Legal & Payment Badges -->
            <div class="pt-4 border-top d-flex flex-column flex-md-row justify-content-between align-items-center gap-3 text-center text-md-start" style="border-color: rgba(197, 168, 128, 0.2) !important;">
                <div class="footer-bottom-legal" style="font-size: 0.76rem; color: #b0a69a;">
                    &copy; <?= date('Y') ?> Buller Leather & Co. International. All Rights Reserved. Mastercrafted with Heritage Integrity.
                </div>
                <div class="d-flex flex-wrap justify-content-center justify-content-md-end align-items-center gap-2">
                    <span class="small me-1 text-light-50" style="font-size: 0.72rem; color: #c9bfb2;"><i class="bi bi-shield-lock-fill text-warning me-1"></i> 256-Bit SSL Checkout</span>
                    <span class="footer-payment-badge">Razorpay</span>
                    <span class="footer-payment-badge">Visa</span>
                    <span class="footer-payment-badge">Mastercard</span>
                    <span class="footer-payment-badge">Amex</span>
                </div>
            </div>
        </div>
    </footer>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Buller Leather Main Client Logic -->
    <?php
    $jsDiskPath = dirname(__DIR__, 3) . '/assets/js/main.js';
    $jsVersion = time();
    ?>
    <script src="<?= asset('assets/js/main.js') ?>?v=<?= $jsVersion ?>"></script>
</body>
</html>
