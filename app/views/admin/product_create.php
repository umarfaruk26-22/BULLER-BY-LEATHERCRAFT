<?php
use App\Core\Auth;

$isSuper = Auth::isSuperAdmin();
$pageTitle = 'Commission New Garment to Catalog — ' . e($currentCountry['name']);
require __DIR__ . '/../layouts/admin_header.php';

$redirectRoute = $_GET['redirect_route'] ?? ($isSuper ? 'superadmin/products' : ('admin/products?country_id=' . $currentCountry['id']));
?>

<div class="container-fluid py-3" style="max-width: 1060px; margin: 0 auto;">
    <!-- Top Header: Title & Back Button matching reference -->
    <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
        <div>
            <h3 class="fw-bold text-dark mb-0" style="letter-spacing: -0.02em;">
                Commission New Garment to Catalog
            </h3>
            <p class="text-muted small mb-0 mt-1">
                Publish an artisan creation to <?= country_flag($currentCountry['code'], $currentCountry['name'], 16) ?> <strong><?= e($currentCountry['name']) ?></strong> catalog.
            </p>
        </div>
        <a href="<?= url($redirectRoute) ?>" class="btn btn-outline-secondary btn-sm px-3 shadow-xs d-flex align-items-center gap-1.5 align-self-start align-self-sm-center" style="border-radius: 6px;">
            <i class="bi bi-arrow-left"></i> Back to Products
        </a>
    </div>

    <!-- Main Card Container -->
    <div class="bg-white border rounded-3 p-4 p-md-5 shadow-soft mb-5" style="border-color: #e2e8f0;">
        <form id="createProductForm" action="<?= url('admin/products/create') ?>" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= Auth::csrfToken() ?>">
            <input type="hidden" name="country_id" value="<?= $currentCountry['id'] ?>">
            <input type="hidden" name="redirect_route" value="<?= e($redirectRoute) ?>">

            <!-- ROW 1: Garment/Product Name, SKU, Category (3 Columns) -->
            <div class="row g-3 mb-3">
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-dark mb-1">Garment Name *</label>
                    <input type="text" id="prodTitle" name="title" class="form-control" placeholder="e.g. Signature Emerald Heavyweight Tee" required autocomplete="off">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark mb-1">Unique SKU *</label>
                    <input type="text" id="prodSku" name="sku" class="form-control font-monospace text-uppercase" placeholder="e.g. GLA-TSH-008">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-dark mb-1">Category *</label>
                    <select name="category_id" class="form-select" required>
                        <option value="" disabled selected>Select Category...</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- ROW 2: URL Slug, Status (2 Columns) -->
            <div class="row g-3 mb-3">
                <div class="col-md-7">
                    <label class="form-label small fw-bold text-dark mb-1">URL Slug (Auto-generated if left blank)</label>
                    <input type="text" id="prodSlug" name="slug" class="form-control font-monospace" placeholder="signature-emerald-heavyweight-tee">
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-dark mb-1">Status</label>
                    <select name="status" class="form-select">
                        <option value="published" selected>Active (Visible in Store)</option>
                        <option value="draft">Draft (Hidden from Catalog)</option>
                        <option value="archived">Archived / Discontinued</option>
                    </select>
                </div>
            </div>

            <!-- ROW 3: Craftsmanship & Leather Specifications (Buller Specific Details) -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-dark mb-1">Leather / Fabric Material</label>
                    <input type="text" name="leather_type" class="form-control" placeholder="e.g. Full-Grain Artisan Calfskin" value="Full-Grain Artisan Leather">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-dark mb-1">Hardware & Trim Finish</label>
                    <input type="text" name="hardware_finish" class="form-control" placeholder="e.g. Antique Solid Brass" value="Antique Brass">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-dark mb-1">Dimensions / Proportions</label>
                    <input type="text" name="dimensions" class="form-control" placeholder="e.g. 16.5 x 12.0 x 4.5 in / Tailored Fit">
                </div>
            </div>

            <!-- PRICING & DISCOUNT CONFIGURATION CARD (Exact Match to Reference Image 1) -->
            <div class="border rounded-3 p-3 p-md-4 mb-4" style="background: #ffffff; border-color: #e2e8f0;">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-tag-fill text-dark"></i>
                    <strong class="text-uppercase small fw-bold text-dark" style="letter-spacing: 0.05em;">PRICING & DISCOUNT CONFIGURATION</strong>
                    <span class="badge bg-light text-dark border ms-auto"><?= e($currentCountry['code']) ?> (<?= e($currentCountry['currency_symbol']) ?>)</span>
                </div>

                <div class="row g-3 align-items-center mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Original Price (<?= e($currentCountry['currency_symbol']) ?>) *</label>
                        <input type="number" step="0.01" id="origPriceInput" name="original_price" class="form-control" placeholder="2499.00" value="2499.00" required data-symbol="<?= e($currentCountry['currency_symbol']) ?>" oninput="calculateLiveDiscount()">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Selling Price (<?= e($currentCountry['currency_symbol']) ?>) *</label>
                        <input type="number" step="0.01" id="sellingPriceInput" name="selling_price" class="form-control" placeholder="1499.00" value="1499.00" oninput="calculateLiveDiscount()">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Automatic Discount Preview</label>
                        <div id="discountPreviewText" class="p-2 border rounded bg-light small text-muted d-flex align-items-center justify-content-center" style="min-height: 38px;">
                            Enter prices above to calculate live discount
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Total Base Stock *</label>
                        <input type="number" name="stock_quantity" class="form-control" placeholder="30" value="30" min="0" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-bold text-dark mb-1">Sizes (Comma-separated)</label>
                        <input type="text" name="sizes" class="form-control font-monospace" placeholder="S,M,L,XL,XXL" value="S,M,L,XL,XXL">
                        <small class="text-muted" style="font-size: 0.72rem;">e.g. S,M,L,XL or 38,40,42,44</small>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">Low Stock Alert</label>
                        <input type="number" name="low_stock_threshold" class="form-control" placeholder="5" value="5" min="1">
                    </div>
                </div>
            </div>

            <!-- PRODUCT COLORS & DEDICATED PHOTOS CARD -->
            <div class="border rounded-3 p-3 p-md-4 mb-4" style="background: #ffffff; border-color: #e2e8f0;">
                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between pb-3 mb-3 border-bottom gap-2">
                    <div>
                        <h6 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2" style="font-size: 1rem;">
                            <span>🎨</span> Product Colors & Multi-Angle Photos per Color
                        </h6>
                        <p class="text-muted small mb-0" style="font-size: 0.82rem;">
                            Har color add karein aur us color ke jitne chahein utne photos (ek saath ya ek-ek karke) add karein. Purane photos replace nahi honge!
                        </p>
                    </div>
                    <button type="button" class="btn btn-outline-dark btn-sm fw-semibold d-flex align-items-center gap-1.5 px-3 shadow-xs text-nowrap align-self-start align-self-sm-center" onclick="addColorRow()" style="border-radius: 6px;">
                        <i class="bi bi-plus-lg text-dark"></i> Add Another Color
                    </button>
                </div>

                <!-- Dynamic Color & Photo Rows Container -->
                <div id="colorPhotosContainer" class="d-flex flex-column gap-3">
                    <!-- Populated dynamically via JS -->
                </div>

                <input type="hidden" id="finalColorInput" name="color" value="Emerald Green, Midnight Black">
            </div>

            <!-- DESCRIPTIONS (Exact Match to Reference Image 2) -->
            <div class="mb-3">
                <label class="form-label small fw-bold text-dark mb-1">Short Description (Catalog Summary)</label>
                <textarea name="short_description" class="form-control" rows="2" placeholder="Crafted from 280 GSM luxury organic combed cotton / full-grain leather with gold branding..."></textarea>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-bold text-dark mb-1">Detailed Description & Fabric Specs (HTML supported)</label>
                <textarea name="detailed_description" class="form-control font-monospace small" rows="5" placeholder="<p>Detailed tailoring breakdown, care instructions, and fabric weights...</p>"></textarea>
            </div>

            <div class="mb-4">
                <label class="form-label small fw-bold text-dark mb-1">Leather Care & Conditioning Instructions</label>
                <input type="text" name="care_instructions" class="form-control" placeholder="e.g. Condition biannually with natural beeswax leather balm; protect from prolonged precipitation.">
            </div>


            <!-- PERSONALIZATION / ADD-ON CONFIGURATION CARD -->
            <div class="border rounded-3 p-3 p-md-4 mb-4" style="background: #ffffff; border-color: #e2e8f0;">
                <div class="d-flex align-items-center justify-content-between pb-3 mb-3 border-bottom">
                    <div>
                        <h6 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2" style="font-size: 1rem;">
                            <span>✨</span> Personalization & Add-On Customization
                        </h6>
                        <p class="text-muted small mb-0" style="font-size: 0.82rem;">
                            Enable custom monogramming, bespoke initials, or add-ons specifically for this garment.
                        </p>
                    </div>
                    <div class="form-check form-switch fs-5">
                        <input class="form-check-input cursor-pointer" type="checkbox" name="has_personalization" value="1" id="hasPersonalizationSwitch" onchange="document.getElementById('personalizationConfigBox').classList.toggle('d-none', !this.checked)">
                    </div>
                </div>

                <div id="personalizationConfigBox" class="d-none">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">Add-On Feature Title</label>
                            <input type="text" name="personalization_title" class="form-control" value="Personalization / Add-On" placeholder="Personalization / Add-On">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">Add-On Price (0 for Complimentary)</label>
                            <div class="input-group">
                                <span class="input-group-text"><?= e($currentCountry['currency_symbol'] ?? '$') ?></span>
                                <input type="number" step="0.01" min="0" name="personalization_price" class="form-control" value="0.00" placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark mb-1">Description & Conditions</label>
                            <input type="text" name="personalization_description" class="form-control" value="Complimentary bespoke debossing or 24k gold hot foil stamping." placeholder="e.g. Max 8 characters. Choose foil style or blind deboss.">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark mb-1">Available Finish / Style Options (Comma-separated)</label>
                            <input type="text" name="personalization_options" class="form-control" value="24k Gold Hot Foil, Blind Debossed Heat Stamp, Silver Foil Stamp" placeholder="24k Gold Hot Foil, Blind Debossed Heat Stamp, Silver Foil Stamp">
                        </div>
                    </div>
                </div>
            </div>

            <!-- MULTI-ANGLE & GALLERY PRODUCT IMAGES (Cumulative Multi-Photo Queue) -->
            <div class="border rounded-3 p-3 p-md-4 mb-4" style="background: #ffffff; border-color: #e2e8f0;">
                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between pb-3 mb-3 border-bottom gap-2">
                    <div>
                        <h6 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2" style="font-size: 1rem;">
                            <span>📸</span> Multi-Angle Gallery Photographs (Front, Back, Interior, Close-ups)
                        </h6>
                        <p class="text-muted small mb-0" style="font-size: 0.82rem;">
                            Aap ek saath multiple photos select kar sakte hain ya <strong>"+ Add Photos"</strong> par click karke ek-ek karke jitni chahein utni photos jodein. Sabhi photos gallery me dikhengi.
                        </p>
                    </div>
                    <button type="button" class="btn btn-dark btn-sm fw-semibold d-flex align-items-center gap-1.5 px-3 shadow-xs text-nowrap" onclick="document.getElementById('galleryTempPicker').click()" style="border-radius: 6px;">
                        <i class="bi bi-images"></i> + Add Gallery Photos
                    </button>
                </div>

                <!-- Real submitted file input (synced via DataTransfer) & cumulative temp picker -->
                <input type="file" id="galleryMasterInput" name="gallery_images[]" class="d-none" multiple accept="image/jpeg,image/png,image/webp,image/gif,image/avif">
                <input type="file" id="galleryTempPicker" class="d-none" multiple accept="image/jpeg,image/png,image/webp,image/gif,image/avif" onchange="appendGalleryFiles(this)">

                <div id="galleryDropZone" class="p-4 text-center rounded-3 border bg-light cursor-pointer mb-3" style="border-style: dashed !important; border-color: #cbd5e1 !important;" onclick="document.getElementById('galleryTempPicker').click()">
                    <i class="bi bi-cloud-arrow-up fs-2 text-warning d-block mb-1"></i>
                    <div class="fw-semibold text-dark small">Click here or drag &amp; drop multiple product photos</div>
                    <div class="text-muted" style="font-size: 0.75rem;">JPG, PNG, WEBP, GIF, AVIF supported &bull; Har baar nayi photos list me judengi (purani nahi hatengi)</div>
                </div>

                <div id="galleryPreviewCount" class="small fw-bold text-success mb-2 d-none"></div>
                <div id="galleryPreviewGrid" class="row g-3"></div>
                <datalist id="createColorDatalist"></datalist>
            </div>

            <!-- HOMEPAGE BESTSELLER, NEW ARRIVALS & DISPLAY CONFIGURATION -->
            <div class="border rounded-3 p-3 p-md-4 mb-4" style="background: #ffffff; border-color: #e2e8f0;">
                <div class="d-flex align-items-center justify-content-between pb-3 mb-3 border-bottom">
                    <div class="me-3">
                        <h6 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2" style="font-size: 1rem;">
                            <span class="text-primary fs-5">✨</span> Add to "New Arrivals" Category in Shop?
                        </h6>
                        <p class="text-muted small mb-0" style="font-size: 0.82rem;">
                            Chuniye ki is product ko website ke <strong>Collections / Shop</strong> page par <strong>"New Arrivals"</strong> category ke andar show karna hai ya nahi.
                        </p>
                    </div>
                    <div class="form-check form-switch fs-4">
                        <input class="form-check-input cursor-pointer" type="checkbox" name="is_new_arrival" value="1" id="newArrivalSwitch" checked>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between pb-3 mb-3 border-bottom">
                    <div class="me-3">
                        <h6 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2" style="font-size: 1rem;">
                            <span class="text-warning fs-5">★</span> Showcase in Homepage "Best Selling Pieces" Section?
                        </h6>
                        <p class="text-muted small mb-0" style="font-size: 0.82rem;">
                            Chuniye ki is product ko website ke homepage par <strong>"Best Selling Pieces"</strong> section me show karna hai ya nahi.
                        </p>
                    </div>
                    <div class="form-check form-switch fs-4">
                        <input class="form-check-input cursor-pointer" type="checkbox" name="is_bestseller" value="1" id="bestsellerSwitch">
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-4 pt-1">
                    <div class="form-check">
                        <input class="form-check-input cursor-pointer" type="checkbox" name="is_featured" value="1" id="featCheck">
                        <label class="form-check-label small fw-semibold text-dark cursor-pointer" for="featCheck">
                            Featured in Spotlight
                        </label>
                    </div>
                </div>
            </div>

            <!-- SUBMIT BUTTON (Exact Match to Reference Image 3) -->
            <div class="mt-4">
                <button type="submit" class="btn btn-dark btn-lg w-100 fw-bold d-flex align-items-center justify-content-center gap-2 shadow-sm" style="background: #0f382a !important; border-color: #0f382a; padding: 13px; border-radius: 6px; letter-spacing: 0.05em; font-size: 0.95rem;">
                    <i class="bi bi-save2"></i> PUBLISH GARMENT TO CATALOG
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Dynamic Script for Colors, Slug, and Live Discount Calculation -->
<script>
// Prevent double form submissions
document.getElementById('createProductForm').addEventListener('submit', function(e) {
    if (this.dataset.submitting === 'true') {
        e.preventDefault();
        return false;
    }
    this.dataset.submitting = 'true';
    const btn = this.querySelector('button[type="submit"]');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Publishing Garment...';
    }
});

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Live Discount Calculator (Image 1)
function calculateLiveDiscount() {
    const origInput = document.getElementById('origPriceInput');
    const sellInput = document.getElementById('sellingPriceInput');
    const preview = document.getElementById('discountPreviewText');
    if (!origInput || !sellInput || !preview) return;

    const orig = parseFloat(origInput.value);
    const sell = parseFloat(sellInput.value);
    const symbol = origInput.dataset.symbol || '$';

    if (!isNaN(orig) && orig > 0 && !isNaN(sell) && sell > 0 && sell < orig) {
        const pct = Math.round(((orig - sell) / orig) * 100);
        const save = (orig - sell).toFixed(2);
        preview.innerHTML = `<span class="badge bg-danger me-1 font-monospace">${pct}% OFF</span> <span class="text-success fw-bold small">Customer saves ${symbol}${save}</span>`;
    } else if (!isNaN(orig) && !isNaN(sell) && sell >= orig) {
        preview.innerHTML = `<span class="badge bg-secondary me-1">Regular Price</span> <span class="text-muted small">No discount applied</span>`;
    } else {
        preview.innerHTML = `Enter prices above to calculate live discount`;
    }
}

let colorRowCounter = 0;
const colorRowFiles = {};
let galleryItems = [];
let selectedPrimaryGalleryIdx = 0;

// Add another color row with multi-photo support
function addColorRow(colorName = '') {
    const container = document.getElementById('colorPhotosContainer');
    const rowIdx = colorRowCounter++;
    colorRowFiles[rowIdx] = [];

    const row = document.createElement('div');
    row.className = 'color-photo-row p-3 border rounded-3 bg-white shadow-xs';
    row.style.borderColor = '#e2e8f0';
    row.dataset.rowIdx = rowIdx;

    row.innerHTML = `
        <div class="row g-3 align-items-start">
            <div class="col-md-4">
                <label class="form-label small fw-bold text-dark mb-1">Color Name</label>
                <input type="text" name="color_names[${rowIdx}]" class="form-control color-name-input" placeholder="e.g. Emerald Green" value="${escapeHtml(colorName)}" required oninput="syncFinalColors()">
            </div>
            <div class="col-md-7">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <label class="form-label small fw-bold text-dark mb-0">Color Photos (Multiple Angles Allowed)</label>
                    <button type="button" class="btn btn-outline-dark btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="triggerColorPicker(${rowIdx})">
                        <i class="bi bi-plus-circle me-1"></i> Add Photos
                    </button>
                </div>
                <input type="file" name="color_photos[${rowIdx}][]" id="colorMasterInput_${rowIdx}" class="d-none" multiple accept="image/jpeg,image/png,image/webp,image/gif,image/avif">
                <input type="file" id="colorTempPicker_${rowIdx}" class="d-none" multiple accept="image/jpeg,image/png,image/webp,image/gif,image/avif" onchange="appendColorFiles(${rowIdx}, this)">
                <div id="colorThumbs_${rowIdx}" class="d-flex flex-wrap gap-2 p-2 border rounded bg-light min-h-40 align-items-center" style="min-height: 44px; cursor: pointer;" onclick="triggerColorPicker(${rowIdx})">
                    <span class="text-muted small"><i class="bi bi-camera me-1"></i> Click "+ Add Photos" to attach 1 or multiple images for this color</span>
                </div>
            </div>
            <div class="col-md-1 col-auto text-end pt-md-4">
                <button type="button" class="btn btn-outline-danger d-inline-flex align-items-center justify-content-center" style="width: 38px; height: 38px; border-radius: 6px;" onclick="removeColorRow(this)" title="Remove this color">
                    <i class="bi bi-trash fs-6"></i>
                </button>
            </div>
        </div>
    `;

    container.appendChild(row);
    syncFinalColors();
}

function triggerColorPicker(rowIdx) {
    const picker = document.getElementById(`colorTempPicker_${rowIdx}`);
    if (picker) picker.click();
}

function appendColorFiles(rowIdx, pickerInput) {
    if (!pickerInput.files || pickerInput.files.length === 0) return;
    if (!colorRowFiles[rowIdx]) colorRowFiles[rowIdx] = [];
    Array.from(pickerInput.files).forEach(file => {
        colorRowFiles[rowIdx].push(file);
    });
    pickerInput.value = '';
    syncColorRowInput(rowIdx);
    renderColorThumbs(rowIdx);
}

function removeColorFile(rowIdx, fileIdx, evt) {
    if (evt) evt.stopPropagation();
    if (!colorRowFiles[rowIdx]) return;
    colorRowFiles[rowIdx].splice(fileIdx, 1);
    syncColorRowInput(rowIdx);
    renderColorThumbs(rowIdx);
}

function syncColorRowInput(rowIdx) {
    const master = document.getElementById(`colorMasterInput_${rowIdx}`);
    if (!master) return;
    const dt = new DataTransfer();
    (colorRowFiles[rowIdx] || []).forEach(f => dt.items.add(f));
    master.files = dt.files;
}

function renderColorThumbs(rowIdx) {
    const box = document.getElementById(`colorThumbs_${rowIdx}`);
    if (!box) return;
    const files = colorRowFiles[rowIdx] || [];
    if (files.length === 0) {
        box.innerHTML = '<span class="text-muted small"><i class="bi bi-camera me-1"></i> Click "+ Add Photos" to attach 1 or multiple images for this color</span>';
        return;
    }
    box.innerHTML = '';
    files.forEach((file, idx) => {
        const wrap = document.createElement('div');
        wrap.className = 'position-relative border rounded bg-white shadow-xs';
        wrap.style.cssText = 'width: 62px; height: 62px; overflow: hidden;';
        wrap.onclick = e => e.stopPropagation();

        const img = document.createElement('img');
        img.style.cssText = 'width: 100%; height: 100%; object-fit: cover;';
        const reader = new FileReader();
        reader.onload = e => { img.src = e.target.result; };
        reader.readAsDataURL(file);

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-danger btn-sm p-0 position-absolute top-0 end-0 d-flex align-items-center justify-content-center';
        delBtn.style.cssText = 'width: 18px; height: 18px; font-size: 11px; border-radius: 0 0 0 4px;';
        delBtn.innerHTML = '&times;';
        delBtn.title = 'Remove photo';
        delBtn.onclick = e => removeColorFile(rowIdx, idx, e);

        wrap.appendChild(img);
        wrap.appendChild(delBtn);
        box.appendChild(wrap);
    });
}

// Remove color row
function removeColorRow(btn) {
    const row = btn.closest('.color-photo-row');
    if (row) {
        const idx = row.dataset.rowIdx;
        delete colorRowFiles[idx];
        row.remove();
        syncFinalColors();
        const container = document.getElementById('colorPhotosContainer');
        if (container.querySelectorAll('.color-photo-row').length === 0) {
            addColorRow('');
        }
    }
}

// Cumulative Gallery Uploader
function appendGalleryFiles(pickerInput) {
    if (!pickerInput.files || pickerInput.files.length === 0) return;
    Array.from(pickerInput.files).forEach(file => {
        galleryItems.push({ file: file, color: '', angle: '' });
    });
    pickerInput.value = '';
    if (selectedPrimaryGalleryIdx >= galleryItems.length) {
        selectedPrimaryGalleryIdx = 0;
    }
    syncGalleryMasterInput();
    renderGalleryPreviewGrid();
}

function removeGalleryItem(idx) {
    galleryItems.splice(idx, 1);
    if (selectedPrimaryGalleryIdx === idx) {
        selectedPrimaryGalleryIdx = 0;
    } else if (selectedPrimaryGalleryIdx > idx) {
        selectedPrimaryGalleryIdx--;
    }
    syncGalleryMasterInput();
    renderGalleryPreviewGrid();
}

function syncGalleryMasterInput() {
    const master = document.getElementById('galleryMasterInput');
    if (!master) return;
    const dt = new DataTransfer();
    galleryItems.forEach(item => dt.items.add(item.file));
    master.files = dt.files;
}

function renderGalleryPreviewGrid() {
    const grid = document.getElementById('galleryPreviewGrid');
    const countBanner = document.getElementById('galleryPreviewCount');
    if (!grid) return;

    grid.innerHTML = '';
    if (galleryItems.length === 0) {
        if (countBanner) countBanner.classList.add('d-none');
        return;
    }

    if (countBanner) {
        countBanner.textContent = `${galleryItems.length} gallery photo(s) ready to upload`;
        countBanner.classList.remove('d-none');
    }

    galleryItems.forEach((item, idx) => {
        const col = document.createElement('div');
        col.className = 'col-md-4 col-sm-6';

        const card = document.createElement('div');
        card.className = 'p-2.5 border rounded-3 bg-white shadow-xs h-100 d-flex flex-column gap-2 position-relative';
        card.style.borderColor = (idx === selectedPrimaryGalleryIdx) ? '#c5a059' : '#e2e8f0';

        const topRow = document.createElement('div');
        topRow.className = 'd-flex align-items-center gap-2';

        const imgBox = document.createElement('div');
        imgBox.className = 'border rounded bg-light flex-shrink-0';
        imgBox.style.cssText = 'width: 64px; height: 64px; overflow: hidden;';
        const img = document.createElement('img');
        img.style.cssText = 'width: 100%; height: 100%; object-fit: cover;';
        const reader = new FileReader();
        reader.onload = e => { img.src = e.target.result; };
        reader.readAsDataURL(item.file);
        imgBox.appendChild(img);

        const info = document.createElement('div');
        info.className = 'flex-grow-1 min-w-0';
        info.innerHTML = `
            <div class="small fw-bold text-dark text-truncate" title="${escapeHtml(item.file.name)}">${escapeHtml(item.file.name)}</div>
            <div class="form-check mt-1">
                <input class="form-check-input cursor-pointer" type="radio" name="primary_gallery_index" value="${idx}" id="primaryGal_${idx}" ${idx === selectedPrimaryGalleryIdx ? 'checked' : ''} onchange="selectedPrimaryGalleryIdx=${idx}; renderGalleryPreviewGrid();">
                <label class="form-check-label small fw-semibold text-dark cursor-pointer" for="primaryGal_${idx}" style="font-size: 0.74rem;">Primary Cover</label>
            </div>
        `;

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-outline-danger btn-sm px-1.5 py-0.5 align-self-start';
        delBtn.innerHTML = '<i class="bi bi-x-lg"></i>';
        delBtn.title = 'Remove photo';
        delBtn.onclick = () => removeGalleryItem(idx);

        topRow.appendChild(imgBox);
        topRow.appendChild(info);
        topRow.appendChild(delBtn);

        const metaRow = document.createElement('div');
        metaRow.className = 'row g-2';
        metaRow.innerHTML = `
            <div class="col-6">
                <input type="text" name="gallery_colors[${idx}]" list="createColorDatalist" class="form-control form-control-sm" placeholder="Color (Optional)" value="${escapeHtml(item.color)}" oninput="galleryItems[${idx}].color = this.value">
            </div>
            <div class="col-6">
                <input type="text" name="gallery_angles[${idx}]" class="form-control form-control-sm" placeholder="Angle (e.g. Back)" value="${escapeHtml(item.angle)}" oninput="galleryItems[${idx}].angle = this.value">
            </div>
        `;

        card.appendChild(topRow);
        card.appendChild(metaRow);
        col.appendChild(card);
        grid.appendChild(col);
    });
}

// Sync comma-separated colors list into hidden input and datalist
function syncFinalColors() {
    const inputs = document.querySelectorAll('.color-name-input');
    const names = [];
    inputs.forEach(inp => {
        const val = inp.value.trim();
        if (val && !names.includes(val)) {
            names.push(val);
        }
    });
    const finalInput = document.getElementById('finalColorInput');
    if (finalInput) {
        finalInput.value = names.join(', ');
    }
    const datalist = document.getElementById('createColorDatalist');
    if (datalist) {
        datalist.innerHTML = names.map(n => `<option value="${escapeHtml(n)}"></option>`).join('');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // 1. Auto-Slug generator
    const titleInput = document.getElementById('prodTitle');
    const slugInput = document.getElementById('prodSlug');
    if (titleInput && slugInput) {
        titleInput.addEventListener('input', function() {
            if (!slugInput.dataset.touched) {
                slugInput.value = titleInput.value.toLowerCase()
                    .replace(/[^\w\s-]/g, '')
                    .trim()
                    .replace(/[\s_-]+/g, '-')
                    .replace(/^-+|-+$/g, '');
            }
        });
        slugInput.addEventListener('input', function() {
            slugInput.dataset.touched = 'true';
        });
    }

    // 2. Drag and drop on galleryDropZone
    const dropZone = document.getElementById('galleryDropZone');
    if (dropZone) {
        ['dragenter', 'dragover'].forEach(evt => {
            dropZone.addEventListener(evt, e => {
                e.preventDefault();
                e.stopPropagation();
                dropZone.classList.add('border-warning', 'bg-white');
            });
        });
        ['dragleave', 'drop'].forEach(evt => {
            dropZone.addEventListener(evt, e => {
                e.preventDefault();
                e.stopPropagation();
                dropZone.classList.remove('border-warning', 'bg-white');
            });
        });
        dropZone.addEventListener('drop', e => {
            const files = e.dataTransfer ? e.dataTransfer.files : null;
            if (files && files.length > 0) {
                Array.from(files).forEach(f => galleryItems.push({ file: f, color: '', angle: '' }));
                syncGalleryMasterInput();
                renderGalleryPreviewGrid();
            }
        });
    }

    // 3. Initialize default rows matching reference spec
    addColorRow('Emerald Green');
    addColorRow('Midnight Black');

    // 4. Initial discount calculation
    calculateLiveDiscount();
});
</script>

<?php require __DIR__ . '/../layouts/admin_footer.php'; ?>
