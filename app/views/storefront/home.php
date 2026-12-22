<?php
use App\Core\MarketContext;
use App\Core\Wishlist;

$pageTitle = 'Buller Leather';
require __DIR__ . '/../layouts/header.php';
require __DIR__ . '/../layouts/intro_animation.php';

$activeCountry = MarketContext::getCountry();
?>

<!-- 1. CINEMATIC LUXURY HERO BANNER -->
<section class="hero-slider-section" style="background-image: url('<?= asset('assets/images/banners/hero_leather_craft.jpg') ?>');">
    <div class="hero-overlay"></div>
    <div class="container hero-content py-md-5">
        <div class="row align-items-center">
            <div class="col-lg-8 col-xl-7">
                <h1 class="hero-title">
                    Generational Leather. <br>
                    <span style="color: var(--color-gold-bright); font-style: italic;">Forged For Decades.</span>
                </h1>
                <div class="hero-actions-group d-flex flex-wrap gap-2 gap-sm-3">
                    <a href="<?= url('shop') ?>" class="btn btn-buller-gold btn-lg">
                        Explore <span class="d-none d-sm-inline">Our </span>Collections <i class="bi bi-arrow-right ms-1 ms-sm-2"></i>
                    </a>
                    <a href="<?= url('about') ?>" class="btn btn-buller-outline-light btn-lg">
                        <span class="d-none d-sm-inline">Our </span>Leather Heritage
                    </a>
                </div>

                <div class="hero-trust-bar">
                    <div class="hero-trust-item">
                        <i class="bi bi-shield-check text-warning fs-5"></i>
                        <div>
                            <strong class="trust-title">100% Full-Grain</strong>
                            <span class="trust-desc">European Hides</span>
                        </div>
                    </div>
                    <div class="hero-trust-item hero-trust-divider">
                        <span class="fs-5"><?= country_flag($activeCountry['code'], $activeCountry['name'], 22) ?></span>
                        <div>
                            <strong class="trust-title"><?= e($activeCountry['name']) ?><span class="d-none d-sm-inline"> Market</span></strong>
                            <span class="trust-desc"><?= e($activeCountry['currency_code']) ?> Delivery</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 2. ATELIER BESTSELLERS (Consolidated Single Section, 2-col on Mobile) -->
<section class="py-4 py-md-5" id="bestsellers">
    <div class="container py-2 py-md-4">
        <div class="text-center max-w-700 mx-auto mb-4 mb-md-5">
            <span class="text-uppercase small" style="color: var(--color-cognac); letter-spacing: 0.2em; font-weight: 600;">Customer Favorites &bull; Hand-Selected For <?= e($activeCountry['name']) ?></span>
            <h2 class="font-serif mt-1" style="font-size: clamp(1.75rem, 4vw, 2.5rem); color: var(--color-espresso-deep);">Best Selling Pieces</h2>
            <p class="text-muted small">Our most loved full-grain creations, chosen by customers worldwide and crafted to endure generations.</p>
        </div>

        <div class="row g-2 g-sm-3 g-md-4">
            <?php foreach ($bestsellerProducts as $p): 
                $pricing = MarketContext::evaluatePricing(
                    (float)$p['original_price'],
                    $p['discount_price'] ? (float)$p['discount_price'] : null,
                    $p['discount_start_date'],
                    $p['discount_end_date']
                );
                $isWishlisted = Wishlist::has((int)$p['id']);
            ?>
                <div class="col-6 col-md-6 col-lg-3 mb-2 mb-md-3">
                    <div class="product-card h-100" data-product-url="<?= url('product?slug=' . urlencode($p['slug'])) ?>">
                        <div class="product-image-wrapper">
                            <a href="<?= url('product?slug=' . urlencode($p['slug'])) ?>" class="product-image-link">
                                <img src="<?= asset($p['primary_image']) ?>" alt="<?= e($p['title']) ?>" loading="lazy">
                            </a>

                            <button class="wishlist-toggle-btn <?= $isWishlisted ? 'active' : '' ?>" data-product-id="<?= $p['id'] ?>" title="Save to Wishlist">
                                <i class="bi <?= $isWishlisted ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
                            </button>
                        </div>

                        <div class="product-card-body">
                            <span class="product-leather-type"><?= e($p['leather_type'] ?? 'Full-Grain Leather') ?></span>
                            <h4 class="product-card-title">
                                <a href="<?= url('product?slug=' . urlencode($p['slug'])) ?>"><?= e($p['title']) ?></a>
                            </h4>
                            
                            <div class="product-card-pricing">
                                <span class="price-current"><?= $pricing['formatted_final'] ?></span>
                                <?php if ($pricing['is_discounted']): ?>
                                    <span class="price-original"><?= $pricing['formatted_original'] ?></span>
                                <?php endif; ?>
                            </div>

                            <button class="btn btn-quick-add mt-auto" data-product-id="<?= $p['id'] ?>">
                                <i class="bi bi-bag-plus me-1"></i> Add To Bag
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="text-center mt-4 mt-md-5">
            <a href="<?= url('shop') ?>" class="btn btn-buller-primary btn-lg">
                Explore All Products <i class="bi bi-arrow-right ms-2"></i>
            </a>
        </div>
    </div>
</section>

<!-- 3. SHOWROOM & WORKSHOP SERVICES -->
<section class="py-4 py-md-5 workshop-services-section" id="services">
    <div class="container py-1 py-md-4">
        <div class="text-center max-w-700 mx-auto mb-3 mb-md-5">
            <span class="text-uppercase small d-block mb-1" style="color: var(--color-gold-bright); letter-spacing: 0.2em; font-weight: 600; font-size: 0.7rem;">Bespoke Care &amp; Craftsmanship</span>
            <h2 class="font-serif mt-0 mb-2 text-white" style="font-size: clamp(1.45rem, 4vw, 2.35rem); line-height: 1.2;">Showroom &amp; Workshop Services</h2>
            <p class="small mb-0 mx-auto" style="color: rgba(255, 255, 255, 0.72); max-width: 560px; font-size: clamp(0.8rem, 2vw, 0.9rem); line-height: 1.55;">Dedicated manufacturing, corporate branding, restoration, and leather care from our showroom and workshop.</p>
        </div>

        <div class="row g-2 g-sm-3 g-md-4">
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="workshop-service-card h-100">
                    <div class="workshop-service-head">
                        <span class="workshop-service-icon"><i class="bi bi-scissors"></i></span>
                        <span class="workshop-service-num">01</span>
                    </div>
                    <div class="workshop-service-body">
                        <p class="workshop-service-text mb-0">Custom Leather Product Manufacturing</p>
                    </div>
                    <span class="workshop-service-num-inline d-sm-none">01</span>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="workshop-service-card h-100">
                    <div class="workshop-service-head">
                        <span class="workshop-service-icon"><i class="bi bi-briefcase"></i></span>
                        <span class="workshop-service-num">02</span>
                    </div>
                    <div class="workshop-service-body">
                        <p class="workshop-service-text mb-0">Customized corporate gifts, bulk manufacturing and company logo branding.</p>
                    </div>
                    <span class="workshop-service-num-inline d-sm-none">02</span>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="workshop-service-card h-100">
                    <div class="workshop-service-head">
                        <span class="workshop-service-icon"><i class="bi bi-tools"></i></span>
                        <span class="workshop-service-num">03</span>
                    </div>
                    <div class="workshop-service-body">
                        <p class="workshop-service-text mb-0">Professional leather repair, cleaning and restoration services for selected leather products.</p>
                    </div>
                    <span class="workshop-service-num-inline d-sm-none">03</span>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="workshop-service-card h-100">
                    <div class="workshop-service-head">
                        <span class="workshop-service-icon"><i class="bi bi-stars"></i></span>
                        <span class="workshop-service-num">04</span>
                    </div>
                    <div class="workshop-service-body">
                        <p class="workshop-service-text mb-0">Complimentary leather conditioning and polishing service to help maintain the look and finish of your leather products.</p>
                    </div>
                    <span class="workshop-service-num-inline d-sm-none">04</span>
                </div>
            </div>
        </div>

        <div class="text-center mt-3 mt-md-5">
            <a href="<?= url('contact') ?>" class="btn btn-buller-outline-light px-4 py-2">
                Visit Our Showrooms <i class="bi bi-arrow-right ms-2"></i>
            </a>
        </div>
    </div>
</section>

<!-- 4. VERIFIED CUSTOMER REVIEWS (Horizontal Slide Carousel with 5s Delay) -->
<section class="py-4 py-md-5 patron-reviews-section" style="background-color: var(--color-cream); border-top: 1px solid var(--color-border); border-bottom: 1px solid var(--color-border);">
    <div class="container py-2 py-md-4">
        <div class="text-center max-w-700 mx-auto mb-4 mb-md-5">
            <span class="text-uppercase small" style="color: var(--color-gold-dark); letter-spacing: 0.2em; font-weight: 600;">Worldwide Acclaim</span>
            <h2 class="font-serif mt-1" style="font-size: clamp(1.65rem, 4vw, 2.3rem); color: var(--color-espresso-deep);">What Our Customers Say</h2>
            <p class="text-muted small mb-0">Real experiences from customers around the world.</p>
        </div>

        <div id="patronReviewsCarousel" class="carousel slide" data-bs-ride="carousel" data-bs-interval="5000" data-bs-pause="hover">
            <div class="carousel-inner">
                <?php foreach ($reviews as $idx => $rev): ?>
                    <div class="carousel-item <?= $idx === 0 ? 'active' : '' ?>">
                        <div class="row justify-content-center">
                            <div class="col-lg-8 col-md-10 col-12">
                                <div class="patron-review-card p-4 p-md-5 bg-white shadow-soft rounded-2 text-center position-relative mx-auto" style="border: 1px solid var(--color-border); max-width: 720px;">
                                    <div class="text-warning mb-2 mb-md-3">
                                        <?php for ($i = 0; $i < (int)$rev['rating']; $i++): ?>
                                            <i class="bi bi-star-fill me-1"></i>
                                        <?php endfor; ?>
                                        <?php for ($i = (int)$rev['rating']; $i < 5; $i++): ?>
                                            <i class="bi bi-star me-1"></i>
                                        <?php endfor; ?>
                                    </div>
                                    <h4 class="font-serif mb-2 mb-md-3 review-card-title" style="font-size: clamp(1.1rem, 2.5vw, 1.35rem); color: var(--color-espresso-deep); font-weight: 700;">
                                        "<?= e($rev['review_title']) ?>"
                                    </h4>
                                    <div class="review-body-wrapper flex-grow-1 d-flex align-items-center justify-content-center my-3">
                                        <p class="text-muted mb-0" style="line-height: 1.75; font-size: clamp(0.86rem, 2vw, 0.98rem);">
                                            <?= e($rev['review_body']) ?>
                                        </p>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center justify-content-center gap-2 pt-3 border-top small text-muted mt-auto" style="border-color: var(--color-border) !important;">
                                        <i class="bi bi-patch-check-fill text-success"></i>
                                        <strong style="color: var(--color-espresso-deep);"><?= e($rev['user_name']) ?></strong>
                                        <span>&bull; Verified Client (<?= e($rev['country_name']) ?>)</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Carousel Nav Controls -->
            <button class="carousel-control-prev" type="button" data-bs-target="#patronReviewsCarousel" data-bs-slide="prev" aria-label="Previous Review">
                <span class="carousel-nav-btn"><i class="bi bi-chevron-left"></i></span>
            </button>
            <button class="carousel-control-next" type="button" data-bs-target="#patronReviewsCarousel" data-bs-slide="next" aria-label="Next Review">
                <span class="carousel-nav-btn"><i class="bi bi-chevron-right"></i></span>
            </button>

            <!-- Indicators -->
            <div class="carousel-indicators position-relative mt-4 mb-0">
                <?php foreach ($reviews as $idx => $rev): ?>
                    <button type="button" data-bs-target="#patronReviewsCarousel" data-bs-slide-to="<?= $idx ?>" class="<?= $idx === 0 ? 'active' : '' ?>" aria-current="<?= $idx === 0 ? 'true' : 'false' ?>" aria-label="Review <?= $idx + 1 ?>"></button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
