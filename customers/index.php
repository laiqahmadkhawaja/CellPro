<?php
// customers/index.php - Retail Client CRM Directory, Analytics & Ledgers (Stylo/J. Style)
$page_title = 'Client CRM & Ledgers';
require_once __DIR__ . '/../includes/header.php';

$search = trim($_GET['search'] ?? '');
$filter_city = trim($_GET['city'] ?? '');
$filter_tier = trim($_GET['tier'] ?? '');
$filter_brand = trim($_GET['brand'] ?? '');

// CRM KPI Summary Stats (excluding system Walk-in id=1)
$kpi = $pdo->query("SELECT 
    COUNT(CASE WHEN id > 1 THEN 1 END) as total_clients,
    COUNT(CASE WHEN id > 1 AND whatsapp_opt_in = 1 THEN 1 END) as whatsapp_clients,
    COALESCE(SUM(CASE WHEN current_balance > 0 THEN current_balance ELSE 0 END), 0) as total_receivable
    FROM customers")->fetch();

$repeat_clients = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT customer_id FROM sales WHERE customer_id > 1 GROUP BY customer_id HAVING COUNT(id) >= 2) t")->fetchColumn();

// Distinct cities for filter dropdown
$cities = $pdo->query("SELECT DISTINCT city FROM customers WHERE city IS NOT NULL AND city != '' ORDER BY city ASC")->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT c.*, 
               (SELECT COUNT(id) FROM sales WHERE customer_id = c.id) as total_invoices,
               (SELECT COALESCE(SUM(net_payable), 0) FROM sales WHERE customer_id = c.id) as total_spent
        FROM customers c
        WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (c.name LIKE ? OR c.phone LIKE ? OR c.cnic LIKE ? OR c.city LIKE ? OR c.area LIKE ?)";
    $t = "%{$search}%";
    $params = array_merge($params, [$t, $t, $t, $t, $t]);
}
if (!empty($filter_city)) {
    $sql .= " AND c.city = ?";
    $params[] = $filter_city;
}
if (!empty($filter_tier)) {
    $sql .= " AND c.customer_type = ?";
    $params[] = $filter_tier;
}
if (!empty($filter_brand)) {
    $sql .= " AND c.preferred_brand = ?";
    $params[] = $filter_brand;
}

$sql .= " ORDER BY (c.id = 1) ASC, total_spent DESC, c.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$exportQuery = http_build_query([
    'search' => $search,
    'city' => $filter_city,
    'tier' => $filter_tier,
    'brand' => $filter_brand
]);
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h5 class="fw-bold m-0"><i class="bi bi-people-fill text-primary me-2"></i>Client CRM Database & Ledgers</h5>
        <small class="text-muted">Collect, segment, and track mobile shop client profiles, purchase history, loyalty & ledgers</small>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>customers/export.php?<?= htmlspecialchars($exportQuery) ?>" class="btn btn-outline-success btn-sm shadow-sm">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export Client CSV
        </a>
        <button type="button" class="btn btn-primary btn-sm shadow-sm" data-toggle-panel="panel-new-customer">
            <i class="bi bi-person-plus me-1"></i> Add New Client
        </button>
    </div>
</div>

<!-- CRM Summary KPIs -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="rounded-3 bg-primary bg-opacity-10 text-primary p-2 px-3 fs-4"><i class="bi bi-person-vcard"></i></div>
                <div>
                    <div class="small text-muted">Registered Clients</div>
                    <div class="h5 fw-bold m-0"><?= number_format($kpi['total_clients']) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="rounded-3 bg-warning bg-opacity-10 text-warning p-2 px-3 fs-4"><i class="bi bi-star-fill"></i></div>
                <div>
                    <div class="small text-muted">Repeat Buyers</div>
                    <div class="h5 fw-bold m-0"><?= number_format($repeat_clients) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="rounded-3 bg-success bg-opacity-10 text-success p-2 px-3 fs-4"><i class="bi bi-whatsapp"></i></div>
                <div>
                    <div class="small text-muted">WhatsApp Opt-In</div>
                    <div class="h5 fw-bold m-0"><?= number_format($kpi['whatsapp_clients']) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="rounded-3 bg-danger bg-opacity-10 text-danger p-2 px-3 fs-4"><i class="bi bi-cash-coin"></i></div>
                <div>
                    <div class="small text-muted">Total Receivables</div>
                    <div class="h5 fw-bold text-danger m-0"><?= formatCurrency($kpi['total_receivable']) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Search & CRM Segmentation Filters -->
<div class="card mb-3 shadow-sm">
    <div class="card-body p-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small text-muted mb-1">Search Client</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Name, phone, city, area or CNIC..." value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">City</label>
                <select name="city" class="form-select form-select-sm">
                    <option value="">All Cities</option>
                    <?php foreach ($cities as $ct): ?>
                        <option value="<?= htmlspecialchars($ct) ?>" <?= $filter_city === $ct ? 'selected' : '' ?>><?= htmlspecialchars($ct) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Client Tier</label>
                <select name="tier" class="form-select form-select-sm">
                    <option value="">All Tiers</option>
                    <option value="retail" <?= $filter_tier === 'retail' ? 'selected' : '' ?>>Retail</option>
                    <option value="vip" <?= $filter_tier === 'vip' ? 'selected' : '' ?>>VIP</option>
                    <option value="wholesale" <?= $filter_tier === 'wholesale' ? 'selected' : '' ?>>Wholesale / Dealer</option>
                    <option value="corporate" <?= $filter_tier === 'corporate' ? 'selected' : '' ?>>Corporate</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Preferred Brand</label>
                <select name="brand" class="form-select form-select-sm">
                    <option value="">All Brands</option>
                    <?php foreach (['Apple', 'Samsung', 'Xiaomi', 'Vivo', 'Oppo', 'Infinix', 'Tecno', 'Realme'] as $br): ?>
                        <option value="<?= $br ?>" <?= $filter_brand === $br ? 'selected' : '' ?>><?= $br ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1">Filter</button>
                <a href="<?= BASE_URL ?>customers/index.php" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body p-0">
        <?php if (empty($customers)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-people fs-1 mb-2 d-block opacity-50"></i>
                No clients match your search or filter.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Client Profile</th>
                            <th>Mobile & Marketing</th>
                            <th>City / Area & Brand</th>
                            <th class="text-center">Visits & Points</th>
                            <th class="text-end">Lifetime Spend</th>
                            <th class="text-end">Outstanding Due</th>
                            <th class="text-end">360° Profile</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customers as $c): ?>
                            <?php
                                $tierBadge = [
                                    'vip' => 'bg-warning text-dark',
                                    'wholesale' => 'bg-info text-dark',
                                    'corporate' => 'bg-dark text-white',
                                    'retail' => 'bg-primary-subtle text-primary border border-primary-subtle'
                                ][$c['customer_type'] ?? 'retail'] ?? 'bg-secondary';
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark">
                                        <?= htmlspecialchars($c['name']) ?>
                                        <?php if ($c['id'] == 1): ?>
                                            <span class="badge bg-secondary ms-1">System Walk-in</span>
                                        <?php else: ?>
                                            <span class="badge <?= $tierBadge ?> text-uppercase ms-1" style="font-size:0.65rem;">
                                                <?= htmlspecialchars($c['customer_type'] ?? 'retail') ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?php if (!empty($c['cnic'])): ?>
                                            <span class="font-monospace me-2">CNIC: <?= htmlspecialchars($c['cnic']) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($c['last_visit_date'])): ?>
                                            <span>Last Visit: <?= formatDate($c['last_visit_date']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($c['phone']) ?></div>
                                    <div class="d-flex align-items-center gap-2 mt-1">
                                        <?php if ($c['id'] > 1): ?>
                                            <?php if (!empty($c['whatsapp_opt_in'])): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:0.65rem;">
                                                    <i class="bi bi-whatsapp me-1"></i>Opt-In
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border" style="font-size:0.65rem;">No Promo</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!empty($c['alt_phone'])): ?>
                                            <small class="text-muted"><?= htmlspecialchars($c['alt_phone']) ?></small>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="small">
                                    <?php $loc = implode(', ', array_filter([$c['area'] ?? '', $c['city'] ?? ''])); ?>
                                    <div class="text-dark fw-semibold"><?= htmlspecialchars($loc ?: ($c['address'] ?: '-')) ?></div>
                                    <?php if (!empty($c['preferred_brand'])): ?>
                                        <span class="badge bg-light text-dark border mt-1" style="font-size:0.68rem;">
                                            <i class="bi bi-phone me-1"></i><?= htmlspecialchars($c['preferred_brand']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border"><?= $c['total_invoices'] ?> visits</span>
                                    <?php if (($c['loyalty_points'] ?? 0) > 0): ?>
                                        <div class="small text-warning-emphasis fw-bold mt-1" style="font-size:0.75rem;">
                                            <i class="bi bi-award-fill"></i> <?= number_format($c['loyalty_points']) ?> pts
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold text-dark">
                                    <?= formatCurrency($c['total_spent']) ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($c['current_balance'] > 0): ?>
                                        <span class="fw-bold text-danger"><?= formatCurrency($c['current_balance']) ?></span>
                                        <small class="text-danger d-block" style="font-size:0.7rem;">Receivable Due</small>
                                    <?php elseif ($c['current_balance'] < 0): ?>
                                        <span class="fw-bold text-success"><?= formatCurrency(abs($c['current_balance'])) ?></span>
                                        <small class="text-success d-block" style="font-size:0.7rem;">Advance Credit</small>
                                    <?php else: ?>
                                        <span class="text-muted fw-semibold">Rs. 0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?= BASE_URL ?>customers/ledger.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-person-lines-fill me-1"></i> Profile & Ledger
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- SIDE-PANEL DRAWER: CREATE CUSTOMER (Stylo/J. Style CRM Capture) -->
<div id="panel-new-customer" class="side-panel">
    <div class="side-panel-header">
        <h6 class="m-0 fw-bold"><i class="bi bi-person-plus me-2 text-primary"></i>Register New Client</h6>
        <button type="button" class="btn-close" data-close-panel></button>
    </div>
    <div class="side-panel-body">
        <form method="POST" action="<?= BASE_URL ?>customers/create.php">
            <?= csrfField() ?>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Customer Full Name *</label>
                    <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g. Imran Ali" required>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Mobile Number *</label>
                    <input type="tel" name="phone" class="form-control form-control-sm" placeholder="03001234567" required>
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">City</label>
                    <input type="text" name="city" list="pk-cities-list-dir" class="form-control form-control-sm" placeholder="Lahore">
                    <datalist id="pk-cities-list-dir">
                        <option value="Lahore"><option value="Karachi"><option value="Islamabad"><option value="Rawalpindi">
                        <option value="Faisalabad"><option value="Multan"><option value="Gujranwala"><option value="Sialkot">
                        <option value="Peshawar"><option value="Quetta"><option value="Bahawalpur"><option value="Sargodha">
                    </datalist>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Area / Locality</label>
                    <input type="text" name="area" class="form-control form-control-sm" placeholder="Gulberg / Hall Road">
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Gender</label>
                    <select name="gender" class="form-select form-select-sm no-select2">
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="unspecified">Unspecified</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Client Tier</label>
                    <select name="customer_type" class="form-select form-select-sm no-select2">
                        <option value="retail">Retail Buyer</option>
                        <option value="vip">VIP / Regular</option>
                        <option value="wholesale">Dealer / Wholesale</option>
                        <option value="corporate">Corporate</option>
                    </select>
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Preferred Brand</label>
                    <select name="preferred_brand" class="form-select form-select-sm no-select2">
                        <option value="">-- Any Brand --</option>
                        <option value="Apple">Apple (iPhone)</option>
                        <option value="Samsung">Samsung</option>
                        <option value="Xiaomi">Xiaomi / Redmi</option>
                        <option value="Vivo">Vivo</option>
                        <option value="Oppo">Oppo</option>
                        <option value="Infinix">Infinix</option>
                        <option value="Tecno">Tecno</option>
                        <option value="Realme">Realme</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Date of Birth</label>
                    <input type="date" name="date_of_birth" class="form-control form-control-sm">
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Alternate Phone</label>
                    <input type="tel" name="alt_phone" class="form-control form-control-sm" placeholder="Optional">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">CNIC / ID Card</label>
                    <input type="text" name="cnic" class="form-control form-control-sm" placeholder="35201-xxxxxxx-x">
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Email Address</label>
                    <input type="email" name="email" class="form-control form-control-sm" placeholder="client@gmail.com">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Credit Limit (Rs.)</label>
                    <input type="number" name="credit_limit" class="form-control form-control-sm" value="50000">
                </div>
            </div>
            <div class="mb-2">
                <label class="form-label small fw-semibold">Shop / Residential Address</label>
                <input type="text" name="address" class="form-control form-control-sm" placeholder="Street, House/Shop #">
            </div>
            <div class="row g-2 mb-3 align-items-center">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Opening Balance (Rs.)</label>
                    <input type="number" step="0.01" name="opening_balance" class="form-control form-control-sm" value="0.00">
                </div>
                <div class="col-6 pt-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="whatsapp_opt_in" id="dir-wa-optin" value="1" checked>
                        <label class="form-check-label small fw-semibold" for="dir-wa-optin">WhatsApp / SMS Alerts</label>
                    </div>
                </div>
            </div>
            <div class="side-panel-footer px-0 pb-0">
                <button type="button" class="btn btn-light" data-close-panel>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Client Profile</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
