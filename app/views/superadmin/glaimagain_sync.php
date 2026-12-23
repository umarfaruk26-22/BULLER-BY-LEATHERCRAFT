<?php
use App\Core\Auth;
$pageTitle = 'GLAIMAGAIN External Catalog Sync';
$csrfToken = Auth::csrfToken();
$connectUrl = url('superadmin/glaimagain-sync/connect');
$disconnectUrl = url('superadmin/glaimagain-sync/disconnect');
$previewUrl = url('superadmin/glaimagain-sync/preview');
$downloadUrl = url('superadmin/glaimagain-sync/download');
require __DIR__ . '/../layouts/admin_header.php';
?>

<div class="container-fluid p-0 pb-5" style="max-width: 1280px; margin: 0 auto;">
    <!-- Page Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h1 class="h3 font-serif mb-1 d-flex align-items-center gap-2" style="color: var(--color-espresso-deep);">
                <i class="bi bi-cloud-arrow-down-fill text-warning"></i> External Catalog Sync &amp; Desktop Export
            </h1>
            <p class="text-muted small mb-0">
                Paste your read-only <strong>GLAIMAGAIN</strong> API key to filter, choose exact product details, and download everything directly to your desktop as a ZIP, CSV, or JSON package.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span id="connStatusPill" class="badge bg-secondary px-3 py-2">
                <i class="bi bi-circle-fill me-1" style="font-size: 0.55rem;"></i> Not Connected
            </span>
        </div>
    </div>

    <!-- Alert Area -->
    <div id="syncAlertBox" class="d-none mb-4"></div>

    <!-- STEP 1: API CONNECTION CARD -->
    <div class="bg-white border rounded-3 p-4 shadow-soft mb-4" style="border-top: 4px solid var(--color-gold) !important;">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3 pb-2 border-bottom">
            <h5 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2" style="font-size: 1.05rem;">
                <span class="badge bg-dark text-warning rounded-pill">1</span>
                Connect to GLAIMAGAIN API
            </h5>
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($syncStatus['has_saved'])): ?>
                    <span id="savedKeyBadge" class="badge bg-light text-dark border font-monospace">
                        <i class="bi bi-lock-fill text-success me-1"></i>Saved: <?= e($syncStatus['key_prefix']) ?>••••
                    </span>
                <?php endif; ?>
                <button type="button" id="disconnectBtn" class="btn btn-outline-danger btn-sm d-none">
                    <i class="bi bi-plug me-1"></i> Disconnect &amp; Clear Key
                </button>
            </div>
        </div>

        <form id="connectForm" class="row g-3 align-items-end">
            <div class="col-lg-5">
                <label class="form-label small fw-bold text-dark mb-1">GLAIMAGAIN Base URL *</label>
                <input type="text" id="apiBaseUrl" class="form-control font-monospace" value="<?= e($syncStatus['base_url'] ?? 'https://glaimagain.com') ?>" placeholder="https://glaimagain.com" required>
                <small class="text-muted" style="font-size: 0.72rem;">Website URL or <code>/api/v1</code> prefix — both work automatically.</small>
            </div>
            <div class="col-lg-5">
                <label class="form-label small fw-bold text-dark mb-1">Read-Only API Key <?= !empty($syncStatus['has_saved']) ? '(leave blank to use saved key)' : '*' ?></label>
                <div class="input-group">
                    <input type="password" id="apiKeyInput" class="form-control font-monospace" placeholder="<?= !empty($syncStatus['has_saved']) ? 'Using saved encrypted key — paste to replace' : 'gla_live_...' ?>" autocomplete="off">
                    <button type="button" class="btn btn-outline-secondary" id="toggleKeyVisibility" title="Show / Hide API Key">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <div class="form-check mt-1">
                    <input class="form-check-input" type="checkbox" id="saveEncryptedCheck" checked>
                    <label class="form-check-label small text-muted" for="saveEncryptedCheck" style="font-size: 0.74rem;">
                        Save key encrypted (AES-256-GCM) for future sessions
                    </label>
                </div>
            </div>
            <div class="col-lg-2 d-grid">
                <button type="submit" id="connectBtn" class="btn btn-dark fw-bold py-2" style="background: #120b06 !important; border-color: #120b06;">
                    <i class="bi bi-lightning-charge-fill text-warning me-1"></i> Connect
                </button>
                <div class="mt-1 d-none d-lg-block" style="height: 20px;"></div>
            </div>
        </form>

        <!-- Connected Store Summary Banner -->
        <div id="connectedSummary" class="d-none mt-3 pt-3 border-top">
            <div class="row g-2 small">
                <div class="col-md-3 col-6">
                    <div class="p-2 bg-light rounded border">
                        <div class="text-muted" style="font-size: 0.7rem;">SOURCE STORE</div>
                        <div class="fw-bold text-dark" id="sumStoreName">—</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="p-2 bg-light rounded border">
                        <div class="text-muted" style="font-size: 0.7rem;">PRODUCTS (ACTIVE / TOTAL)</div>
                        <div class="fw-bold text-dark" id="sumProductCounts">—</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="p-2 bg-light rounded border">
                        <div class="text-muted" style="font-size: 0.7rem;">DATE RANGE &amp; TIMEZONE</div>
                        <div class="fw-bold text-dark" id="sumDateRange">—</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="p-2 bg-light rounded border">
                        <div class="text-muted" style="font-size: 0.7rem;">KEY SCOPES</div>
                        <div id="sumScopes" class="d-flex flex-wrap gap-1 mt-1"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- STEP 2: SELECTION & FILTER INTERFACE (Hidden until connected) -->
    <div id="workspaceSection" class="d-none">
        <div class="row g-4 mb-4">
            <!-- Left: Filters Card -->
            <div class="col-lg-7">
                <div class="bg-white border rounded-3 p-4 shadow-soft h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <h5 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2" style="font-size: 1.05rem;">
                            <span class="badge bg-dark text-warning rounded-pill">2</span>
                            Filter Products to Fetch
                        </h5>
                        <button type="button" id="resetFiltersBtn" class="btn btn-link btn-sm text-decoration-none text-muted p-0">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filters
                        </button>
                    </div>

                    <!-- Date Filter -->
                    <div class="p-3 bg-light rounded border mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <span class="small fw-bold text-dark"><i class="bi bi-calendar-event text-warning me-1"></i> Date Filter</span>
                            <div class="btn-group btn-group-sm" role="group">
                                <input type="radio" class="btn-check" name="date_mode" id="dateModeUpTo" value="up_to" checked>
                                <label class="btn btn-outline-dark" for="dateModeUpTo">Up to Date</label>
                                <input type="radio" class="btn-check" name="date_mode" id="dateModeRange" value="range">
                                <label class="btn btn-outline-dark" for="dateModeRange">Date Range</label>
                            </div>
                        </div>
                        <div class="row g-2 align-items-end">
                            <div class="col-sm-4">
                                <label class="form-label small text-muted mb-1">Date Type</label>
                                <select id="dateField" class="form-select form-select-sm">
                                    <option value="created_at">Created Date</option>
                                    <option value="updated_at">Last Updated Date</option>
                                </select>
                            </div>
                            <div class="col-sm-8" id="upToDateWrap">
                                <label class="form-label small text-muted mb-1">Include all products added up to (leave blank for all dates)</label>
                                <input type="date" id="upToDate" class="form-control form-control-sm">
                            </div>
                            <div class="col-sm-4 d-none" id="dateFromWrap">
                                <label class="form-label small text-muted mb-1">From Date</label>
                                <input type="date" id="dateFrom" class="form-control form-control-sm">
                            </div>
                            <div class="col-sm-4 d-none" id="dateToWrap">
                                <label class="form-label small text-muted mb-1">To Date</label>
                                <input type="date" id="dateTo" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div class="text-muted mt-1" style="font-size: 0.7rem;">
                            <i class="bi bi-info-circle me-1"></i> Evaluated in source timezone (<span id="tzLabel">Asia/Kolkata</span>) to avoid UTC day-boundary mismatches.
                        </div>
                    </div>

                    <!-- Search / Status / Sort / Price -->
                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-bold mb-1">Search (Name / SKU)</label>
                            <input type="text" id="filterSearch" class="form-control form-control-sm" placeholder="e.g. Blazer, GLA-TSH...">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label small fw-bold mb-1">Status</label>
                            <select id="filterStatus" class="form-select form-select-sm">
                                <option value="all">All Statuses</option>
                                <option value="active">Active Only</option>
                                <option value="inactive">Inactive Only</option>
                            </select>
                        </div>
                        <div class="col-md-4 col-6">
                            <label class="form-label small fw-bold mb-1">Sort By</label>
                            <select id="filterSort" class="form-select form-select-sm">
                                <option value="newest">Newest First</option>
                                <option value="oldest">Oldest First</option>
                                <option value="updated_desc">Recently Updated</option>
                                <option value="price_asc">Price: Low → High</option>
                                <option value="price_desc">Price: High → Low</option>
                                <option value="name_asc">Name: A → Z</option>
                                <option value="stock_desc">Stock: High → Low</option>
                            </select>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label small fw-bold mb-1">Min Price (₹)</label>
                            <input type="number" step="1" min="0" id="filterMinPrice" class="form-control form-control-sm" placeholder="Any">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label small fw-bold mb-1">Max Price (₹)</label>
                            <input type="number" step="1" min="0" id="filterMaxPrice" class="form-control form-control-sm" placeholder="Any">
                        </div>
                        <div class="col-md-6 d-flex flex-wrap align-items-end gap-3 pb-1">
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" id="filterInStock">
                                <label class="form-check-label small" for="filterInStock">In Stock Only</label>
                            </div>
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" id="filterFeatured">
                                <label class="form-check-label small" for="filterFeatured">Featured</label>
                            </div>
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" id="filterNewArrival">
                                <label class="form-check-label small" for="filterNewArrival">New Arrival</label>
                            </div>
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" id="filterBestSeller">
                                <label class="form-check-label small" for="filterBestSeller">Best Seller</label>
                            </div>
                        </div>
                    </div>

                    <!-- Categories -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-bold mb-0">Categories</label>
                            <span class="small">
                                <a href="#" class="text-decoration-none me-2" id="catSelectAll">All</a>
                                <a href="#" class="text-decoration-none text-muted" id="catClearAll">Clear</a>
                            </span>
                        </div>
                        <div id="categoriesList" class="d-flex flex-wrap gap-2 p-2 bg-light rounded border" style="max-height: 115px; overflow-y: auto;">
                            <span class="small text-muted">No categories loaded.</span>
                        </div>
                    </div>

                    <!-- Sizes & Colors -->
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold mb-1">Sizes (optional filter)</label>
                            <div id="sizesList" class="d-flex flex-wrap gap-1 p-2 bg-light rounded border" style="max-height: 85px; overflow-y: auto;">
                                <span class="small text-muted">—</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold mb-1">Colors (optional filter)</label>
                            <div id="colorsList" class="d-flex flex-wrap gap-1 p-2 bg-light rounded border" style="max-height: 85px; overflow-y: auto;">
                                <span class="small text-muted">—</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="button" id="fetchPreviewBtn" class="btn btn-dark fw-bold py-2" style="background: #0f382a !important; border-color: #0f382a;">
                            <i class="bi bi-search me-1"></i> Fetch Matching Products &amp; Preview
                        </button>
                    </div>
                </div>
            </div>

            <!-- Right: Field Selection Card -->
            <div class="col-lg-5">
                <div class="bg-white border rounded-3 p-4 shadow-soft h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <h5 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2" style="font-size: 1.05rem;">
                            <i class="bi bi-check2-square text-warning"></i> Details to Include
                        </h5>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary" id="fieldsSelectAll">All</button>
                            <button type="button" class="btn btn-outline-secondary" id="fieldsPresetRec">Default</button>
                            <button type="button" class="btn btn-outline-secondary" id="fieldsClearAll">None</button>
                        </div>
                    </div>

                    <div id="fieldsContainer" class="flex-grow-1 overflow-auto pe-1" style="max-height: 390px;">
                        <span class="small text-muted">Connect to load exportable fields.</span>
                    </div>

                    <div class="mt-3 pt-3 border-top">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="downloadImagesCheck" checked>
                            <label class="form-check-label small fw-bold text-dark" for="downloadImagesCheck">
                                <i class="bi bi-images text-warning me-1"></i> Download actual image files into ZIP
                            </label>
                            <div class="text-muted" style="font-size: 0.7rem;">Bundles images in <code>images/{SKU}/</code> folder (ZIP format only).</div>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="stripHtmlCheck" checked>
                            <label class="form-check-label small fw-bold text-dark" for="stripHtmlCheck">
                                <i class="bi bi-file-earmark-text text-warning me-1"></i> Convert HTML descriptions to plain text
                            </label>
                            <div class="text-muted" style="font-size: 0.7rem;">Recommended for clean Excel / CSV cells. Turn off to keep raw HTML.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- PREVIEW TABLE CARD -->
        <div class="bg-white border rounded-3 shadow-soft mb-4">
            <div class="p-3 border-bottom d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-table text-warning me-1"></i> Matching Products Preview
                    </h6>
                    <span id="previewCountBadge" class="badge bg-dark text-warning">0 matched</span>
                </div>
                <div class="d-flex align-items-center gap-3 flex-wrap small">
                    <div class="form-check form-check-inline mb-0">
                        <input class="form-check-input" type="radio" name="selection_mode" id="modeAll" value="all" checked>
                        <label class="form-check-label fw-semibold" for="modeAll">Export ALL matching filter</label>
                    </div>
                    <div class="form-check form-check-inline mb-0">
                        <input class="form-check-input" type="radio" name="selection_mode" id="modeSelected" value="selected">
                        <label class="form-check-label fw-semibold" for="modeSelected">Only checked (<span id="checkedCountText">0</span>)</label>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 38px;">
                                <input type="checkbox" class="form-check-input" id="selectPageCheckbox" title="Select/Deselect this page">
                            </th>
                            <th style="width: 64px;">Photo</th>
                            <th>Product &amp; SKU</th>
                            <th>Category</th>
                            <th>Pricing (₹)</th>
                            <th>Sizes / Colors</th>
                            <th>Stock</th>
                            <th>Status</th>
                            <th>Created (IST)</th>
                        </tr>
                    </thead>
                    <tbody id="previewTableBody">
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                Click <strong>Fetch Matching Products &amp; Preview</strong> to inspect products before downloading.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="p-3 border-top d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 bg-light rounded-bottom">
                <div class="small text-muted" id="paginationInfo">Page 0 of 0</div>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-dark" id="prevPageBtn" disabled><i class="bi bi-chevron-left"></i> Previous</button>
                    <button type="button" class="btn btn-outline-dark" id="nextPageBtn" disabled>Next <i class="bi bi-chevron-right"></i></button>
                </div>
            </div>
        </div>

        <!-- STEP 3: DOWNLOAD BAR -->
        <div class="bg-dark text-white rounded-3 p-4 shadow-lg border border-warning" style="background: linear-gradient(135deg, #120b06 0%, #24170c 100%) !important;">
            <div class="row g-3 align-items-center">
                <div class="col-lg-5">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="badge bg-warning text-dark rounded-pill">3</span>
                        <h5 class="fw-bold mb-0 font-serif text-warning">Download to Local Desktop</h5>
                    </div>
                    <div class="small text-light opacity-75" id="exportSummaryLine">
                        Ready to export matching products with selected details.
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="d-flex flex-wrap gap-2">
                        <input type="radio" class="btn-check" name="export_format" id="fmtZip" value="zip" checked>
                        <label class="btn btn-outline-warning btn-sm" for="fmtZip"><i class="bi bi-file-earmark-zip me-1"></i>ZIP (CSV+JSON+Images)</label>

                        <input type="radio" class="btn-check" name="export_format" id="fmtCsv" value="csv">
                        <label class="btn btn-outline-warning btn-sm" for="fmtCsv"><i class="bi bi-filetype-csv me-1"></i>CSV (Excel)</label>

                        <input type="radio" class="btn-check" name="export_format" id="fmtJson" value="json">
                        <label class="btn btn-outline-warning btn-sm" for="fmtJson"><i class="bi bi-filetype-json me-1"></i>JSON</label>
                    </div>
                </div>
                <div class="col-lg-3 d-grid">
                    <button type="button" id="downloadBtn" class="btn btn-warning fw-bold py-2 text-dark">
                        <i class="bi bi-download me-1"></i> GET &amp; DOWNLOAD
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Hidden Form for Streaming File Download -->
<form id="hiddenDownloadForm" method="POST" action="<?= e($downloadUrl) ?>" class="d-none"></form>

<script>
(() => {
    const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
    const URL_CONNECT = <?= json_encode($connectUrl) ?>;
    const URL_DISCONNECT = <?= json_encode($disconnectUrl) ?>;
    const URL_PREVIEW = <?= json_encode($previewUrl) ?>;
    let hasSaved = <?= json_encode(!empty($syncStatus['has_saved'])) ?>;
    const AUTO_CONNECT = <?= json_encode(!empty($autoConnect)) ?>;

    const state = {
        connected: false,
        scopes: [],
        timezone: 'Asia/Kolkata',
        totalMatched: 0,
        page: 1,
        totalPages: 0,
        selectedIds: new Set(),
        currentPageIds: [],
        exportableFields: [],
    };

    const $ = (id) => document.getElementById(id);

    function esc(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function showAlert(type, msg) {
        const box = $('syncAlertBox');
        const icon = type === 'success' ? 'bi-check-circle-fill' : (type === 'danger' ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill');
        box.className = `alert alert-${type} alert-dismissible fade show small mb-4`;
        box.innerHTML = `<i class="bi ${icon} me-2"></i>${esc(msg)}<button type="button" class="btn-close" onclick="document.getElementById('syncAlertBox').classList.add('d-none')"></button>`;
    }

    function clearAlert() {
        $('syncAlertBox').classList.add('d-none');
    }

    async function postJson(url, payload) {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN,
            },
            body: JSON.stringify({ ...payload, csrf_token: CSRF_TOKEN }),
        });
        const data = await res.json().catch(() => ({ success: false, message: `Server returned HTTP ${res.status}` }));
        if (!res.ok && !data.message) {
            data.message = `HTTP ${res.status}`;
        }
        return data;
    }

    function setConnUI(isConnected, info = null) {
        state.connected = isConnected;
        const pill = $('connStatusPill');
        if (isConnected) {
            pill.className = 'badge bg-success px-3 py-2';
            pill.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i> Connected`;
            $('workspaceSection').classList.remove('d-none');
            $('connectedSummary').classList.remove('d-none');
            $('disconnectBtn').classList.remove('d-none');

            const p = info.ping || {};
            state.scopes = p.scopes || [];
            state.timezone = p.timezone || 'Asia/Kolkata';
            $('tzLabel').textContent = state.timezone;
            $('sumStoreName').textContent = p.store_name || 'GLAIMAGAIN';
            $('sumProductCounts').textContent = `${p.counts?.active ?? 0} active / ${p.total_products ?? 0} total (${p.counts?.categories ?? 0} cats)`;
            const dr = p.date_range || {};
            $('sumDateRange').textContent = `${dr.min_date || '—'} → ${dr.max_date || '—'} (${state.timezone === 'Asia/Kolkata' ? 'IST' : state.timezone})`;
            $('sumScopes').innerHTML = state.scopes.map(s =>
                `<span class="badge bg-dark text-warning" style="font-size:0.65rem;">${esc(s.replace('read:', ''))}</span>`
            ).join('') || '<span class="text-muted">None</span>';

            renderCategories(info.categories || []);
            renderChips('sizesList', info.meta?.sizes || [], 'size-filter');
            renderChips('colorsList', info.meta?.colors || [], 'color-filter');
            renderFields(info.meta?.exportable_fields || []);

            const hasImagesScope = state.scopes.includes('read:images');
            $('downloadImagesCheck').disabled = !hasImagesScope;
            if (!hasImagesScope) $('downloadImagesCheck').checked = false;

            if (info.key_prefix) {
                hasSaved = true;
                $('apiBaseUrl').value = info.base_url || $('apiBaseUrl').value;
                $('apiKeyInput').value = '';
                $('apiKeyInput').placeholder = 'Connected (' + info.key_prefix + '••••) — paste to replace';
            }
            updateExportSummary();
        } else {
            pill.className = 'badge bg-secondary px-3 py-2';
            pill.innerHTML = `<i class="bi bi-circle-fill me-1" style="font-size:0.55rem;"></i> Not Connected`;
            $('workspaceSection').classList.add('d-none');
            $('connectedSummary').classList.add('d-none');
            $('disconnectBtn').classList.add('d-none');
        }
    }

    function renderCategories(cats) {
        const el = $('categoriesList');
        if (!cats.length) {
            el.innerHTML = '<span class="small text-muted">No categories available.</span>';
            return;
        }
        el.innerHTML = cats.map(c => `
            <label class="badge bg-white text-dark border d-inline-flex align-items-center gap-1 py-1 px-2" style="cursor:pointer; font-weight:500;">
                <input type="checkbox" class="form-check-input m-0 cat-filter" value="${Number(c.id)}">
                ${esc(c.name)} <span class="text-muted">(${Number(c.product_count ?? 0)})</span>
            </label>
        `).join('');
    }

    function renderChips(containerId, items, cls) {
        const el = $(containerId);
        if (!items.length) {
            el.innerHTML = '<span class="small text-muted">None</span>';
            return;
        }
        el.innerHTML = items.map(val => `
            <label class="badge bg-white text-dark border d-inline-flex align-items-center gap-1 py-1 px-2" style="cursor:pointer; font-weight:500;">
                <input type="checkbox" class="form-check-input m-0 ${cls}" value="${esc(val)}">
                ${esc(val)}
            </label>
        `).join('');
    }

    function renderFields(fields) {
        state.exportableFields = fields;
        const container = $('fieldsContainer');
        if (!fields.length) {
            container.innerHTML = '<span class="small text-muted">No exportable fields returned.</span>';
            return;
        }
        const groups = {
            basic: 'Basic Info',
            description: 'Descriptions',
            pricing: 'Pricing & Stock',
            attributes: 'Sizes, Colors & Variants',
            flags: 'Merchandising Flags',
            media: 'Images & Media',
            extras: 'Extras & Reviews',
        };
        const grouped = {};
        fields.forEach(f => {
            const g = f.group || 'other';
            if (!grouped[g]) grouped[g] = [];
            grouped[g].push(f);
        });

        let html = '';
        Object.keys(grouped).forEach(g => {
            html += `<div class="mb-3">
                <div class="text-uppercase fw-bold text-muted mb-1" style="font-size:0.7rem; letter-spacing:0.05em;">${esc(groups[g] || g)}</div>
                <div class="row g-1">`;
            grouped[g].forEach(f => {
                html += `<div class="col-6">
                    <label class="d-flex align-items-center gap-2 p-1 rounded hover-bg small" style="cursor:pointer;">
                        <input type="checkbox" class="form-check-input m-0 export-field-cb" value="${esc(f.key)}" data-default="${f.default ? '1' : '0'}" ${f.default ? 'checked' : ''}>
                        <span>${esc(f.label)}</span>
                    </label>
                </div>`;
            });
            html += `</div></div>`;
        });
        container.innerHTML = html;
        container.querySelectorAll('.export-field-cb').forEach(cb => cb.addEventListener('change', updateExportSummary));
    }

    function getCheckedValues(selector) {
        return Array.from(document.querySelectorAll(selector + ':checked')).map(el => el.value);
    }

    function getFiltersPayload() {
        const dateMode = document.querySelector('input[name="date_mode"]:checked')?.value || 'up_to';
        return {
            date_mode: dateMode,
            date_field: $('dateField').value,
            up_to_date: $('upToDate').value,
            date_from: $('dateFrom').value,
            date_to: $('dateTo').value,
            search: $('filterSearch').value.trim(),
            status: $('filterStatus').value,
            sort: $('filterSort').value,
            min_price: $('filterMinPrice').value,
            max_price: $('filterMaxPrice').value,
            in_stock_only: $('filterInStock').checked ? '1' : '0',
            is_featured: $('filterFeatured').checked ? '1' : '0',
            is_new_arrival: $('filterNewArrival').checked ? '1' : '0',
            is_best_seller: $('filterBestSeller').checked ? '1' : '0',
            category_ids: getCheckedValues('.cat-filter'),
            sizes: getCheckedValues('.size-filter'),
            colors: getCheckedValues('.color-filter'),
        };
    }

    function updateExportSummary() {
        const fieldsCount = getCheckedValues('.export-field-cb').length;
        const mode = document.querySelector('input[name="selection_mode"]:checked')?.value || 'all';
        const fmt = document.querySelector('input[name="export_format"]:checked')?.value || 'zip';
        const prodCount = mode === 'selected' ? state.selectedIds.size : state.totalMatched;
        const imgOn = fmt === 'zip' && $('downloadImagesCheck').checked && getCheckedValues('.export-field-cb').includes('images');
        $('checkedCountText').textContent = state.selectedIds.size;
        $('exportSummaryLine').textContent = `${prodCount} product(s) • ${fieldsCount} detail field(s) • Format: ${fmt.toUpperCase()}${imgOn ? ' • Images included' : ''}`;
    }

    async function doConnect(useSaved = false) {
        clearAlert();
        const btn = $('connectBtn');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Connecting...`;

        try {
            const data = await postJson(URL_CONNECT, {
                base_url: $('apiBaseUrl').value.trim(),
                api_key: $('apiKeyInput').value.trim(),
                use_saved: useSaved ? 1 : 0,
                save_encrypted: $('saveEncryptedCheck').checked ? 1 : 0,
            });
            if (!data.success) {
                if (!useSaved) showAlert('danger', data.message || 'Connection failed.');
                setConnUI(false);
                return;
            }
            setConnUI(true, data);
            showAlert('success', `Connected to ${data.ping?.store_name || 'GLAIMAGAIN'} (${data.ping?.total_products ?? 0} products available). Fetching preview...`);
            await fetchPreview(1);
        } catch (err) {
            showAlert('danger', 'Network error while connecting: ' + err.message);
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }

    async function fetchPreview(page = 1) {
        if (!state.connected) return;
        const btn = $('fetchPreviewBtn');
        const orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Fetching...`;
        $('previewTableBody').innerHTML = `<tr><td colspan="9" class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Loading matching products...</td></tr>`;

        try {
            const payload = { ...getFiltersPayload(), page, per_page: 20 };
            const data = await postJson(URL_PREVIEW, payload);
            if (!data.success) {
                showAlert('danger', data.message || 'Failed to fetch products.');
                $('previewTableBody').innerHTML = `<tr><td colspan="9" class="text-center py-4 text-danger">${esc(data.message || 'Error')}</td></tr>`;
                return;
            }

            const meta = data.meta || {};
            const products = data.products || [];
            state.page = meta.page || 1;
            state.totalPages = meta.total_pages || 0;
            state.totalMatched = meta.total || 0;
            state.currentPageIds = products.map(p => Number(p.id));

            $('previewCountBadge').textContent = `${state.totalMatched} matched`;
            $('paginationInfo').textContent = state.totalPages > 0 ? `Page ${state.page} of ${state.totalPages} (${state.totalMatched} total)` : 'No products found';
            $('prevPageBtn').disabled = state.page <= 1;
            $('nextPageBtn').disabled = state.page >= state.totalPages;

            if (!products.length) {
                $('previewTableBody').innerHTML = `<tr><td colspan="9" class="text-center py-5 text-muted">No products match your selected filters. Try adjusting the date or category filter.</td></tr>`;
                updateExportSummary();
                return;
            }

            $('previewTableBody').innerHTML = products.map(p => {
                const id = Number(p.id);
                const img = (p.images && p.images[0] && p.images[0].url) ? p.images[0].url : '';
                const sizes = Array.isArray(p.sizes) ? p.sizes.join(', ') : (p.sizes || '—');
                const colors = Array.isArray(p.colors) ? p.colors.join(', ') : (p.colors || '—');
                const checked = state.selectedIds.has(id) ? 'checked' : '';
                const statusBadge = p.status === 'active'
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-secondary">Inactive</span>';
                const disc = Number(p.discount_percent || 0);

                return `<tr>
                    <td><input type="checkbox" class="form-check-input row-product-cb" value="${id}" ${checked}></td>
                    <td>${img ? `<img src="${esc(img)}" alt="" style="width:46px;height:46px;object-fit:cover;border-radius:6px;border:1px solid #e5e7eb;" onerror="this.style.display='none'">` : '<div class="bg-light rounded d-flex align-items-center justify-content-center" style="width:46px;height:46px;"><i class="bi bi-image text-muted"></i></div>'}</td>
                    <td>
                        <div class="fw-bold text-dark">${esc(p.name)}</div>
                        <code class="text-muted" style="font-size:0.72rem;">${esc(p.sku)}</code>
                        ${Array.isArray(p.variants) && p.variants.length ? `<span class="badge bg-light text-dark border ms-1" style="font-size:0.65rem;">${p.variants.length} variants</span>` : ''}
                    </td>
                    <td>${esc(p.category_name || '—')}</td>
                    <td class="text-nowrap">
                        <div class="fw-bold text-dark">₹${Number(p.selling_price || 0).toLocaleString('en-IN')}</div>
                        ${disc > 0 ? `<div class="text-muted" style="font-size:0.72rem;"><del>₹${Number(p.original_price || 0).toLocaleString('en-IN')}</del> <span class="text-success fw-semibold">${disc}% off</span></div>` : ''}
                    </td>
                    <td style="max-width:190px;">
                        <div class="text-truncate" title="${esc(sizes)}"><strong>S:</strong> ${esc(sizes || '—')}</div>
                        <div class="text-truncate text-muted" title="${esc(colors)}"><strong>C:</strong> ${esc(colors || '—')}</div>
                    </td>
                    <td>${Number(p.stock ?? 0)}</td>
                    <td>${statusBadge}</td>
                    <td class="text-nowrap text-muted">${esc((p.created_at || '').substring(0, 10))}</td>
                </tr>`;
            }).join('');

            // Wire row checkboxes
            document.querySelectorAll('.row-product-cb').forEach(cb => {
                cb.addEventListener('change', () => {
                    const pid = Number(cb.value);
                    if (cb.checked) state.selectedIds.add(pid);
                    else state.selectedIds.delete(pid);
                    if (state.selectedIds.size > 0) {
                        $('modeSelected').checked = true;
                    }
                    syncSelectPageCheckbox();
                    updateExportSummary();
                });
            });
            syncSelectPageCheckbox();
            updateExportSummary();
        } catch (err) {
            showAlert('danger', 'Network error while fetching preview: ' + err.message);
        } finally {
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    }

    function syncSelectPageCheckbox() {
        const allOnPage = state.currentPageIds.length > 0 && state.currentPageIds.every(id => state.selectedIds.has(id));
        $('selectPageCheckbox').checked = allOnPage;
    }

    // Event bindings
    $('toggleKeyVisibility').addEventListener('click', () => {
        const inp = $('apiKeyInput');
        const isPwd = inp.type === 'password';
        inp.type = isPwd ? 'text' : 'password';
        $('toggleKeyVisibility').innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });

    $('connectForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const typedKey = $('apiKeyInput').value.trim();
        doConnect(typedKey === '' && hasSaved);
    });

    $('disconnectBtn').addEventListener('click', async () => {
        if (!confirm('Disconnect from GLAIMAGAIN and delete the saved API key?')) return;
        const data = await postJson(URL_DISCONNECT, {});
        if (data.success) {
            hasSaved = false;
            state.selectedIds.clear();
            setConnUI(false);
            const badge = $('savedKeyBadge');
            if (badge) badge.remove();
            $('apiKeyInput').value = '';
            $('apiKeyInput').placeholder = 'gla_live_...';
            showAlert('info', data.message || 'Disconnected.');
        }
    });

    document.querySelectorAll('input[name="date_mode"]').forEach(r => {
        r.addEventListener('change', () => {
            const isRange = document.querySelector('input[name="date_mode"]:checked')?.value === 'range';
            $('upToDateWrap').classList.toggle('d-none', isRange);
            $('dateFromWrap').classList.toggle('d-none', !isRange);
            $('dateToWrap').classList.toggle('d-none', !isRange);
        });
    });

    $('catSelectAll').addEventListener('click', (e) => {
        e.preventDefault();
        document.querySelectorAll('.cat-filter').forEach(cb => cb.checked = true);
    });
    $('catClearAll').addEventListener('click', (e) => {
        e.preventDefault();
        document.querySelectorAll('.cat-filter').forEach(cb => cb.checked = false);
    });

    $('fieldsSelectAll').addEventListener('click', () => {
        document.querySelectorAll('.export-field-cb').forEach(cb => cb.checked = true);
        updateExportSummary();
    });
    $('fieldsPresetRec').addEventListener('click', () => {
        document.querySelectorAll('.export-field-cb').forEach(cb => cb.checked = cb.dataset.default === '1');
        updateExportSummary();
    });
    $('fieldsClearAll').addEventListener('click', () => {
        document.querySelectorAll('.export-field-cb').forEach(cb => cb.checked = false);
        updateExportSummary();
    });

    $('resetFiltersBtn').addEventListener('click', () => {
        $('dateModeUpTo').checked = true;
        $('upToDateWrap').classList.remove('d-none');
        $('dateFromWrap').classList.add('d-none');
        $('dateToWrap').classList.add('d-none');
        $('upToDate').value = '';
        $('dateFrom').value = '';
        $('dateTo').value = '';
        $('filterSearch').value = '';
        $('filterStatus').value = 'all';
        $('filterSort').value = 'newest';
        $('filterMinPrice').value = '';
        $('filterMaxPrice').value = '';
        ['filterInStock', 'filterFeatured', 'filterNewArrival', 'filterBestSeller'].forEach(id => $(id).checked = false);
        document.querySelectorAll('.cat-filter, .size-filter, .color-filter').forEach(cb => cb.checked = false);
        state.selectedIds.clear();
        $('modeAll').checked = true;
        fetchPreview(1);
    });

    $('fetchPreviewBtn').addEventListener('click', () => fetchPreview(1));
    $('prevPageBtn').addEventListener('click', () => { if (state.page > 1) fetchPreview(state.page - 1); });
    $('nextPageBtn').addEventListener('click', () => { if (state.page < state.totalPages) fetchPreview(state.page + 1); });

    $('selectPageCheckbox').addEventListener('change', (e) => {
        const checked = e.target.checked;
        document.querySelectorAll('.row-product-cb').forEach(cb => {
            cb.checked = checked;
            const pid = Number(cb.value);
            if (checked) state.selectedIds.add(pid);
            else state.selectedIds.delete(pid);
        });
        if (state.selectedIds.size > 0) $('modeSelected').checked = true;
        updateExportSummary();
    });

    document.querySelectorAll('input[name="selection_mode"], input[name="export_format"], #downloadImagesCheck').forEach(el => {
        el.addEventListener('change', updateExportSummary);
    });

    $('downloadBtn').addEventListener('click', () => {
        clearAlert();
        const fields = getCheckedValues('.export-field-cb');
        if (!fields.length) {
            showAlert('danger', 'Please select at least one product detail field to export.');
            return;
        }
        const mode = document.querySelector('input[name="selection_mode"]:checked')?.value || 'all';
        if (mode === 'selected' && state.selectedIds.size === 0) {
            showAlert('danger', 'Please check at least one product in the preview table, or switch to "Export ALL matching filter".');
            return;
        }
        if (mode === 'all' && state.totalMatched === 0) {
            showAlert('danger', 'No products match the current filters.');
            return;
        }

        const form = $('hiddenDownloadForm');
        form.innerHTML = '';
        const addHidden = (name, value) => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = name;
            inp.value = value;
            form.appendChild(inp);
        };

        addHidden('csrf_token', CSRF_TOKEN);
        addHidden('format', document.querySelector('input[name="export_format"]:checked')?.value || 'zip');
        addHidden('selection_mode', mode);
        addHidden('download_images', $('downloadImagesCheck').checked ? '1' : '0');
        addHidden('strip_html', $('stripHtmlCheck').checked ? '1' : '0');

        const filters = getFiltersPayload();
        Object.keys(filters).forEach(k => {
            const v = filters[k];
            if (Array.isArray(v)) {
                v.forEach(item => addHidden(k + '[]', item));
            } else {
                addHidden(k, v);
            }
        });

        fields.forEach(f => addHidden('fields[]', f));
        if (mode === 'selected') {
            addHidden('selected_ids', Array.from(state.selectedIds).join(','));
        }

        const btn = $('downloadBtn');
        const orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Preparing File...`;
        form.submit();
        showAlert('info', 'Preparing your download package — your browser will save it to your Downloads folder / Desktop shortly.');
        setTimeout(() => {
            btn.disabled = false;
            btn.innerHTML = orig;
        }, 3500);
    });

    // Auto-connect if encrypted key already saved
    if (AUTO_CONNECT) {
        doConnect(true);
    }
})();
</script>

<?php require __DIR__ . '/../layouts/admin_footer.php'; ?>
