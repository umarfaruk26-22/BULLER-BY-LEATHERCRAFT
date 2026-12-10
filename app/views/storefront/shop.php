<?php
use App\Core\MarketContext;
use App\Core\Wishlist;

$activeFilter = $_GET['filter'] ?? (($route ?? '') === 'sale' ? 'sale' : '');
$activeCategoryLabel = 'The Master Collection';
$activeCategoryDesc = null;
if (isset($activeCategory)) {
    $activeCategoryLabel = $activeCategory['name'];
    $activeCategoryDesc = $activeCategory['description'];
} elseif ($activeFilter === 'new') {
    $activeCategoryLabel = 'New Arrivals';
    $activeCategoryDesc = 'Discover our newest handcrafted full-grain leather creations, freshly commissioned for ' . $activeCountry['name'] . '.';
} elseif ($activeFilter === 'sale') {
    $activeCategoryLabel = 'Special Archive Sale';
    $activeCategoryDesc = 'Limited-time atelier offers available for ' . $activeCountry['name'] . '.';
} elseif ($activeFilter === 'bestseller') {
    $activeCategoryLabel = 'Best Selling Pieces';
    $activeCategoryDesc = 'Customer favorites chosen across the globe.';
}

$pageTitle = isset($activeCategory) || !empty($activeFilter) ? $activeCategoryLabel : 'Collections';
require __DIR__ . '/../layouts/header.php';

$activeCountry = MarketContext::getCountry();
?>

<!-- Shop Header Banner -->
<section class="py-5 bg-dark text-white position-relative" style="background-image: url('<?= asset('assets/images/banners/hero_leather_craft.jpg') ?>'); background-size: cover; background-position: center;">
    <div class="hero-overlay" style="background: rgba(18, 11, 6, 0.85);"></div>
    <div class="container position-relative py-4 text-center">
        <span class="text-uppercase small text-gold" style="letter-spacing: 0.25em;">Buller Leather Collections</span>
        <h1 class="font-serif mt-2 mb-2" style="font-size: 2.8rem; color: #fff;">
            <?= e($activeCategoryLabel) ?>
        </h1>
        <p class="text-light small mx-auto mb-0" style="max-width: 600px; opacity: 0.85;">
            <?= $activeCategoryDesc ? e($activeCategoryDesc) : 'Explore handcrafted heirloom leather goods available for immediate fulfillment in ' . e($activeCountry['name']) . '.' ?>
        </p>
    </div>
</section>

<!-- Active Market Breadcrumb & Notice -->
<div class="bg-white border-bottom py-2">
    <div class="container d-flex flex-wrap justify-content-between align-items-center small text-muted">
        <div>
            <a href="<?= url('') ?>" class="text-muted text-decoration-none">Home</a>
            <span class="mx-2">&bull;</span>
            <span class="text-dark fw-semibold">Collections</span>
            <?php if (isset($activeCategory)): ?>
                <span class="mx-2">&bull;</span>
                <span class="text-dark fw-semibold"><?= e($activeCategory['name']) ?></span>
            <?php elseif ($activeFilter === 'new'): ?>
                <span class="mx-2">&bull;</span>
                <span class="text-dark fw-semibold">New Arrivals</span>
            <?php elseif ($activeFilter === 'sale'): ?>
                <span class="mx-2">&bull;</span>
                <span class="text-dark fw-semibold">Special Sale</span>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="d-inline-flex align-items-center gap-1">Showing market availability for: <?= country_flag($activeCountry['code'], $activeCountry['name'], 20) ?> <strong><?= e($activeCountry['name']) ?> (<?= e($activeCountry['currency_code']) ?>)</strong></span>
        </div>
    </div>
</div>

<!-- Shop Main Content -->
<section class="py-4 py-md-5" style="background-color: var(--color-ivory);">
    <div class="container">
        <!-- Top Categories Console (Dropdown & Quick Badges) -->
        <div class="category-dropdown-card p-3 p-md-4 bg-white border rounded-2 shadow-soft mb-4" style="border-color: var(--color-border);">
            <div class="row align-items-center g-3">
                <div class="col-lg-3 col-md-4">
                    <h2 class="font-serif mb-0 text-dark" style="font-size: clamp(1.35rem, 2.5vw, 1.7rem); color: var(--color-espresso-deep); font-weight: 700;">Categories</h2>
                </div>
                
                <div class="col-lg-9 col-md-8">
                    <!-- Dropdown & View All -->
                    <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center gap-2 mb-2 mb-sm-3">
                        <div class="dropdown flex-grow-1">
                            <button class="btn btn-outline-dark w-100 text-start d-flex justify-content-between align-items-center py-2 px-3 category-select-btn" type="button" id="categoryDropdownSelector" data-bs-toggle="dropdown" aria-expanded="false" style="border-color: var(--color-gold); background: #ffffff; min-height: 44px;">
                                <span class="text-truncate">
                                    <i class="bi bi-grid me-2 text-warning"></i> 
                                    <?= (isset($activeCategory) || !empty($activeFilter)) ? e($activeCategoryLabel) : 'Select Category...' ?>
                                </span>
                                <i class="bi bi-chevron-down ms-2 small text-muted"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-buller shadow-lg border-0 w-100 py-2" aria-labelledby="categoryDropdownSelector" style="max-height: 60vh; overflow-y: auto;">
                                <li>
                                    <a class="dropdown-item py-2 px-3 <?= (!isset($_GET['category']) && empty($activeFilter)) ? 'active fw-bold' : '' ?>" href="<?= url('shop') ?>">
                                        <i class="bi bi-grid-3x3-gap me-2 text-warning"></i> All Categories
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item py-2 px-3 fw-semibold text-primary <?= ($activeFilter === 'new') ? 'active fw-bold' : '' ?>" href="<?= url('shop?filter=new') ?>">
                                        <i class="bi bi-sparkles me-2 text-primary"></i> New Arrivals
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider my-1"></li>
                                <?php 
                                $catIcons = [
                                    'leather-jackets' => 'bi-tag',
                                    'bags-briefcases' => 'bi-briefcase',
                                    'wallets-accessories' => 'bi-wallet2',
                                    'handcrafted-belts' => 'bi-slash-circle',
                                    'footwear-boots' => 'bi-boot',
                                    'travel-accessories' => 'bi-compass'
                                ];
                                foreach ($categories as $cat): 
                                    $icon = $catIcons[$cat['slug']] ?? 'bi-box-seam';
                                    $isActiveCat = (($_GET['category'] ?? '') === $cat['slug']);
                                ?>
                                    <li>
                                        <a class="dropdown-item py-2 px-3 d-flex justify-content-between align-items-center <?= $isActiveCat ? 'active fw-bold' : '' ?>" href="<?= url('shop?category=' . urlencode($cat['slug'])) ?>">
                                            <span><i class="bi <?= $icon ?> me-2 text-gold"></i> <?= e($cat['name']) ?></span>
                                            <i class="bi bi-arrow-right small text-muted"></i>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                                <li><hr class="dropdown-divider my-1"></li>
                                <li><a class="dropdown-item py-2 px-3 text-danger fw-semibold <?= ($activeFilter === 'sale') ? 'active' : '' ?>" href="<?= url('shop?filter=sale') ?>"><i class="bi bi-stars me-2 text-warning"></i> Sale</a></li>
                            </ul>
                        </div>
                        <a href="<?= url('shop') ?>" class="btn btn-buller-primary py-2 px-3 text-nowrap d-inline-flex align-items-center justify-content-center gap-1" style="min-height: 44px;">
                            <span>View All</span> <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>

                    <!-- Category Quick Text Pills -->
                    <div class="d-flex flex-wrap gap-2 pt-1">
                        <a href="<?= url('shop') ?>" class="category-text-pill <?= (!isset($_GET['category']) && empty($activeFilter)) ? 'active' : '' ?>">
                            <i class="bi bi-grid-fill me-1 text-warning"></i> All
                        </a>
                        <a href="<?= url('shop?filter=new') ?>" class="category-text-pill <?= ($activeFilter === 'new') ? 'active' : '' ?>" style="<?= ($activeFilter !== 'new') ? 'border-color: #93c5fd; color: #1d4ed8;' : '' ?>">
                            <i class="bi bi-sparkles me-1"></i> New Arrivals
                        </a>
                        <?php foreach ($categories as $cat): 
                            $icon = $catIcons[$cat['slug']] ?? 'bi-box-seam';
                            $isActive = (($_GET['category'] ?? '') === $cat['slug']);
                        ?>
                            <a href="<?= url('shop?category=' . urlencode($cat['slug'])) ?>" class="category-text-pill <?= $isActive ? 'active' : '' ?>">
                                <i class="bi <?= $icon ?> me-1 text-gold"></i> <?= e($cat['name']) ?>
                            </a>
                        <?php endforeach; ?>
                        <a href="<?= url('shop?filter=sale') ?>" class="category-text-pill text-danger border-danger <?= ($activeFilter === 'sale') ? 'active' : '' ?>">
                            <i class="bi bi-stars me-1 text-danger"></i> Sale
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- Sidebar Filters -->
            <div class="col-lg-3">
                <!-- Mobile Filter Toggle Button -->
                <div class="d-lg-none mb-3">
                    <button class="btn btn-outline-dark w-100 d-flex justify-content-between align-items-center py-2 px-3 bg-white shadow-sm" type="button" data-bs-toggle="collapse" data-bs-target="#shopFilterSidebar" aria-expanded="false" aria-controls="shopFilterSidebar" style="border-color: var(--color-border); min-height: 44px;">
                        <span><i class="bi bi-funnel me-2 text-warning"></i> Filter Products & Categories</span>
                        <i class="bi bi-chevron-down"></i>
                    </button>
                </div>

                <div class="collapse d-lg-block" id="shopFilterSidebar">
                    <div class="p-3 p-md-4 bg-white border shadow-soft rounded-2 shop-sidebar-sticky mb-4 mb-lg-0" style="border-color: var(--color-border);">
                        <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
                            <h5 class="font-serif mb-0" style="color: var(--color-espresso-deep); font-size: 1.15rem;">Filter Products</h5>
                            <a href="<?= url('shop') ?>" class="text-muted small text-decoration-none">Reset</a>
                        </div>

                        <!-- Category Filter -->
                        <div class="mb-4">
                            <h6 class="text-uppercase small fw-bold mb-3" style="letter-spacing: 0.1em; color: var(--color-gold-dark);">Categories</h6>
                            <ul class="list-unstyled mb-0">
                                <li class="mb-2">
                                    <a href="<?= url('shop') ?>" class="d-flex justify-content-between align-items-center <?= (!isset($_GET['category']) && empty($activeFilter)) ? 'fw-bold text-dark' : 'text-muted' ?>" style="font-size: 0.9rem;">
                                        <span>All Products</span>
                                    </a>
                                </li>
                                <li class="mb-2">
                                    <a href="<?= url('shop?filter=new') ?>" class="d-flex justify-content-between align-items-center <?= ($activeFilter === 'new') ? 'fw-bold text-primary' : 'text-primary' ?>" style="font-size: 0.9rem;">
                                        <span><i class="bi bi-sparkles me-1"></i> New Arrivals</span>
                                    </a>
                                </li>
                                <?php foreach ($categories as $cat): ?>
                                    <li class="mb-2">
                                        <a href="<?= url('shop?category=' . urlencode($cat['slug'])) ?>" class="d-flex justify-content-between align-items-center <?= (($_GET['category'] ?? '') === $cat['slug']) ? 'fw-bold text-dark' : 'text-muted' ?>" style="font-size: 0.9rem;">
                                            <span><?= e($cat['name']) ?></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <!-- Special Filter -->
                        <div class="mb-4 pt-3 border-top">
                            <h6 class="text-uppercase small fw-bold mb-3" style="letter-spacing: 0.1em; color: var(--color-gold-dark);">Special Offers</h6>
                            <ul class="list-unstyled mb-0">
                                <li class="mb-2">
                                    <a href="<?= url('shop?filter=sale') ?>" class="d-flex align-items-center gap-2 <?= (($_GET['filter'] ?? '') === 'sale') ? 'fw-bold text-danger' : 'text-muted' ?>" style="font-size: 0.9rem;">
                                        <i class="bi bi-tag-fill text-danger"></i> Sale & Discounts
                                    </a>
                                </li>
                                <li class="mb-2">
                                    <a href="<?= url('shop?filter=bestseller') ?>" class="d-flex align-items-center gap-2 <?= (($_GET['filter'] ?? '') === 'bestseller') ? 'fw-bold text-dark' : 'text-muted' ?>" style="font-size: 0.9rem;">
                                        <i class="bi bi-star-fill text-warning"></i> Best Sellers
                                    </a>
                                </li>
                                <li class="mb-2">
                                    <a href="<?= url('shop?filter=new') ?>" class="d-flex align-items-center gap-2 <?= (($_GET['filter'] ?? '') === 'new') ? 'fw-bold text-dark' : 'text-muted' ?>" style="font-size: 0.9rem;">
                                        <i class="bi bi-sparkles text-primary"></i> New Arrivals
                                    </a>
                                </li>
                            </ul>
                        </div>

                        <!-- Market Assistance Notice -->
                        <div class="p-3 bg-light border small text-muted rounded-1">
                            <i class="bi bi-info-circle text-primary me-1"></i>
                            <span>All prices include <strong><?= e($activeCountry['tax_name']) ?></strong> for seamless customs delivery.</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Product Grid -->
            <div class="col-lg-9">
                <!-- Sorting & Count Bar -->
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center pb-3 mb-4 border-bottom">
                    <span class="text-muted small mb-2 mb-sm-0">
                        Displaying <strong><?= count($products) ?></strong> artisan creations available in <?= e($activeCountry['name']) ?>
                    </span>

                    <?php
                    $baseSortParams = [];
                    if (isset($_GET['category']) && $_GET['category'] !== '') $baseSortParams['category'] = $_GET['category'];
                    if (isset($_GET['filter']) && $_GET['filter'] !== '') $baseSortParams['filter'] = $_GET['filter'];
                    if (isset($_GET['q']) && $_GET['q'] !== '') $baseSortParams['q'] = $_GET['q'];
                    $buildSortUrl = function (?string $sortVal = null) use ($baseSortParams) {
                        $p = $baseSortParams;
                        if ($sortVal) $p['sort'] = $sortVal;
                        $qs = http_build_query($p);
                        return url('shop' . ($qs ? '?' . $qs : ''));
                    };
                    $curSort = $_GET['sort'] ?? '';
                    ?>
                    <div class="d-flex align-items-center gap-2">
                        <label for="sortSelect" class="small text-muted text-nowrap">Sort By:</label>
                        <select id="sortSelect" class="form-select form-select-sm" style="width: auto; min-width: 170px;" onchange="location = this.value;">
                            <option value="<?= $buildSortUrl(null) ?>" <?= ($curSort === '' || $curSort === 'newest') ? 'selected' : '' ?>>Newest Arrivals</option>
                            <option value="<?= $buildSortUrl('featured') ?>" <?= ($curSort === 'featured') ? 'selected' : '' ?>>Featured Creations</option>
                            <option value="<?= $buildSortUrl('price_asc') ?>" <?= ($curSort === 'price_asc') ? 'selected' : '' ?>>Price: Low to High</option>
                            <option value="<?= $buildSortUrl('price_desc') ?>" <?= ($curSort === 'price_desc') ? 'selected' : '' ?>>Price: High to Low</option>
                        </select>
                    </div>
                </div>

                <?php if (empty($products)): ?>
                    <div class="text-center py-5 bg-white border p-5">
                        <i class="bi bi-search text-muted" style="font-size: 3rem;"></i>
                        <h4 class="font-serif mt-3" style="color: var(--color-espresso-deep);">No Products Found</h4>
                        <p class="text-muted small">We could not locate items matching your search criteria in this region.</p>
                        <a href="<?= url('shop') ?>" class="btn btn-buller-primary btn-sm mt-2">Clear Filters</a>
                    </div>
                <?php else: ?>
                    <div class="row g-2 g-sm-3 g-md-4">
                        <?php foreach ($products as $p): 
                            $pricing = MarketContext::evaluatePricing(
                                (float)$p['original_price'],
                                $p['discount_price'] ? (float)$p['discount_price'] : null,
                                $p['discount_start_date'],
                                $p['discount_end_date']
                            );
                            $isWishlisted = Wishlist::has((int)$p['id']);
                        ?>
                            <div class="col-6 col-sm-6 col-md-4 mb-2 mb-md-3">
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
                                        <span class="product-leather-type"><?= e($p['leather_type'] ?? 'Handcrafted Leather') ?></span>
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
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
