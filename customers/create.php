<?php
// customers/create.php - Customer Creation Handler (with CRM & Duplicate Phone Protection)
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    if (!in_array($gender, ['male', 'female', 'other', 'unspecified'])) {
        $gender = 'unspecified';
    }
    $date_of_birth = !empty($_POST['date_of_birth']) ? sanitize($_POST['date_of_birth']) : null;
    $customer_type = sanitize($_POST['customer_type'] ?? 'retail');
    if (!in_array($customer_type, ['retail', 'vip', 'wholesale', 'corporate'])) {
        $customer_type = 'retail';
    }
    $preferred_brand = sanitize($_POST['preferred_brand'] ?? '');
    $whatsapp_opt_in = isset($_POST['whatsapp_opt_in']) ? (int)(bool)$_POST['whatsapp_opt_in'] : 1;
    $remarks = sanitize($_POST['remarks'] ?? '');
    $credit_limit = (float)($_POST['credit_limit'] ?? 50000);
    $opening_balance = (float)($_POST['opening_balance'] ?? 0);

    if (empty($name) || empty($phone)) {
        if (!empty($_GET['ajax'])) {
            jsonResponse(['status' => 'error', 'message' => 'Name and Phone are required.'], 400);
        }
        flash('danger', 'Name and Phone are required.');
        redirect(BASE_URL . 'customers/index.php');
    }

    try {
        // Check for duplicate phone number
        $cleanPhone = preg_replace('/[^0-9+]/', '', $phone);
        $dupStmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ? OR REPLACE(REPLACE(phone, '-', ''), ' ', '') = ? LIMIT 1");
        $dupStmt->execute([$phone, $cleanPhone]);
        $existing = $dupStmt->fetch();

        if ($existing) {
            if (!empty($_GET['ajax'])) {
                jsonResponse([
                    'status' => 'success',
                    'existing' => true,
                    'customer' => [
                        'id' => (int)$existing['id'],
                        'name' => $existing['name'],
                        'phone' => $existing['phone'],
                        'city' => $existing['city'] ?? '',
                        'customer_type' => $existing['customer_type'] ?? 'retail',
                        'loyalty_points' => (int)($existing['loyalty_points'] ?? 0)
                    ]
                ]);
            }
            flash('warning', "A customer with phone '{$phone}' already exists ({$existing['name']}).");
            redirect(BASE_URL . 'customers/ledger.php?id=' . $existing['id']);
        }

        $stmt = $pdo->prepare("INSERT INTO customers 
            (name, phone, alt_phone, email, cnic, address, city, area, gender, date_of_birth, customer_type, preferred_brand, whatsapp_opt_in, remarks, opening_balance, current_balance, credit_limit)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $name, $phone, $alt_phone, $email, $cnic, $address, $city, $area, $gender,
            $date_of_birth, $customer_type, $preferred_brand, $whatsapp_opt_in, $remarks,
            $opening_balance, $opening_balance, $credit_limit
        ]);
        $cid = $pdo->lastInsertId();

        logAudit($pdo, 'create', 'customers', $cid, "Added customer {$name} ({$phone}) - {$city}");

        if (!empty($_GET['ajax'])) {
            jsonResponse([
                'status' => 'success',
                'customer' => [
                    'id' => (int)$cid,
                    'name' => $name,
                    'phone' => $phone,
                    'city' => $city,
                    'customer_type' => $customer_type,
                    'loyalty_points' => 0
                ]
            ]);
        }

        flash('success', "Customer '{$name}' registered successfully.");
        redirect(BASE_URL . 'customers/index.php');

    } catch (Exception $e) {
        if (!empty($_GET['ajax'])) {
            jsonResponse(['status' => 'error', 'message' => $e->getMessage()], 400);
        }
        flash('danger', 'Error adding customer: ' . $e->getMessage());
        redirect(BASE_URL . 'customers/index.php');
    }
}
