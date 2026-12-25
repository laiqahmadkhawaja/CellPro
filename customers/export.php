<?php
// customers/export.php - Export Filtered Client CRM Database to CSV for Marketing / WhatsApp Broadcasts
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$search = trim($_GET['search'] ?? '');
$city = trim($_GET['city'] ?? '');
$tier = trim($_GET['tier'] ?? '');
$brand = trim($_GET['brand'] ?? '');

$sql = "SELECT c.*, 
               (SELECT COUNT(id) FROM sales WHERE customer_id = c.id) as total_invoices,
               (SELECT COALESCE(SUM(net_payable), 0) FROM sales WHERE customer_id = c.id) as total_spent
        FROM customers c
        WHERE c.id > 1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (c.name LIKE ? OR c.phone LIKE ? OR c.cnic LIKE ? OR c.city LIKE ? OR c.area LIKE ?)";
    $t = "%{$search}%";
    $params = array_merge($params, [$t, $t, $t, $t, $t]);
}
if (!empty($city)) {
    $sql .= " AND c.city = ?";
    $params[] = $city;
}
if (!empty($tier)) {
    $sql .= " AND c.customer_type = ?";
    $params[] = $tier;
}
if (!empty($brand)) {
    $sql .= " AND c.preferred_brand = ?";
    $params[] = $brand;
}

$sql .= " ORDER BY total_spent DESC, c.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$filename = 'CellPro_Clients_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
// UTF-8 BOM for Excel compatibility
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

fputcsv($out, [
    'Client ID', 'Full Name', 'Mobile Number', 'Alternate Phone', 'City', 'Area',
    'Gender', 'Date of Birth', 'Client Tier', 'Preferred Brand', 'WhatsApp Opt-In',
    'Email', 'CNIC', 'Total Visits', 'Total Spent (Rs.)', 'Loyalty Points',
    'Last Visit Date', 'Outstanding Balance (Rs.)', 'Registered Date'
]);

foreach ($rows as $r) {
    fputcsv($out, [
        $r['id'],
        $r['name'],
        $r['phone'],
        $r['alt_phone'] ?? '',
        $r['city'] ?? '',
        $r['area'] ?? '',
        ucfirst($r['gender'] ?? 'unspecified'),
        $r['date_of_birth'] ?? '',
        strtoupper($r['customer_type'] ?? 'retail'),
        $r['preferred_brand'] ?? '',
        !empty($r['whatsapp_opt_in']) ? 'Yes' : 'No',
        $r['email'] ?? '',
        $r['cnic'] ?? '',
        $r['total_invoices'],
        number_format((float)$r['total_spent'], 2, '.', ''),
        $r['loyalty_points'] ?? 0,
        $r['last_visit_date'] ?? '',
        number_format((float)$r['current_balance'], 2, '.', ''),
        $r['created_at']
    ]);
}

fclose($out);
exit;
