<?php
// customers/ledger.php - Comprehensive Customer Ledger & Running Balance
$page_title = 'Customer Ledger Statement';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/accounting.php';

$customer_id = (int)($_GET['id'] ?? 0);
$branch_id = getActiveBranchId();
$financial_accounts = getFinancialAccounts($pdo, $branch_id);

$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

if (!$customer) {
    flash('danger', 'Customer not found.');
    redirect(BASE_URL . 'customers/index.php');
}

// Handle Receiving Payment from Customer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'receive_payment') {
    validatePostCsrf();
    $amount = (float)($_POST['amount'] ?? 0);
    $pay_date = sanitize($_POST['payment_date'] ?? date('Y-m-d'));
    $account_id = (int)$_POST['payment_account_id'];
    $method = sanitize($_POST['payment_method'] ?? 'Cash');
    $notes = sanitize($_POST['notes'] ?? 'Customer ledger payment');

    if ($amount <= 0) {
        flash('danger', 'Please enter a valid payment amount.');
        redirect(BASE_URL . 'customers/ledger.php?id=' . $customer_id);
    }

    try {
        $pdo->beginTransaction();

        // 1. Deduct customer balance
        $pdo->prepare("UPDATE customers SET current_balance = current_balance - ? WHERE id = ?")
            ->execute([$amount, $customer_id]);

        // 2. Increase financial account balance
        $pdo->prepare("UPDATE financial_accounts SET current_balance = current_balance + ? WHERE id = ?")
            ->execute([$amount, $account_id]);

        // 3. Post balanced journal entry: Debit Cash/Bank, Credit Customer Receivables
        $cash_acct = getFinancialLedgerAccountId($pdo, $account_id);
        $recv_acct = getAccountIdByCode($pdo, '1003'); // Receivables

        $j_lines = [
            [
                'account_id' => $cash_acct,
                'debit' => $amount,
                'credit' => 0.00,
                'description' => "Received from customer {$customer['name']} - {$notes}"
            ],
            [
                'account_id' => $recv_acct,
                'debit' => 0.00,
                'credit' => $amount,
                'description' => "Account credit for customer {$customer['name']}"
            ]
        ];

        postJournalEntry($pdo, $branch_id, 'customer_payment', $customer_id, $j_lines, $pay_date, "Payment from {$customer['name']}");

        logAudit($pdo, 'payment', 'customers', $customer_id, "Received {$amount} from customer {$customer['name']}");

        $pdo->commit();
        flash('success', "Payment of " . formatCurrency($amount) . " received successfully.");
        redirect(BASE_URL . 'customers/ledger.php?id=' . $customer_id);

    } catch (Exception $e) {
        $pdo->rollBack();
        flash('danger', 'Error recording payment: ' . $e->getMessage());
    }
}

// Handle Updating Client CRM Profile
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    validatePostCsrf();
    $name = sanitize($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $alt_phone = sanitize($_POST['alt_phone'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $cnic = sanitize($_POST['cnic'] ?? '');
    $address = sanitize($_POST['address'] ?? '');
    $city = sanitize($_POST['city'] ?? '');
    $area = sanitize($_POST['area'] ?? '');
    $gender = sanitize($_POST['gender'] ?? 'unspecified');
    if (!in_array($gender, ['male', 'female', 'other', 'unspecified'])) $gender = 'unspecified';
    $date_of_birth = !empty($_POST['date_of_birth']) ? sanitize($_POST['date_of_birth']) : null;
    $customer_type = sanitize($_POST['customer_type'] ?? 'retail');
    if (!in_array($customer_type, ['retail', 'vip', 'wholesale', 'corporate'])) $customer_type = 'retail';
    $preferred_brand = sanitize($_POST['preferred_brand'] ?? '');
    $whatsapp_opt_in = isset($_POST['whatsapp_opt_in']) ? 1 : 0;
    $credit_limit = (float)($_POST['credit_limit'] ?? 50000);
    $remarks = sanitize($_POST['remarks'] ?? '');

    if (empty($name) || empty($phone)) {
        flash('danger', 'Name and Mobile Number are required.');
        redirect(BASE_URL . 'customers/ledger.php?id=' . $customer_id);
    }

    $upd = $pdo->prepare("UPDATE customers SET name=?, phone=?, alt_phone=?, email=?, cnic=?, address=?, city=?, area=?, gender=?, date_of_birth=?, customer_type=?, preferred_brand=?, whatsapp_opt_in=?, credit_limit=?, remarks=? WHERE id=?");
    $upd->execute([$name, $phone, $alt_phone, $email, $cnic, $address, $city, $area, $gender, $date_of_birth, $customer_type, $preferred_brand, $whatsapp_opt_in, $credit_limit, $remarks, $customer_id]);
    logAudit($pdo, 'update', 'customers', $customer_id, "Updated client CRM profile for {$name}");
    flash('success', 'Client profile updated successfully.');
    redirect(BASE_URL . 'customers/ledger.php?id=' . $customer_id);
}

// Fetch Purchased Devices & Items History
$stmt = $pdo->prepare("SELECT si.item_name, si.item_type, si.imei, si.quantity, si.total_price, s.id as sale_id, s.invoice_no, s.sale_date
                       FROM sale_items si
                       JOIN sales s ON si.sale_id = s.id
                       WHERE s.customer_id = ?
                       ORDER BY s.id DESC LIMIT 50");
$stmt->execute([$customer_id]);
$purchased_items = $stmt->fetchAll();

// Fetch Repair History for this client
$stmt = $pdo->prepare("SELECT id, bill_no, repair_date, mobile_brand, mobile_model, imei, total_amount, paid_amount, remaining_amount, status
                       FROM repairing_bills
                       WHERE customer_id = ? OR (customer_phone != '' AND customer_phone = ?)
                       ORDER BY id DESC LIMIT 30");
$stmt->execute([$customer_id, $customer['phone']]);
$repair_history = $stmt->fetchAll();

$total_visits = count(array_unique(array_column($purchased_items, 'sale_id')));
$lifetime_spend = array_sum(array_column($purchased_items, 'total_price'));

// Fetch Chronological Transactions
$transactions = [];

// A. Opening balance
$transactions[] = [
    'date' => $customer['created_at'],
    'type' => 'Opening Balance',
    'reference' => 'OB-001',
    'description' => 'Account Opening Balance',
    'debit' => $customer['opening_balance'] > 0 ? (float)$customer['opening_balance'] : 0.00,
    'credit' => $customer['opening_balance'] < 0 ? (float)abs($customer['opening_balance']) : 0.00
];

// B. Sales Invoices (Debits)
$stmt = $pdo->prepare("SELECT id, invoice_no, sale_date, net_payable, created_at FROM sales WHERE customer_id = ?");
$stmt->execute([$customer_id]);
while ($row = $stmt->fetch()) {
    $transactions[] = [
        'date' => $row['created_at'],
        'type' => 'Sale Invoice',
        'reference' => $row['invoice_no'],
        'description' => 'Goods purchased',
        'debit' => (float)$row['net_payable'],
        'credit' => 0.00,
        'link' => BASE_URL . 'pos/invoice.php?id=' . $row['id']
    ];
}

// C. Sale Payments (Credits)
$stmt = $pdo->prepare("SELECT sp.amount, sp.payment_date, sp.payment_method, sp.notes, s.invoice_no, sp.created_at
                       FROM sale_payments sp
                       JOIN sales s ON sp.sale_id = s.id
                       WHERE s.customer_id = ?");
$stmt->execute([$customer_id]);
while ($row = $stmt->fetch()) {
    $transactions[] = [
        'date' => $row['created_at'],
        'type' => 'POS Payment',
        'reference' => $row['invoice_no'],
        'description' => "Paid via {$row['payment_method']} on {$row['invoice_no']}",
        'debit' => 0.00,
        'credit' => (float)$row['amount']
    ];
}

// D. Direct Ledger Payments (Credits from Journal)
$stmt = $pdo->prepare("SELECT je.entry_no, je.entry_date, je.narration, jel.credit, je.created_at
                       FROM journal_entry_lines jel
                       JOIN journal_entries je ON jel.entry_id = je.id
                       WHERE je.reference_type = 'customer_payment' AND je.reference_id = ? AND jel.credit > 0");
$stmt->execute([$customer_id]);
while ($row = $stmt->fetch()) {
    $transactions[] = [
        'date' => $row['created_at'],
        'type' => 'Direct Payment',
        'reference' => $row['entry_no'],
        'description' => $row['narration'],
        'debit' => 0.00,
        'credit' => (float)$row['credit']
    ];
}

// E. Sales Returns (Credits)
$stmt = $pdo->prepare("SELECT return_no, return_date, total_refund, created_at FROM sales_returns WHERE customer_id = ?");
$stmt->execute([$customer_id]);
while ($row = $stmt->fetch()) {
    $transactions[] = [
        'date' => $row['created_at'],
        'type' => 'Sales Return',
        'reference' => $row['return_no'],
        'description' => 'Return reversal credit',
        'debit' => 0.00,
        'credit' => (float)$row['total_refund']
    ];
}

// Sort all transactions by date ASC
usort($transactions, function($a, $b) {
    return strtotime($a['date']) <=> strtotime($b['date']);
});

// Calculate running balances
$running_bal = 0.00;
foreach ($transactions as &$t) {
    $running_bal += ($t['debit'] - $t['credit']);
    $t['running_balance'] = $running_bal;
}
unset($t);
?>

<?= renderPrintHeader(
    'CUSTOMER STATEMENT OF ACCOUNT',
    'Customer Ledger & Transaction Statement',
    [
        'Customer' => $customer['name'],
        'Mobile' => $customer['phone'] ?: 'N/A',
        'Current Due' => formatCurrency($customer['current_balance'])
    ]
) ?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print flex-wrap gap-2">
    <div>
        <h5 class="fw-bold m-0"><i class="bi bi-person-vcard text-primary me-2"></i>Client Profile & Ledger: <?= htmlspecialchars($customer['name']) ?></h5>
        <small class="text-muted">Mobile: <?= htmlspecialchars($customer['phone']) ?> &bull; Current Due: <span class="fw-bold text-danger"><?= formatCurrency($customer['current_balance']) ?></span></small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= BASE_URL ?>customers/index.php" class="btn btn-outline-secondary btn-sm no-print">
            <i class="bi bi-arrow-left me-1"></i> Clients List
        </a>
        <button type="button" class="btn btn-outline-primary btn-sm no-print" data-toggle-panel="panel-edit-customer">
            <i class="bi bi-pencil-square me-1"></i> Edit Profile
        </button>
        <button type="button" class="btn btn-success btn-sm no-print shadow-sm" data-toggle-panel="panel-receive-customer-pay">
            <i class="bi bi-cash me-1"></i> Receive Payment
        </button>
        <button onclick="window.print()" class="btn btn-primary btn-sm no-print">
            <i class="bi bi-printer me-1"></i> Print Statement
        </button>
    </div>
</div>

<!-- Client CRM Summary Card -->
<div class="card mb-3 shadow-sm">
    <div class="card-body py-2 px-3">
        <div class="row g-2 align-items-center small">
            <div class="col-6 col-md-2">
                <div class="text-muted" style="font-size:0.72rem;">Client Tier & Gender</div>
                <span class="badge bg-primary text-uppercase"><?= htmlspecialchars($customer['customer_type'] ?? 'retail') ?></span>
                <span class="text-muted ms-1"><?= ucfirst($customer['gender'] ?? 'unspecified') ?></span>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted" style="font-size:0.72rem;">City / Area</div>
                <div class="fw-semibold text-dark"><?= htmlspecialchars(implode(', ', array_filter([$customer['area'] ?? '', $customer['city'] ?? ''])) ?: ($customer['address'] ?: 'Not specified')) ?></div>
            </div>
            <div class="col-6 col-md-2">
                <div class="text-muted" style="font-size:0.72rem;">Preferred Brand</div>
                <div class="fw-semibold text-dark"><?= htmlspecialchars(($customer['preferred_brand'] ?? '') ?: 'Any') ?></div>
            </div>
            <div class="col-6 col-md-2">
                <div class="text-muted" style="font-size:0.72rem;">Lifetime Spend & Visits</div>
                <div class="fw-bold text-success"><?= formatCurrency($lifetime_spend) ?> <span class="text-muted fw-normal">(<?= $total_visits ?> visits)</span></div>
            </div>
            <div class="col-6 col-md-3 text-md-end">
                <div class="text-muted" style="font-size:0.72rem;">Loyalty & WhatsApp</div>
                <span class="badge bg-warning text-dark me-1"><i class="bi bi-award-fill"></i> <?= number_format($customer['loyalty_points'] ?? 0) ?> pts</span>
                <?php if (!empty($customer['whatsapp_opt_in'])): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-whatsapp"></i> Opt-In</span>
                <?php else: ?>
                    <span class="badge bg-light text-muted border">No Promo</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header bg-light d-flex justify-content-between align-items-center">
        <span class="fw-bold">Running Statement of Account</span>
        <span class="badge bg-<?= $customer['current_balance'] > 0 ? 'danger' : 'success' ?> fs-6">
            Net Balance: <?= formatCurrency($customer['current_balance']) ?>
        </span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 140px;">Date</th>
                        <th style="width: 130px;">Transaction Type</th>
                        <th style="width: 140px;">Reference #</th>
                        <th>Description</th>
                        <th class="text-end" style="width: 120px;">Debit (+)</th>
                        <th class="text-end" style="width: 120px;">Credit (-)</th>
                        <th class="text-end" style="width: 140px;">Running Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">No transactions found for this customer.</td></tr>
                    <?php else: ?>
                        <?php foreach ($transactions as $tx): ?>
                            <tr>
                                <td><?= formatDate($tx['date'], true) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($tx['type']) ?></span></td>
                                <td>
                                    <?php if (!empty($tx['link'])): ?>
                                        <a href="<?= $tx['link'] ?>" target="_blank" class="fw-semibold text-primary text-decoration-none">
                                            <?= htmlspecialchars($tx['reference']) ?> &rarr;
                                        </a>
                                    <?php else: ?>
                                        <span class="font-monospace fw-semibold"><?= htmlspecialchars($tx['reference']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= htmlspecialchars($tx['description']) ?></td>
                                <td class="text-end text-danger fw-semibold">
                                    <?= $tx['debit'] > 0 ? formatCurrency($tx['debit']) : '-' ?>
                                </td>
                                <td class="text-end text-success fw-semibold">
                                    <?= $tx['credit'] > 0 ? formatCurrency($tx['credit']) : '-' ?>
                                </td>
                                <td class="text-end fw-bold <?= $tx['running_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                                    <?= formatCurrency($tx['running_balance']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- SIDE-PANEL DRAWER: RECEIVE PAYMENT (Zero Modals Rule) -->
<div id="panel-receive-customer-pay" class="side-panel">
    <div class="side-panel-header">
        <h6 class="m-0 fw-bold"><i class="bi bi-cash me-2 text-success"></i>Receive Customer Payment</h6>
        <button type="button" class="btn-close" data-close-panel></button>
    </div>
    <div class="side-panel-body">
        <div class="alert alert-info py-2 small mb-3">
            Customer: <strong><?= htmlspecialchars($customer['name']) ?></strong><br>
            Current Outstanding Balance: <strong><?= formatCurrency($customer['current_balance']) ?></strong>
        </div>

        <form method="POST" action="">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="receive_payment">

            <div class="mb-3">
                <label class="form-label small fw-semibold">Amount Received (Rs.) *</label>
                <input type="number" step="0.01" name="amount" class="form-control form-control-lg fw-bold text-success" placeholder="0.00" value="<?= max(0, $customer['current_balance']) ?>" required min="1">
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Deposit Account *</label>
                <select name="payment_account_id" class="form-select" required>
                    <?php foreach ($financial_accounts as $fa): ?>
                        <option value="<?= $fa['id'] ?>"><?= htmlspecialchars($fa['name']) ?> (<?= ucfirst($fa['type']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Payment Date</label>
                <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>

            <div class="mb-4">
                <label class="form-label small fw-semibold">Notes / Receipt Reference</label>
                <input type="text" name="notes" class="form-control" placeholder="Online transfer slip # or cheque #">
            </div>

            <div class="side-panel-footer px-0 pb-0">
                <button type="button" class="btn btn-light" data-close-panel>Cancel</button>
                <button type="submit" class="btn btn-success">Record Payment Receipt</button>
            </div>
        </form>
    </div>
</div>

<!-- Purchased Devices / Items & Repair History (360° Client View) -->
<div class="row g-3 mb-4 no-print">
    <div class="col-12 col-lg-7">
        <div class="card h-100 shadow-sm">
            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="bi bi-phone me-1 text-primary"></i> Devices & Items Purchased</span>
                <span class="badge bg-primary-subtle text-primary"><?= count($purchased_items) ?> items</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($purchased_items)): ?>
                    <div class="text-center py-4 text-muted small">No purchases recorded for this client yet.</div>
                <?php else: ?>
                    <div class="table-responsive" style="max-height: 280px;">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Invoice #</th>
                                    <th>Model / Item & IMEI</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($purchased_items as $pi): ?>
                                    <tr>
                                        <td><?= formatDate($pi['sale_date']) ?></td>
                                        <td><a href="<?= BASE_URL ?>pos/invoice.php?id=<?= $pi['sale_id'] ?>" target="_blank" class="fw-semibold text-decoration-none"><?= htmlspecialchars($pi['invoice_no']) ?></a></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($pi['item_name']) ?></div>
                                            <?= $pi['imei'] ? '<span class="font-monospace text-muted" style="font-size:0.72rem;">IMEI: ' . htmlspecialchars($pi['imei']) . '</span>' : '' ?>
                                        </td>
                                        <td class="text-center"><?= $pi['quantity'] ?></td>
                                        <td class="text-end fw-bold"><?= formatCurrency($pi['total_price']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card h-100 shadow-sm">
            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="bi bi-tools me-1 text-warning"></i> Repair Service History</span>
                <span class="badge bg-warning-subtle text-dark"><?= count($repair_history) ?> bills</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($repair_history)): ?>
                    <div class="text-center py-4 text-muted small">No repair bills found for this client.</div>
                <?php else: ?>
                    <div class="table-responsive" style="max-height: 280px;">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Bill #</th>
                                    <th>Device</th>
                                    <th class="text-end">Total</th>
                                    <th class="text-end">Due</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($repair_history as $rh): ?>
                                    <tr>
                                        <td><a href="<?= BASE_URL ?>repairs/view.php?id=<?= $rh['id'] ?>" target="_blank" class="fw-semibold text-decoration-none"><?= htmlspecialchars($rh['bill_no']) ?></a><br><span class="text-muted" style="font-size:0.7rem;"><?= formatDate($rh['repair_date']) ?></span></td>
                                        <td><?= htmlspecialchars($rh['mobile_brand'] . ' ' . $rh['mobile_model']) ?></td>
                                        <td class="text-end"><?= formatCurrency($rh['total_amount']) ?></td>
                                        <td class="text-end fw-bold <?= $rh['remaining_amount'] > 0 ? 'text-danger' : 'text-success' ?>"><?= $rh['remaining_amount'] > 0 ? formatCurrency($rh['remaining_amount']) : 'Paid' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- SIDE-PANEL DRAWER: EDIT CLIENT CRM PROFILE -->
<div id="panel-edit-customer" class="side-panel">
    <div class="side-panel-header">
        <h6 class="m-0 fw-bold"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Client Profile</h6>
        <button type="button" class="btn-close" data-close-panel></button>
    </div>
    <div class="side-panel-body">
        <form method="POST" action="">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_profile">
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Full Name *</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['name']) ?>" required>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Mobile Number *</label>
                    <input type="tel" name="phone" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['phone']) ?>" required>
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">City</label>
                    <input type="text" name="city" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['city'] ?? '') ?>">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Area / Locality</label>
                    <input type="text" name="area" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['area'] ?? '') ?>">
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Gender</label>
                    <select name="gender" class="form-select form-select-sm no-select2">
                        <?php foreach (['male' => 'Male', 'female' => 'Female', 'unspecified' => 'Unspecified'] as $gk => $gv): ?>
                            <option value="<?= $gk ?>" <?= ($customer['gender'] ?? 'unspecified') === $gk ? 'selected' : '' ?>><?= $gv ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Client Tier</label>
                    <select name="customer_type" class="form-select form-select-sm no-select2">
                        <?php foreach (['retail' => 'Retail Buyer', 'vip' => 'VIP / Regular', 'wholesale' => 'Dealer / Wholesale', 'corporate' => 'Corporate'] as $tk => $tv): ?>
                            <option value="<?= $tk ?>" <?= ($customer['customer_type'] ?? 'retail') === $tk ? 'selected' : '' ?>><?= $tv ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Preferred Brand</label>
                    <select name="preferred_brand" class="form-select form-select-sm no-select2">
                        <option value="">-- Any Brand --</option>
                        <?php foreach (['Apple', 'Samsung', 'Xiaomi', 'Vivo', 'Oppo', 'Infinix', 'Tecno', 'Realme'] as $br): ?>
                            <option value="<?= $br ?>" <?= ($customer['preferred_brand'] ?? '') === $br ? 'selected' : '' ?>><?= $br ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Date of Birth</label>
                    <input type="date" name="date_of_birth" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['date_of_birth'] ?? '') ?>">
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Alternate Phone</label>
                    <input type="tel" name="alt_phone" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['alt_phone'] ?? '') ?>">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">CNIC</label>
                    <input type="text" name="cnic" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['cnic'] ?? '') ?>">
                </div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Email</label>
                    <input type="email" name="email" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['email'] ?? '') ?>">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Credit Limit (Rs.)</label>
                    <input type="number" name="credit_limit" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['credit_limit'] ?? 50000) ?>">
                </div>
            </div>
            <div class="mb-2">
                <label class="form-label small fw-semibold">Full Address</label>
                <input type="text" name="address" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['address'] ?? '') ?>">
            </div>
            <div class="mb-2">
                <label class="form-label small fw-semibold">Notes / Preferences</label>
                <input type="text" name="remarks" class="form-control form-control-sm" value="<?= htmlspecialchars($customer['remarks'] ?? '') ?>">
            </div>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" name="whatsapp_opt_in" id="edit-wa-optin" value="1" <?= !empty($customer['whatsapp_opt_in']) ? 'checked' : '' ?>>
                <label class="form-check-label small fw-semibold" for="edit-wa-optin">WhatsApp / SMS Promo Alerts Opt-In</label>
            </div>
            <div class="side-panel-footer px-0 pb-0">
                <button type="button" class="btn btn-light" data-close-panel>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
