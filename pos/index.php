<?php
// pos/index.php - Modern Mobile-First POS Terminal
$page_title = 'Point of Sale (POS)';
require_once __DIR__ . '/../includes/header.php';

$branch_id = getActiveBranchId();
$customers = $pdo->query("SELECT id, name, phone, current_balance FROM customers ORDER BY (id = 1) DESC, name ASC")->fetchAll();
$financial_accounts = getFinancialAccounts($pdo, $branch_id);

$tax_enabled = (int)getSetting('tax_enabled', 0);
$tax_rate = (float)getSetting('tax_rate', 0.00);
$tax_name = getSetting('tax_name', 'Sales Tax');
?>

<div class="row g-3">
    <!-- LEFT: Product Explorer & Scanning -->
    <div class="col-12 col-lg-7 col-xl-8">
        <div class="card h-100 mb-0 shadow-sm">
            <div class="card-body p-3">
                <!-- Search & Filter Bar -->
                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-8">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0"><i class="bi bi-upc-scan text-primary fs-5"></i></span>
                            <input type="text" id="pos-search-input" class="form-control border-start-0" placeholder="Scan Barcode / IMEI or search model..." autofocus>
                            <button class="btn btn-outline-secondary" type="button" id="pos-search-clear"><i class="bi bi-x-lg"></i></button>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="prod-filter" id="filter-all" value="all" checked autocomplete="off">
                            <label class="btn btn-outline-primary btn-sm" for="filter-all">All</label>

                            <input type="radio" class="btn-check" name="prod-filter" id="filter-mobiles" value="mobile" autocomplete="off">
                            <label class="btn btn-outline-primary btn-sm" for="filter-mobiles">Mobiles</label>

                            <input type="radio" class="btn-check" name="prod-filter" id="filter-acc" value="accessory" autocomplete="off">
                            <label class="btn btn-outline-primary btn-sm" for="filter-acc">Accessories</label>
                        </div>
                    </div>
                </div>

                <!-- Products Grid Container -->
                <div id="pos-products-container" class="overflow-auto pe-1" style="max-height: calc(100vh - 240px); min-height: 400px;">
                    <div class="text-center py-5 text-muted">
                        <div class="spinner-border spinner-border-sm text-primary mb-2"></div>
                        <div>Loading catalogue...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- RIGHT: Cart & Checkout Summary -->
    <div class="col-12 col-lg-5 col-xl-4">
        <div class="card h-100 mb-0 shadow-sm d-flex flex-column">
            <!-- Customer Bar (Stylo / J. Style Fast Client Lookup & Capture) -->
            <div class="card-header bg-light py-2 px-3">
                <div class="input-group input-group-sm mb-2">
                    <span class="input-group-text bg-white text-primary"><i class="bi bi-telephone-fill"></i></span>
                    <input type="tel" id="pos-phone-lookup" class="form-control" placeholder="Ask Client Mobile # (e.g. 03001234567) & press Enter">
                    <button type="button" id="btn-phone-lookup" class="btn btn-primary" title="Find or Register Client">
                        <i class="bi bi-search me-1"></i> Lookup
                    </button>
                </div>
                <div class="d-flex align-items-center justify-content-between gap-2 w-100">
                    <div class="flex-grow-1">
                        <select id="pos-customer" class="form-select form-select-sm">
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>" data-balance="<?= $c['current_balance'] ?>" <?= $c['id'] == 1 ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['name']) ?> (<?= $c['phone'] ?>)
                                    <?= $c['current_balance'] > 0 ? ' [Due: Rs. ' . number_format($c['current_balance']) . ']' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" data-toggle-panel="panel-new-customer" title="Quick Add Customer">
                        <i class="bi bi-person-plus-fill"></i>
                    </button>
                </div>
                <!-- Live Client CRM Strip (Shown when a registered client is selected) -->
                <div id="pos-client-crm-strip" class="mt-2 p-2 rounded bg-white border small d-none">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span id="crm-tier-badge" class="badge bg-primary text-uppercase me-1">RETAIL</span>
                            <strong id="crm-city-area" class="text-dark"></strong>
                        </div>
                        <a id="crm-profile-link" href="#" target="_blank" class="text-primary text-decoration-none fw-semibold" style="font-size:0.75rem;">
                            360° Profile &rarr;
                        </a>
                    </div>
                    <div class="d-flex justify-content-between text-muted mt-1" style="font-size:0.75rem;">
                        <span>Visits: <strong id="crm-visits" class="text-dark">0</strong></span>
                        <span>Spent: <strong id="crm-spent" class="text-success">Rs. 0</strong></span>
                        <span>Points: <strong id="crm-points" class="text-warning-emphasis">0</strong></span>
                    </div>
                    <div id="crm-recent-item" class="text-muted text-truncate mt-1 d-none" style="font-size:0.72rem;"></div>
                </div>
            </div>

            <!-- Cart Table Items -->
            <div class="card-body p-0 flex-grow-1 overflow-auto" style="max-height: 280px; min-height: 180px;">
                <table class="table table-sm pos-cart-table align-middle mb-0">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th>Item Details</th>
                            <th class="text-center" style="width: 75px;">Qty</th>
                            <th class="text-end" style="width: 85px;">Price</th>
                            <th style="width: 35px;"></th>
                        </tr>
                    </thead>
                    <tbody id="pos-cart-tbody">
                        <tr>
                            <td colspan="4" class="text-center text-muted py-5">
                                <i class="bi bi-cart-x fs-1 d-block mb-1 opacity-50"></i>
                                Cart is empty. Scan an IMEI or click a product to add.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Cart Calculation Summary -->
            <div class="card-footer bg-light p-3 border-top">
                <!-- Trade-in pill indicator if added -->
                <div id="trade-in-active-badge" class="alert alert-info py-1 px-2 small d-none justify-content-between align-items-center mb-2">
                    <div>
                        <i class="bi bi-arrow-repeat me-1"></i>
                        <span id="trade-in-summary-text">Trade-In Device</span>
                    </div>
                    <button type="button" class="btn btn-sm text-danger p-0" id="btn-remove-tradein"><i class="bi bi-x-circle-fill"></i></button>
                </div>

                <div class="d-flex justify-content-between small mb-1">
                    <span class="text-muted">Subtotal:</span>
                    <span class="fw-semibold" id="summary-subtotal">Rs. 0.00</span>
                </div>

                <div class="row g-2 mb-1">
                    <div class="col-6">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text py-0 text-muted" style="font-size:0.75rem;">Disc.</span>
                            <input type="number" id="pos-invoice-discount" class="form-control form-control-sm text-end" value="0" min="0">
                        </div>
                    </div>
                    <div class="col-6">
                        <button type="button" class="btn btn-sm btn-outline-info w-100 py-0" data-toggle-panel="panel-trade-in" style="height: 31px; font-size: 0.75rem;">
                            <i class="bi bi-arrow-repeat"></i> Trade-In
                        </button>
                    </div>
                </div>

                <?php if ($tax_enabled): ?>
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="text-muted"><?= htmlspecialchars($tax_name) ?> (<?= $tax_rate ?>%):</span>
                        <span class="fw-semibold" id="summary-tax">Rs. 0.00</span>
                    </div>
                <?php endif; ?>

                <div class="d-flex justify-content-between small mb-2 text-danger d-none" id="summary-tradein-row">
                    <span>Trade-In Allowance:</span>
                    <span class="fw-semibold" id="summary-tradein-val">-Rs. 0.00</span>
                </div>

                <div class="d-flex justify-content-between align-items-center border-top pt-2 mb-3">
                    <span class="h6 mb-0 fw-bold">Net Payable:</span>
                    <span class="h4 mb-0 fw-bold text-primary" id="summary-grand-total">Rs. 0.00</span>
                </div>

                <!-- Payment Selection -->
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small text-muted mb-1">Payment Account</label>
                        <select id="pos-payment-account" class="form-select form-select-sm">
                            <?php foreach ($financial_accounts as $fa): ?>
                                <option value="<?= $fa['id'] ?>" <?= $fa['is_default'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($fa['name']) ?> (<?= ucfirst($fa['type']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small text-muted mb-1">Amount Paid</label>
                        <input type="number" id="pos-paid-amount" class="form-control form-control-sm text-end fw-bold" placeholder="0.00">
                    </div>
                </div>

                <!-- Quick Cash Presets -->
                <div class="d-flex gap-1 mb-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-fill py-0 text-nowrap quick-cash" data-val="exact">Exact</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-fill py-0 quick-cash" data-val="5000">5k</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-fill py-0 quick-cash" data-val="10000">10k</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-fill py-0 quick-cash" data-val="50000">50k</button>
                </div>

                <div class="d-flex justify-content-between small mb-2">
                    <span class="text-muted" id="balance-label">Remaining Balance:</span>
                    <span class="fw-bold" id="summary-change-due">Rs. 0.00</span>
                </div>
                <div id="walkin-credit-warning" class="alert alert-danger py-1 px-2 small mb-3 d-none">
                    <i class="bi bi-shield-lock-fill me-1"></i> Credit sale is not allowed for Walk-in Customer. Full payment is required.
                </div>

                <button type="button" id="pos-btn-checkout" class="btn btn-success btn-lg w-100 fw-bold shadow-sm py-2">
                    <i class="bi bi-check-circle-fill me-1"></i> Complete Sale & Print
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- SIDE-PANEL DRAWER: QUICK ADD CUSTOMER     -->
<!-- (Stylo/J. Style Client Data Capture)      -->
<!-- ========================================== -->
<div id="panel-new-customer" class="side-panel">
    <div class="side-panel-header">
        <h6 class="m-0 fw-bold"><i class="bi bi-person-plus me-2 text-primary"></i>Register Client Profile</h6>
        <button type="button" class="btn-close" data-close-panel></button>
    </div>
    <div class="side-panel-body">
        <form id="form-quick-customer">
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Mobile Number *</label>
                    <input type="tel" id="qc-phone" class="form-control form-control-sm" placeholder="03001234567" required>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Client Name *</label>
                    <input type="text" id="qc-name" class="form-control form-control-sm" placeholder="e.g. Farhan Ali" required>
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">City</label>
                    <input type="text" id="qc-city" list="pk-cities-list" class="form-control form-control-sm" placeholder="Lahore">
                    <datalist id="pk-cities-list">
                        <option value="Lahore"><option value="Karachi"><option value="Islamabad"><option value="Rawalpindi">
                        <option value="Faisalabad"><option value="Multan"><option value="Gujranwala"><option value="Sialkot">
                        <option value="Peshawar"><option value="Quetta"><option value="Bahawalpur"><option value="Sargodha">
                    </datalist>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Area / Locality</label>
                    <input type="text" id="qc-area" class="form-control form-control-sm" placeholder="Gulberg / Hall Rd">
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Gender</label>
                    <select id="qc-gender" class="form-select form-select-sm no-select2">
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="unspecified">Prefer not to say</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Client Tier</label>
                    <select id="qc-type" class="form-select form-select-sm no-select2">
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
                    <select id="qc-brand" class="form-select form-select-sm no-select2">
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
                    <input type="date" id="qc-dob" class="form-control form-control-sm">
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">CNIC (Optional)</label>
                    <input type="text" id="qc-cnic" class="form-control form-control-sm" placeholder="35201-xxxxxxx-x">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Email (Optional)</label>
                    <input type="email" id="qc-email" class="form-control form-control-sm" placeholder="client@mail.com">
                </div>
            </div>
            <div class="mb-2">
                <label class="form-label small fw-semibold">Full Address</label>
                <input type="text" id="qc-address" class="form-control form-control-sm" placeholder="House/Shop #, Street">
            </div>
            <div class="row g-2 mb-2 align-items-center">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Credit Limit (Rs.)</label>
                    <input type="number" id="qc-credit" class="form-control form-control-sm" value="50000">
                </div>
                <div class="col-6 pt-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="qc-whatsapp" checked>
                        <label class="form-check-label small fw-semibold" for="qc-whatsapp">WhatsApp / SMS Alerts</label>
                    </div>
                </div>
            </div>
        </form>
    </div>
    <div class="side-panel-footer">
        <button type="button" class="btn btn-light" data-close-panel>Cancel</button>
        <button type="button" class="btn btn-primary" id="btn-save-quick-customer">Save & Select Client</button>
    </div>
</div>

<!-- ========================================== -->
<!-- SIDE-PANEL DRAWER: MOBILE TRADE-IN / EXCHANGE -->
<!-- (PRD Section 9: Mobile Exchange)          -->
<!-- ========================================== -->
<div id="panel-trade-in" class="side-panel">
    <div class="side-panel-header">
        <h6 class="m-0 fw-bold"><i class="bi bi-arrow-repeat me-2 text-info"></i>Mobile Trade-In / Exchange</h6>
        <button type="button" class="btn-close" data-close-panel></button>
    </div>
    <div class="side-panel-body">
        <p class="text-muted small">Record customer's old phone details, inspection checklist, and agreed trade-in value to deduct from this sale.</p>
        <form id="form-trade-in">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Phone Model & Variant *</label>
                <input type="text" id="ti-model" class="form-control" placeholder="e.g. iPhone 12 Pro 128GB" required>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-6">
                    <label class="form-label small fw-semibold">IMEI 1 *</label>
                    <input type="text" id="ti-imei1" class="form-control" placeholder="15 digits" required maxlength="18">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">IMEI 2 (Optional)</label>
                    <input type="text" id="ti-imei2" class="form-control" placeholder="15 digits" maxlength="18">
                </div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-6">
                    <label class="form-label small fw-semibold">RAM / Storage</label>
                    <input type="text" id="ti-storage" class="form-control" placeholder="6GB / 128GB">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Battery Health %</label>
                    <input type="number" id="ti-battery" class="form-control" placeholder="85" min="1" max="100">
                </div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-6">
                    <label class="form-label small fw-semibold">PTA Status</label>
                    <select id="ti-pta" class="form-select">
                        <option value="approved">PTA Approved</option>
                        <option value="non_approved">Non-Approved</option>
                        <option value="cpid">CPID Approved</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Color</label>
                    <input type="text" id="ti-color" class="form-control" placeholder="Pacific Blue">
                </div>
            </div>

            <h6 class="border-top pt-3 small fw-bold text-muted">Device Inspection Checklist</h6>
            <div class="mb-2">
                <label class="form-label small">Screen Condition</label>
                <input type="text" id="ti-screen" class="form-control form-control-sm" placeholder="No scratches, clean display">
            </div>
            <div class="mb-2">
                <label class="form-label small">Body Condition</label>
                <input type="text" id="ti-body" class="form-control form-control-sm" placeholder="9/10 minor corner scuff">
            </div>
            <div class="mb-3">
                <label class="form-label small">Accessories Handed Over</label>
                <input type="text" id="ti-accessories" class="form-control form-control-sm" placeholder="Box, original charger">
            </div>

            <div class="border-top pt-3">
                <label class="form-label small fw-bold text-dark">Agreed Trade-in Exchange Value (Rs.) *</label>
                <input type="number" id="ti-value" class="form-control form-control-lg fw-bold text-success" placeholder="e.g. 50000" required min="1">
            </div>
        </form>
    </div>
    <div class="side-panel-footer">
        <button type="button" class="btn btn-light" data-close-panel>Cancel</button>
        <button type="button" class="btn btn-info text-white" id="btn-apply-tradein">Apply Exchange Allowance</button>
    </div>
</div>

<script>
// POS Terminal Client Logic
let cart = [];
let tradeInItem = null;
const taxEnabled = <?= $tax_enabled ? 'true' : 'false' ?>;
const taxRate = <?= $tax_rate ?>;

function renderCatalogue(items) {
    let $container = $('#pos-products-container');
    $container.empty();

    let count = 0;
    let html = '<div class="row g-2">';

    // Render Mobiles
    if (items.mobiles && items.mobiles.length) {
        items.mobiles.forEach(m => {
            count++;
            let isUsed = (m.device_condition === 'used');
            let stockCount = parseInt(m.available_stock || 1);
            let conditionBadge = isUsed
                ? `<span class="badge bg-warning-subtle text-dark border border-warning-subtle px-2 py-1 rounded-pill" style="font-size:0.68rem; font-weight:600;"><i class="bi bi-battery-charging me-1 text-warning"></i>USED ${m.battery_health ? m.battery_health + '%' : ''}</span>`
                : `<span class="badge bg-primary text-white px-2 py-1 rounded-pill" style="font-size:0.68rem; font-weight:600;"><i class="bi bi-stars me-1"></i>NEW</span>`;

            let ptaBadge = '';
            if (m.pta_status === 'approved') {
                ptaBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size:0.68rem; flex-shrink:0;"><i class="bi bi-shield-check me-1"></i>PTA</span>';
            } else if (m.pta_status === 'cpid') {
                ptaBadge = '<span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1 rounded-pill" style="font-size:0.68rem; flex-shrink:0;">CPID</span>';
            } else {
                ptaBadge = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill" style="font-size:0.68rem; flex-shrink:0;">Non-PTA</span>';
            }

            let imeiLabel = isUsed
                ? `<div class="d-flex align-items-center justify-content-between w-100">
                     <span class="text-truncate"><i class="bi bi-upc me-1 text-muted"></i>IMEI: ${m.imei_1 || 'N/A'}</span>
                     <span class="badge bg-light text-secondary border px-1 py-0" style="font-size:0.65rem;">1 Unit</span>
                   </div>`
                : `<div class="d-flex align-items-center justify-content-between w-100">
                     <span class="text-truncate text-muted"><i class="bi bi-box-seam text-primary me-1"></i>Box Pack</span>
                     <span class="badge bg-light text-primary border border-primary-subtle px-2 py-0 fw-semibold" style="font-size:0.7rem;"><i class="bi bi-check2-circle me-1"></i>${stockCount} in stock</span>
                   </div>`;

            let specsList = [m.ram, m.storage].filter(Boolean).join(' / ');

            html += `
            <div class="col-6 col-sm-6 col-md-4 col-xl-3">
                <div class="pos-product-card is-device ${isUsed ? 'is-used' : ''}" onclick='addToCartMobile(${JSON.stringify(m).replace(/'/g, "&apos;")})'>
                    <div>
                        <div class="card-badge-row">
                            ${conditionBadge}
                            ${ptaBadge}
                        </div>
                        <div class="card-title" title="${m.model_name}">${m.model_name}</div>
                        <div class="card-specs">
                            ${specsList ? `<span class="badge bg-light text-secondary border px-1 py-0" style="font-size:0.7rem;">${specsList}</span>` : ''}
                            ${m.color ? `<span class="text-truncate" style="max-width:90px;">${m.color}</span>` : ''}
                        </div>
                        <div class="card-imei">${imeiLabel}</div>
                    </div>
                    <div class="card-footer-row">
                        <span class="card-price">Rs. ${Number(m.selling_price).toLocaleString()}</span>
                        <button type="button" class="card-add-btn" aria-label="Add to cart"><i class="bi bi-plus-lg"></i></button>
                    </div>
                </div>
            </div>`;
        });
    }

    // Render Accessories
    if (items.accessories && items.accessories.length) {
        items.accessories.forEach(a => {
            count++;
            let stockBadge = a.quantity > a.min_stock_level
                ? `<span class="badge bg-light text-dark border px-2 py-1 rounded-pill" style="font-size:0.68rem;">Stock: ${a.quantity}</span>`
                : `<span class="badge bg-danger text-white px-2 py-1 rounded-pill" style="font-size:0.68rem;">Low: ${a.quantity}</span>`;

            html += `
            <div class="col-6 col-sm-6 col-md-4 col-xl-3">
                <div class="pos-product-card" onclick='addToCartAccessory(${JSON.stringify(a).replace(/'/g, "&apos;")})'>
                    <div>
                        <div class="card-badge-row">
                            <span class="badge bg-light text-secondary border px-2 py-1 rounded-pill" style="font-size:0.68rem;">${a.brand_name || 'Item'}</span>
                            ${stockBadge}
                        </div>
                        <div class="card-title" title="${a.name}">${a.name}</div>
                        <div class="card-specs">
                            <span class="badge bg-light text-muted border px-1 py-0" style="font-size:0.7rem;">${a.category_name || 'Accessory'}</span>
                        </div>
                        <div class="card-imei"><i class="bi bi-upc me-1 text-muted"></i><span>${a.barcode || a.sku || 'N/A'}</span></div>
                    </div>
                    <div class="card-footer-row">
                        <span class="card-price text-dark">Rs. ${Number(a.retail_price).toLocaleString()}</span>
                        <button type="button" class="card-add-btn" style="background:#475569;" aria-label="Add to cart"><i class="bi bi-plus-lg"></i></button>
                    </div>
                </div>
            </div>`;
        });
    }

    html += '</div>';

    if (count === 0) {
        $container.html('<div class="text-center py-5 text-muted"><i class="bi bi-search fs-2 mb-2 d-block"></i>No available items match your search.</div>');
    } else {
        $container.html(html);
    }
}

function fetchProducts(query = '', type = 'all', autoAdd = false) {
    $.getJSON('<?= BASE_URL ?>api/search_products.php', { q: query, type: type }, function(res) {
        if (res.status === 'success') {
            renderCatalogue(res.data);

            // Auto-add on single exact barcode/IMEI scan
            if (autoAdd) {
                if (res.data.mobiles && res.data.mobiles.length === 1 && (!res.data.accessories || !res.data.accessories.length)) {
                    addToCartMobile(res.data.mobiles[0]);
                    $('#pos-search-input').val('').focus();
                } else if (res.data.accessories && res.data.accessories.length === 1 && (!res.data.mobiles || !res.data.mobiles.length)) {
                    addToCartAccessory(res.data.accessories[0]);
                    $('#pos-search-input').val('').focus();
                }
            }
        }
    });
}

function addToCartMobile(device) {
    let isNew = (device.device_condition === 'new');
    let maxStock = parseInt(device.available_stock || 1);

    if (isNew) {
        // NEW PHONE: Can be added more than once, cannot exceed available stock
        let exists = cart.find(i => i.type === 'mobile' && i.device_id === device.id);
        if (exists) {
            if (exists.quantity + 1 > maxStock) {
                alert('Cannot exceed available stock of ' + maxStock + ' for ' + device.model_name);
                return;
            }
            exists.quantity += 1;
        } else {
            if (maxStock < 1) {
                alert('No stock available for ' + device.model_name);
                return;
            }
            cart.push({
                type: 'mobile',
                condition: 'new',
                device_id: device.id,
                name: device.model_name,
                imei: 'NEW',
                price: parseFloat(device.selling_price),
                quantity: 1,
                discount: 0,
                maxQty: maxStock
            });
        }
    } else {
        // USED PHONE: Single unit only with unique inspected IMEI
        let exists = cart.find(i => i.type === 'mobile' && i.device_id === device.id);
        if (exists) {
            alert('This used mobile phone (IMEI: ' + (device.imei_1 || '') + ') is already added to cart. Used phones are unique units and cannot be added more than once.');
            return;
        }
        cart.push({
            type: 'mobile',
            condition: 'used',
            device_id: device.id,
            name: device.model_name,
            imei: device.imei_1,
            price: parseFloat(device.selling_price),
            quantity: 1,
            discount: 0,
            maxQty: 1
        });
    }
    renderCart();
}

function addToCartAccessory(prod) {
    let exists = cart.find(i => i.type === 'accessory' && i.product_id === prod.id);
    if (exists) {
        if (exists.quantity + 1 > prod.quantity) {
            alert('Cannot exceed available stock of ' + prod.quantity);
            return;
        }
        exists.quantity += 1;
    } else {
        cart.push({
            type: 'accessory',
            product_id: prod.id,
            name: prod.name,
            imei: null,
            price: parseFloat(prod.retail_price),
            quantity: 1,
            discount: 0,
            maxQty: parseInt(prod.quantity)
        });
    }
    renderCart();
}

function removeFromCart(index) {
    cart.splice(index, 1);
    renderCart();
}

function updateQty(index, delta) {
    let item = cart[index];
    // Used phones are locked to quantity 1
    if (item.type === 'mobile' && item.condition === 'used') return;

    let newQty = item.quantity + delta;
    if (newQty <= 0) {
        removeFromCart(index);
    } else if (item.maxQty && newQty > item.maxQty) {
        alert('Maximum available stock is ' + item.maxQty);
    } else {
        item.quantity = newQty;
        renderCart();
    }
}

function renderCart() {
    let $tbody = $('#pos-cart-tbody');
    $tbody.empty();

    if (cart.length === 0) {
        $tbody.html(`
            <tr>
                <td colspan="4" class="text-center text-muted py-5">
                    <i class="bi bi-cart-x fs-1 d-block mb-1 opacity-50"></i>
                    Cart is empty. Scan an IMEI or click a product to add.
                </td>
            </tr>
        `);
    } else {
        cart.forEach((item, idx) => {
            let imeiHtml = '';
            if (item.type === 'mobile') {
                if (item.condition === 'used' && item.imei) {
                    imeiHtml = `<div class="font-monospace text-muted" style="font-size:0.7rem;"><i class="bi bi-upc"></i> IMEI: ${item.imei}</div>`;
                } else {
                    imeiHtml = `<div class="small text-primary" style="font-size:0.7rem;"><i class="bi bi-stars"></i> Box Pack (New)</div>`;
                }
            }

            let qtyHtml = '';
            if (item.type === 'mobile' && item.condition === 'used') {
                qtyHtml = `<span class="badge bg-light text-dark border" title="Used phone (Unique IMEI)">1</span>`;
            } else {
                qtyHtml = `<div class="d-flex align-items-center justify-content-center gap-1">
                             <button class="btn btn-xs btn-outline-secondary p-0" style="width:20px;height:20px;" onclick="updateQty(${idx}, -1)">-</button>
                             <span class="small fw-bold px-1">${item.quantity}</span>
                             <button class="btn btn-xs btn-outline-secondary p-0" style="width:20px;height:20px;" onclick="updateQty(${idx}, 1)">+</button>
                           </div>`;
            }

            let lineTotal = (item.price * item.quantity) - item.discount;

            $tbody.append(`
                <tr>
                    <td>
                        <div class="fw-semibold text-dark text-truncate" style="max-width: 140px;">${item.name}</div>
                        ${imeiHtml}
                    </td>
                    <td class="text-center">${qtyHtml}</td>
                    <td class="text-end fw-bold">Rs. ${lineTotal.toLocaleString()}</td>
                    <td class="text-center">
                        <button class="btn btn-sm text-danger p-0" onclick="removeFromCart(${idx})"><i class="bi bi-x-circle"></i></button>
                    </td>
                </tr>
            `);
        });
    }

    calculateTotals();
}

function calculateTotals() {
    let subtotal = 0;
    cart.forEach(item => {
        subtotal += (item.price * item.quantity) - item.discount;
    });

    let discount = parseFloat($('#pos-invoice-discount').val()) || 0;
    let netSubtotal = Math.max(0, subtotal - discount);

    let tax = 0;
    if (taxEnabled && taxRate > 0) {
        tax = netSubtotal * (taxRate / 100);
    }

    let tradeInVal = tradeInItem ? parseFloat(tradeInItem.value) : 0;
    let grandTotal = Math.max(0, netSubtotal + tax - tradeInVal);

    $('#summary-subtotal').text('Rs. ' + subtotal.toLocaleString(undefined, {minimumFractionDigits: 2}));
    if (taxEnabled) {
        $('#summary-tax').text('Rs. ' + tax.toLocaleString(undefined, {minimumFractionDigits: 2}));
    }

    if (tradeInVal > 0) {
        $('#summary-tradein-row').removeClass('d-none');
        $('#summary-tradein-val').text('-Rs. ' + tradeInVal.toLocaleString(undefined, {minimumFractionDigits: 2}));
        $('#trade-in-active-badge').removeClass('d-none').addClass('d-flex');
        $('#trade-in-summary-text').text(tradeInItem.model_name + ' (Rs. ' + tradeInVal.toLocaleString() + ')');
    } else {
        $('#summary-tradein-row').addClass('d-none');
        $('#trade-in-active-badge').addClass('d-none').removeClass('d-flex');
    }

    $('#summary-grand-total').text('Rs. ' + grandTotal.toLocaleString(undefined, {minimumFractionDigits: 2}));

    // Auto-fill paid amount for Walk-in Customer if not manually edited by user
    let customerId = parseInt($('#pos-customer').val()) || 1;
    let customerText = $('#pos-customer option:selected').text();
    let isWalkIn = customerId === 1 || customerText.toLowerCase().includes('walk-in');

    let $paidInput = $('#pos-paid-amount');
    if (isWalkIn && (!$paidInput.data('user-edited') || $paidInput.val() === '')) {
        $paidInput.val(grandTotal > 0 ? grandTotal : '');
    }

    // Update remaining balance or change
    let paid = parseFloat($paidInput.val()) || 0;
    let diff = paid - grandTotal;

    if (diff >= -0.01) {
        $('#balance-label').text('Change Due:');
        $('#summary-change-due').text('Rs. ' + Math.max(0, diff).toLocaleString(undefined, {minimumFractionDigits: 2})).removeClass('text-danger').addClass('text-success');
        $('#walkin-credit-warning').addClass('d-none');
    } else {
        if (isWalkIn) {
            $('#balance-label').text('Shortage (No Credit Allowed):');
            $('#summary-change-due').text('Rs. ' + Math.abs(diff).toLocaleString(undefined, {minimumFractionDigits: 2})).removeClass('text-success').addClass('text-danger');
            $('#walkin-credit-warning').removeClass('d-none');
        } else {
            $('#balance-label').text('Customer Remaining Due:');
            $('#summary-change-due').text('Rs. ' + Math.abs(diff).toLocaleString(undefined, {minimumFractionDigits: 2})).removeClass('text-success').addClass('text-danger');
            $('#walkin-credit-warning').addClass('d-none');
        }
    }
}

// Quick Cash Buttons
$(document).on('click', '.quick-cash', function() {
    let val = $(this).data('val');
    let subtotal = 0;
    cart.forEach(item => { subtotal += (item.price * item.quantity) - item.discount; });
    let discount = parseFloat($('#pos-invoice-discount').val()) || 0;
    let tradeInVal = tradeInItem ? parseFloat(tradeInItem.value) : 0;
    let grandTotal = Math.max(0, subtotal - discount - tradeInVal);

    if (val === 'exact') {
        $('#pos-paid-amount').val(grandTotal);
    } else {
        $('#pos-paid-amount').val(val);
    }
    calculateTotals();
});

// Quick cash tracks manual input
$(document).on('click', '.quick-cash', function() {
    $('#pos-paid-amount').data('user-edited', true);
});

$('#pos-paid-amount').on('input', function() {
    $(this).data('user-edited', true);
    calculateTotals();
});

$('#pos-customer').on('change', function() {
    let customerId = parseInt($(this).val()) || 1;
    let isWalkIn = customerId === 1 || $(this).find('option:selected').text().toLowerCase().includes('walk-in');
    if (isWalkIn) {
        $('#pos-paid-amount').removeData('user-edited');
    }
    calculateTotals();
});

// Realtime listeners
$('#pos-invoice-discount').on('input', calculateTotals);

// Search input
let searchTimeout;
$('#pos-search-input').on('keyup', function(e) {
    if (e.keyCode === 13) {
        // Enter pressed (e.g. barcode scanner finished scan)
        fetchProducts($(this).val(), $('input[name="prod-filter"]:checked').val(), true);
    } else {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(function() {
            fetchProducts($('#pos-search-input').val(), $('input[name="prod-filter"]:checked').val());
        }, 300);
    }
});

$('input[name="prod-filter"]').on('change', function() {
    fetchProducts($('#pos-search-input').val(), $(this).val());
});

$('#pos-search-clear').on('click', function() {
    $('#pos-search-input').val('');
    fetchProducts('', $('input[name="prod-filter"]:checked').val());
});

// Trade-In handlers
$('#btn-apply-tradein').on('click', function() {
    let model = $('#ti-model').val().trim();
    let imei1 = $('#ti-imei1').val().trim();
    let val = parseFloat($('#ti-value').val());

    if (!model || !imei1 || !val || val <= 0) {
        alert('Please fill out Model, IMEI 1, and Agreed Trade-in Value.');
        return;
    }

    tradeInItem = {
        model_name: model,
        imei_1: imei1,
        imei_2: $('#ti-imei2').val().trim(),
        storage: $('#ti-storage').val().trim(),
        battery_health: $('#ti-battery').val(),
        pta_status: $('#ti-pta').val(),
        color: $('#ti-color').val().trim(),
        screen_condition: $('#ti-screen').val().trim(),
        body_condition: $('#ti-body').val().trim(),
        accessories_received: $('#ti-accessories').val().trim(),
        value: val
    };

    closeSidePanel();
    calculateTotals();
});

$('#btn-remove-tradein').on('click', function() {
    tradeInItem = null;
    calculateTotals();
});

// Load Live Client CRM Strip when customer changes
function loadClientCrmStrip(customerId) {
    let $strip = $('#pos-client-crm-strip');
    if (!customerId || parseInt(customerId) === 1) {
        $strip.addClass('d-none');
        return;
    }
    $.get('<?= BASE_URL ?>api/customer_lookup.php', { id: customerId }, function(res) {
        if (res.status === 'found' && res.customer) {
            let c = res.customer;
            let tierColors = { vip: 'bg-warning text-dark', wholesale: 'bg-info text-dark', corporate: 'bg-dark', retail: 'bg-primary' };
            $('#crm-tier-badge')
                .attr('class', 'badge text-uppercase me-1 ' + (tierColors[c.customer_type] || 'bg-primary'))
                .text(c.customer_type || 'retail');
            let loc = [c.area, c.city].filter(Boolean).join(', ');
            $('#crm-city-area').text(loc || (c.preferred_brand ? 'Prefers: ' + c.preferred_brand : 'Registered Client'));
            $('#crm-profile-link').attr('href', '<?= BASE_URL ?>customers/ledger.php?id=' + c.id);
            $('#crm-visits').text(c.total_visits);
            $('#crm-spent').text('Rs. ' + Number(c.total_spent).toLocaleString());
            $('#crm-points').text(c.loyalty_points);

            if (c.recent_items && c.recent_items.length > 0) {
                let lastItem = c.recent_items[0];
                $('#crm-recent-item')
                    .text('Last Buy: ' + lastItem.item_name + (lastItem.imei ? ' (' + lastItem.imei + ')' : ''))
                    .removeClass('d-none');
            } else {
                $('#crm-recent-item').addClass('d-none');
            }
            $strip.removeClass('d-none');
        } else {
            $strip.addClass('d-none');
        }
    }, 'json');
}

$('#pos-customer').on('change', function() {
    loadClientCrmStrip($(this).val());
});

// Fast Phone Lookup (Stylo / J. Counter Workflow)
function runPhoneLookup() {
    let phone = $('#pos-phone-lookup').val().trim();
    if (!phone) return;

    $.get('<?= BASE_URL ?>api/customer_lookup.php', { phone: phone }, function(res) {
        if (res.status === 'found' && res.customer) {
            let c = res.customer;
            if ($('#pos-customer option[value="' + c.id + '"]').length === 0) {
                let opt = new Option(c.name + ' (' + c.phone + ')', c.id, true, true);
                $('#pos-customer').append(opt);
            } else {
                $('#pos-customer').val(c.id);
            }
            $('#pos-customer').trigger('change');
            $('#pos-phone-lookup').val('');
        } else if (res.status === 'not_found') {
            $('#form-quick-customer')[0].reset();
            $('#qc-phone').val(phone);
            openSidePanel('panel-new-customer');
            setTimeout(() => $('#qc-name').focus(), 200);
        }
    }, 'json');
}

$('#btn-phone-lookup').on('click', runPhoneLookup);
$('#pos-phone-lookup').on('keypress', function(e) {
    if (e.which === 13) {
        e.preventDefault();
        runPhoneLookup();
    }
});

// Quick Add Customer Handler
$('#btn-save-quick-customer').on('click', function() {
    let name = $('#qc-name').val().trim();
    let phone = $('#qc-phone').val().trim();
    if (!name || !phone) {
        alert('Name and Phone are required.');
        return;
    }

    $.post('<?= BASE_URL ?>customers/create.php?ajax=1', {
        name: name,
        phone: phone,
        city: $('#qc-city').val().trim(),
        area: $('#qc-area').val().trim(),
        gender: $('#qc-gender').val(),
        customer_type: $('#qc-type').val(),
        preferred_brand: $('#qc-brand').val(),
        date_of_birth: $('#qc-dob').val(),
        cnic: $('#qc-cnic').val().trim(),
        email: $('#qc-email').val().trim(),
        address: $('#qc-address').val().trim(),
        credit_limit: $('#qc-credit').val(),
        whatsapp_opt_in: $('#qc-whatsapp').is(':checked') ? 1 : 0,
        csrf_token: '<?= generateCsrfToken() ?>'
    }, function(res) {
        if (res.status === 'success') {
            if ($('#pos-customer option[value="' + res.customer.id + '"]').length === 0) {
                let newOpt = new Option(res.customer.name + ' (' + res.customer.phone + ')', res.customer.id, true, true);
                $('#pos-customer').append(newOpt);
            } else {
                $('#pos-customer').val(res.customer.id);
            }
            $('#pos-customer').trigger('change');
            closeSidePanel();
            $('#form-quick-customer')[0].reset();
            $('#pos-phone-lookup').val('');
        } else {
            alert(res.message || 'Error saving customer.');
        }
    }, 'json').fail(function() {
        alert('Could not save customer.');
    });
});

// Complete POS Checkout
$('#pos-btn-checkout').on('click', function() {
    if (cart.length === 0) {
        alert('Please add at least one product to the cart.');
        return;
    }

    let customerId = parseInt($('#pos-customer').val()) || 1;
    let customerText = $('#pos-customer option:selected').text();
    let isWalkIn = customerId === 1 || customerText.toLowerCase().includes('walk-in');

    let subtotal = 0;
    cart.forEach(item => { subtotal += (item.price * item.quantity) - item.discount; });
    let discount = parseFloat($('#pos-invoice-discount').val()) || 0;
    let tax = (taxEnabled && taxRate > 0) ? Math.max(0, subtotal - discount) * (taxRate / 100) : 0;
    let tradeInVal = tradeInItem ? parseFloat(tradeInItem.value) : 0;
    let grandTotal = Math.max(0, subtotal - discount + tax - tradeInVal);
    let paidAmount = parseFloat($('#pos-paid-amount').val()) || 0;

    if (isWalkIn && (paidAmount < grandTotal - 0.01)) {
        alert('Credit sale is not allowed for Walk-in Customer. Full payment of Rs. ' + grandTotal.toLocaleString(undefined, {minimumFractionDigits: 2}) + ' is required. Please collect full payment or select a registered customer account.');
        $('#pos-paid-amount').focus();
        return;
    }

    let payload = {
        customer_id: $('#pos-customer').val(),
        items: cart,
        invoice_discount: parseFloat($('#pos-invoice-discount').val()) || 0,
        tax_rate: taxEnabled ? taxRate : 0,
        payment_account_id: $('#pos-payment-account').val(),
        payment_method: $('#pos-payment-account option:selected').text().split('(')[1]?.replace(')', '') || 'Cash',
        paid_amount: parseFloat($('#pos-paid-amount').val()) || 0,
        trade_in: tradeInItem,
        csrf_token: '<?= generateCsrfToken() ?>'
    };

    let $btn = $(this);
    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Processing...');

    $.ajax({
        url: '<?= BASE_URL ?>api/pos_checkout.php',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(payload),
        dataType: 'json',
        success: function(res) {
            if (res.status === 'success') {
                window.location.href = res.redirect_url;
            } else {
                alert('Error: ' + res.message);
                $btn.prop('disabled', false).html('<i class="bi bi-check-circle-fill me-1"></i> Complete Sale & Print');
            }
        },
        error: function(xhr) {
            let msg = xhr.responseJSON?.message || 'Transaction failed. Please check inputs.';
            alert('Error: ' + msg);
            $btn.prop('disabled', false).html('<i class="bi bi-check-circle-fill me-1"></i> Complete Sale & Print');
        }
    });
});

// Initial catalogue load
$(document).ready(function() {
    fetchProducts();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
