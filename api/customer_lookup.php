<?php
// api/customer_lookup.php - Fast Client Lookup by Phone or ID for POS CRM
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$phone = trim($_GET['phone'] ?? '');
$id = (int)($_GET['id'] ?? 0);

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $customer = $stmt->fetch();
} elseif (!empty($phone)) {
    $cleanPhone = preg_replace('/[^0-9+]/', '', $phone);
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ? OR alt_phone = ? OR REPLACE(REPLACE(phone, '-', ''), ' ', '') = ? LIMIT 1");
    $stmt->execute([$phone, $phone, $cleanPhone]);
    $customer = $stmt->fetch();

    if (!$customer && strlen($cleanPhone) >= 7) {
        $tail = '%' . substr($cleanPhone, -7);
        $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone LIKE ? OR alt_phone LIKE ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$tail, $tail]);
        $customer = $stmt->fetch();
    }
} else {
    jsonResponse(['status' => 'error', 'message' => 'Phone or ID is required.'], 400);
}

if (!$customer) {
    jsonResponse(['status' => 'not_found', 'phone' => $phone]);
}

// Fetch CRM stats for this customer
$statsStmt = $pdo->prepare("SELECT COUNT(id) as total_visits, COALESCE(SUM(net_payable), 0) as total_spent, MAX(sale_date) as last_visit FROM sales WHERE customer_id = ?");
$statsStmt->execute([$customer['id']]);
$stats = $statsStmt->fetch();

// Fetch last 3 purchases (models / items)
$recentStmt = $pdo->prepare("SELECT si.item_name, si.imei, s.sale_date
                             FROM sale_items si
                             JOIN sales s ON si.sale_id = s.id
                             WHERE s.customer_id = ?
                             ORDER BY s.id DESC LIMIT 3");
$recentStmt->execute([$customer['id']]);
$recentItems = $recentStmt->fetchAll();

jsonResponse([
    'status' => 'found',
    'customer' => [
        'id' => (int)$customer['id'],
        'name' => $customer['name'],
        'phone' => $customer['phone'],
        'city' => $customer['city'] ?? '',
        'area' => $customer['area'] ?? '',
        'gender' => $customer['gender'] ?? 'unspecified',
        'customer_type' => $customer['customer_type'] ?? 'retail',
        'preferred_brand' => $customer['preferred_brand'] ?? '',
        'loyalty_points' => (int)($customer['loyalty_points'] ?? 0),
        'current_balance' => (float)$customer['current_balance'],
        'whatsapp_opt_in' => (int)($customer['whatsapp_opt_in'] ?? 1),
        'total_visits' => (int)($stats['total_visits'] ?? 0),
        'total_spent' => (float)($stats['total_spent'] ?? 0),
        'last_visit' => $stats['last_visit'] ?: $customer['last_visit_date'],
        'recent_items' => $recentItems
    ]
]);
