<?php
use App\Core\Auth;
use App\Core\ApiKeyService;

$pageTitle = 'Universal Catalog API Keys';
$baseUrlNoSlash = rtrim(BASE_URL, '/');
$apiBaseUrl = $baseUrlNoSlash . '/api/v1';

$activeKeyCount = 0;
$totalRequests = 0;
foreach ($keys as $k) {
    $isExp = !empty($k['expires_at']) && strtotime($k['expires_at'] . ' UTC') <= time();
    if ($k['status'] === 'active' && !$isExp) {
        $activeKeyCount++;
    }
    $totalRequests += (int)$k['total_requests'];
}

require __DIR__ . '/../layouts/admin_header.php';
?>

<div class="container-fluid p-0 pb-5" style="max-width: 1280px; margin: 0 auto;">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h1 class="h3 font-serif mb-1 d-flex align-items-center gap-2" style="color: var(--color-espresso-deep);">
                <i class="bi bi-key-fill text-warning"></i> Universal Catalog API Keys
            </h1>
            <p class="text-muted small mb-0">
                Generate read-only API keys so <strong>GLAIMAGAIN</strong> or any other website/app can fetch &amp; export Buller Leather products, multi-country pricing, specs, and images.
            </p>
        </div>
        <button type="button" class="btn btn-dark fw-bold px-4 py-2" style="background: #120b06 !important; border-color: #120b06;" data-bs-toggle="modal" data-bs-target="#generateBlKeyModal">
            <i class="bi bi-plus-circle text-warning me-1"></i> Generate New API Key
        </button>
    </div>

    <?php if ($newKeyReveal): ?>
        <div class="border border-2 border-warning rounded-3 p-4 mb-4 shadow-soft" style="background: #fffcf4;">
            <div class="d-flex align-items-start gap-3">
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; background: #120b06; color: #c5a880;">
                    <i class="bi bi-shield-lock-fill fs-5"></i>
                </div>
                <div class="flex-grow-1">
                    <h5 class="fw-bold text-dark mb-1">Save Your New API Key: <?= e($newKeyReveal['name']) ?></h5>
                    <p class="small text-danger mb-2">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <strong>Copy this key right now!</strong> Only a SHA-256 hash is stored in the database — refreshing this page hides it permanently.
                    </p>
                    <div class="input-group mb-2">
                        <input type="text" id="newBlApiKeyVal" class="form-control font-monospace fw-bold bg-white" value="<?= e($newKeyReveal['raw_key']) ?>" readonly>
                        <button type="button" class="btn btn-dark px-4" onclick="copyBlField('newBlApiKeyVal', this)">
                            <i class="bi bi-clipboard me-1"></i> Copy Key
                        </button>
                    </div>
                    <div class="small text-muted">
                        <strong>Scopes:</strong> <?= e(implode(', ', $newKeyReveal['scopes'])) ?>
                        &nbsp;&bull;&nbsp;
                        <strong>Countries:</strong> <?= e($newKeyReveal['allowed_countries']) ?>
                        &nbsp;&bull;&nbsp;
                        <strong>Expires:</strong> <?= $newKeyReveal['expires_at'] ? e(date('d M Y', strtotime($newKeyReveal['expires_at']))) . ' UTC' : 'Never' ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- KPI Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-6">
            <div class="bg-white border rounded-3 p-3 shadow-soft h-100">
                <div class="small text-muted text-uppercase mb-1" style="font-size: 0.72rem;">Active API Keys</div>
                <div class="fs-4 fw-bold" style="color: var(--color-espresso-deep);"><?= $activeKeyCount ?></div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="bg-white border rounded-3 p-3 shadow-soft h-100">
                <div class="small text-muted text-uppercase mb-1" style="font-size: 0.72rem;">Total API Calls</div>
                <div class="fs-4 fw-bold" style="color: var(--color-espresso-deep);"><?= number_format($totalRequests) ?></div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="bg-white border rounded-3 p-3 shadow-soft h-100">
                <div class="small text-muted text-uppercase mb-1" style="font-size: 0.72rem;">Exportable Products</div>
                <div class="fs-4 fw-bold" style="color: var(--color-espresso-deep);"><?= $totalProductsCount ?></div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="bg-white border rounded-3 p-3 shadow-soft h-100">
                <div class="small text-muted text-uppercase mb-1" style="font-size: 0.72rem;">API Version &amp; TZ</div>
                <div class="fs-6 fw-bold mt-1" style="color: var(--color-espresso-deep);">v<?= e(ApiKeyService::API_VERSION) ?> <span class="badge bg-light text-dark border ms-1">UTC</span></div>
            </div>
        </div>
    </div>

    <!-- Connection Details Card -->
    <div class="bg-white border rounded-3 p-4 shadow-soft mb-4" style="border-top: 4px solid var(--color-gold) !important;">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <h6 class="fw-bold text-uppercase mb-0 text-dark"><i class="bi bi-plug-fill text-warning me-2"></i>Connection Details (Paste in GLAIMAGAIN or Any Client App)</h6>
            <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#blApiDocs">
                <i class="bi bi-code-slash me-1"></i> View Endpoints &amp; cURL
            </button>
        </div>
        <div class="row g-3">
            <div class="col-lg-6">
                <label class="form-label small fw-bold text-muted mb-1">Buller Leather Website Base URL</label>
                <div class="input-group input-group-sm">
                    <input type="text" id="blSiteUrl" class="form-control font-monospace bg-light" value="<?= e($baseUrlNoSlash) ?>" readonly>
                    <button type="button" class="btn btn-outline-dark" onclick="copyBlField('blSiteUrl', this)"><i class="bi bi-clipboard me-1"></i>Copy</button>
                </div>
            </div>
            <div class="col-lg-6">
                <label class="form-label small fw-bold text-muted mb-1">Universal API v1 Prefix</label>
                <div class="input-group input-group-sm">
                    <input type="text" id="blApiPrefix" class="form-control font-monospace bg-light" value="<?= e($apiBaseUrl) ?>" readonly>
                    <button type="button" class="btn btn-outline-dark" onclick="copyBlField('blApiPrefix', this)"><i class="bi bi-clipboard me-1"></i>Copy</button>
                </div>
            </div>
        </div>

        <div class="collapse mt-3 pt-3 border-top" id="blApiDocs">
            <div class="row g-3 small">
                <div class="col-lg-7">
                    <div class="fw-bold mb-2">Read-Only Endpoints (Header: <code>X-API-Key: bl_live_...</code>)</div>
                    <ul class="list-unstyled mb-0 font-monospace" style="font-size: 0.76rem;">
                        <li class="mb-1"><span class="badge bg-success me-1">GET</span> <?= e($apiBaseUrl) ?>/ping</li>
                        <li class="mb-1"><span class="badge bg-success me-1">GET</span> <?= e($apiBaseUrl) ?>/meta</li>
                        <li class="mb-1"><span class="badge bg-success me-1">GET</span> <?= e($apiBaseUrl) ?>/countries</li>
                        <li class="mb-1"><span class="badge bg-success me-1">GET</span> <?= e($apiBaseUrl) ?>/categories</li>
                        <li class="mb-1"><span class="badge bg-success me-1">GET</span> <?= e($apiBaseUrl) ?>/products?country=IN&amp;up_to_date=2026-12-31&amp;timezone=Asia/Kolkata</li>
                        <li><span class="badge bg-success me-1">GET</span> <?= e($apiBaseUrl) ?>/image?id=1</li>
                    </ul>
                </div>
                <div class="col-lg-5">
                    <div class="fw-bold mb-2">Quick cURL Test</div>
                    <pre class="bg-dark text-light p-2 rounded mb-0" style="font-size: 0.72rem; white-space: pre-wrap;">curl -H "X-API-Key: YOUR_KEY" "<?= e($apiBaseUrl) ?>/ping"</pre>
                </div>
            </div>
        </div>
    </div>

    <!-- Keys Table -->
    <div class="bg-white border rounded-3 shadow-soft mb-4">
        <div class="p-3 border-bottom">
            <h6 class="fw-bold mb-0 text-dark">Generated API Keys (<?= count($keys) ?>)</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Label &amp; Prefix</th>
                        <th>Permissions</th>
                        <th>Countries</th>
                        <th>Status</th>
                        <th>Expiry</th>
                        <th>Last Used</th>
                        <th>Calls</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($keys)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-key fs-2 d-block mb-2 opacity-25"></i>
                                No API keys created yet. Click <strong>Generate New API Key</strong> to allow GLAIMAGAIN or another site to fetch Buller Leather products.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($keys as $k):
                            $scopes = json_decode((string)$k['scopes'], true) ?: [];
                            $isExp = !empty($k['expires_at']) && strtotime($k['expires_at'] . ' UTC') <= time();
                        ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark"><?= e($k['name']) ?></div>
                                    <code class="text-muted" style="font-size: 0.72rem;"><?= e($k['key_prefix']) ?>••••••••</code>
                                    <?php if (!empty($k['allowed_ips'])): ?>
                                        <div class="text-muted" style="font-size: 0.7rem;"><i class="bi bi-hdd-network me-1"></i>IP: <?= e($k['allowed_ips']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php foreach ($scopes as $sc): ?>
                                            <span class="badge bg-light text-dark border" style="font-size: 0.68rem;"><?= e(str_replace('read:', '', $sc)) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if (!empty($k['allowed_countries'])): ?>
                                        <span class="badge bg-dark text-warning"><?= e($k['allowed_countries']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border">ALL</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($k['status'] === 'revoked'): ?>
                                        <span class="badge bg-danger">Revoked</span>
                                    <?php elseif ($isExp): ?>
                                        <span class="badge bg-warning text-dark">Expired</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted"><?= $k['expires_at'] ? e(date('d M Y', strtotime($k['expires_at']))) : 'Never' ?></td>
                                <td>
                                    <?php if (!empty($k['last_used_at'])): ?>
                                        <div><?= e(date('d M Y, H:i', strtotime($k['last_used_at']))) ?> UTC</div>
                                        <div class="text-muted" style="font-size: 0.68rem;"><?= e($k['last_used_ip'] ?: '-') ?></div>
                                    <?php else: ?>
                                        <span class="text-muted">Never</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?= url('superadmin/api-keys?log_key_id=' . (int)$k['id']) ?>#apiLogs" class="fw-bold text-decoration-none text-dark">
                                        <?= number_format((int)$k['total_requests']) ?>
                                    </a>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <?php if ($k['status'] === 'active'): ?>
                                            <form method="POST" action="<?= url('superadmin/api-keys') ?>" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= Auth::csrfToken() ?>">
                                                <input type="hidden" name="action" value="revoke">
                                                <input type="hidden" name="key_id" value="<?= (int)$k['id'] ?>">
                                                <button type="submit" class="btn btn-outline-warning btn-sm" title="Revoke" data-kname="<?= e($k['name']) ?>" onclick="return confirm('Revoke key ' + JSON.stringify(this.dataset.kname) + '?');"><i class="bi bi-slash-circle"></i></button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" action="<?= url('superadmin/api-keys') ?>" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= Auth::csrfToken() ?>">
                                                <input type="hidden" name="action" value="activate">
                                                <input type="hidden" name="key_id" value="<?= (int)$k['id'] ?>">
                                                <button type="submit" class="btn btn-outline-success btn-sm" title="Reactivate"><i class="bi bi-check-lg"></i></button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" action="<?= url('superadmin/api-keys') ?>" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= Auth::csrfToken() ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="key_id" value="<?= (int)$k['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete" data-kname="<?= e($k['name']) ?>" onclick="return confirm('Permanently delete key ' + JSON.stringify(this.dataset.kname) + '?');"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Activity Logs -->
    <div class="bg-white border rounded-3 shadow-soft" id="apiLogs">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <h6 class="fw-bold mb-0 text-dark">Recent API Activity Logs (Last 50)</h6>
                <?php if ($logKeyFilter > 0): ?>
                    <a href="<?= url('superadmin/api-keys') ?>#apiLogs" class="badge bg-secondary text-decoration-none">Clear Filter &times;</a>
                <?php endif; ?>
            </div>
            <?php if (!empty($apiLogs)): ?>
                <form method="POST" action="<?= url('superadmin/api-keys') ?>" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= Auth::csrfToken() ?>">
                    <input type="hidden" name="action" value="clear_logs">
                    <button type="submit" class="btn btn-outline-secondary btn-sm" onclick="return confirm('Clear all API logs?');"><i class="bi bi-trash me-1"></i>Clear Logs</button>
                </form>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Time (UTC)</th>
                        <th>API Key</th>
                        <th>Endpoint</th>
                        <th>Status</th>
                        <th>Records</th>
                        <th>Latency</th>
                        <th>IP</th>
                        <th>Filters</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($apiLogs)): ?>
                        <tr><td colspan="8" class="text-center py-4 text-muted">No API requests logged yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($apiLogs as $lg):
                            $st = (int)$lg['http_status'];
                            $stCls = $st >= 500 ? 'danger' : ($st >= 400 ? 'warning text-dark' : 'success');
                        ?>
                            <tr>
                                <td class="text-nowrap text-muted"><?= e(date('d M, H:i:s', strtotime($lg['created_at']))) ?></td>
                                <td><?= !empty($lg['key_name']) ? e($lg['key_name']) . ' <code class="text-muted">' . e($lg['key_prefix']) . '</code>' : '<span class="text-muted">Unauthenticated</span>' ?></td>
                                <td><code><?= e($lg['method']) ?> /<?= e($lg['endpoint']) ?></code></td>
                                <td><span class="badge bg-<?= $stCls ?>"><?= $st ?></span></td>
                                <td><?= (int)$lg['records_count'] ?></td>
                                <td class="text-muted"><?= (int)$lg['duration_ms'] ?> ms</td>
                                <td class="text-muted font-monospace" style="font-size: 0.72rem;"><?= e($lg['ip_address'] ?: '-') ?></td>
                                <td style="max-width: 240px;">
                                    <code class="d-inline-block text-truncate w-100 text-muted" style="font-size: 0.68rem;" title="<?= e($lg['filters_json'] ?? '') ?>"><?= e($lg['filters_json'] ?? '—') ?></code>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Generate Key Modal -->
<div class="modal fade" id="generateBlKeyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="<?= url('superadmin/api-keys') ?>" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= Auth::csrfToken() ?>">
            <input type="hidden" name="action" value="create">
            <div class="modal-header text-white" style="background: #120b06;">
                <h5 class="modal-title fw-bold font-serif text-warning"><i class="bi bi-key-fill me-2"></i>Generate Universal API Key</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label fw-bold small">Key Label / Client Website *</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. GLAIMAGAIN Export Sync" required maxlength="120">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-bold small">Expiration</label>
                        <select name="expiry_preset" class="form-select" onchange="document.getElementById('blCustomExpiry').classList.toggle('d-none', this.value !== 'custom');">
                            <option value="never">Never Expire</option>
                            <option value="30">30 Days</option>
                            <option value="90" selected>90 Days (Recommended)</option>
                            <option value="180">180 Days</option>
                            <option value="365">1 Year</option>
                            <option value="custom">Custom Date...</option>
                        </select>
                    </div>
                    <div class="col-12 d-none" id="blCustomExpiry">
                        <label class="form-label fw-bold small">Custom Expiry Date (UTC)</label>
                        <input type="date" name="custom_expiry" class="form-control" min="<?= gmdate('Y-m-d') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-bold small mb-2">Permission Scopes (Read-Only) *</label>
                        <div class="row g-2">
                            <?php foreach ($availableScopes as $scKey => $meta): ?>
                                <div class="col-md-6">
                                    <label class="border rounded p-2 d-flex align-items-start gap-2 h-100" style="cursor: pointer;">
                                        <input type="checkbox" name="scopes[]" value="<?= e($scKey) ?>" class="form-check-input mt-1" checked>
                                        <span>
                                            <strong class="d-block small text-dark"><?= e($meta['label']) ?> <code class="text-muted fw-normal" style="font-size: 0.68rem;"><?= e($scKey) ?></code></strong>
                                            <small class="text-muted d-block" style="font-size: 0.7rem;"><?= e($meta['description']) ?></small>
                                        </span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-bold small mb-1">Allowed Country Markets (Pricing Access)</label>
                        <div class="d-flex flex-wrap gap-2 p-2 bg-light rounded border">
                            <?php foreach ($activeCountries as $co): ?>
                                <label class="badge bg-white text-dark border d-inline-flex align-items-center gap-1 py-1 px-2" style="cursor: pointer; font-weight: 500;">
                                    <input type="checkbox" name="allowed_countries[]" value="<?= e($co['code']) ?>" class="form-check-input m-0" checked>
                                    <?= e($co['code']) ?> — <?= e($co['name']) ?> (<?= e($co['currency_code']) ?>)
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="text-muted">Uncheck any country you want to hide from this client key.</small>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-bold small">Allowed IP Addresses (Optional Whitelist)</label>
                        <input type="text" name="allowed_ips" class="form-control font-monospace" placeholder="Leave blank for any IP, or comma-separated e.g. 193.203.185.201">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark fw-bold px-4" style="background: #120b06 !important; border-color: #120b06;">
                    <i class="bi bi-key-fill text-warning me-1"></i> Generate API Key
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function copyBlField(id, btn) {
    const el = document.getElementById(id);
    if (!el) return;
    el.select();
    el.setSelectionRange(0, 99999);
    const done = () => {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied!';
        setTimeout(() => { btn.innerHTML = orig; }, 1600);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(el.value).then(done).catch(() => { document.execCommand('copy'); done(); });
    } else {
        document.execCommand('copy');
        done();
    }
}
</script>

<?php require __DIR__ . '/../layouts/admin_footer.php'; ?>
