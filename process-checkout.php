<?php
/**
 * CoverCraft - Mobile Cover Store
 * Server-Side Checkout Order Processor (Phase 4)
 *
 * Validates customer details and delivery address, computes tamper-proof
 * database totals, creates a pending order in MySQL, and calls the Razorpay
 * Orders API to initiate payment.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/RazorpayService.php';

start_secure_session();
enforce_feature_enabled('feature_checkout', 'Checkout is currently disabled by the store administrator.');

// Ensure only POST requests are accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$isJsonRequest = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') ||
                 str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');

header('Content-Type: application/json; charset=utf-8');

// Read request inputs (support JSON or form-encoded POST)
$rawInput = file_get_contents('php://input');
$inputData = [];
if (!empty($rawInput)) {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $inputData = $decoded;
    }
}
if (empty($inputData)) {
    $inputData = $_POST;
}

// 1. Verify CSRF Token
$token = $inputData['_csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if (!verify_csrf_token($token)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error'   => 'CSRF validation failed. Please refresh the page and try again.'
    ]);
    exit;
}

// 2. Fetch and verify shopping cart
$cartItems = get_cart_items();
if (empty($cartItems)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => 'Your shopping cart is empty. Please add a cover before proceeding to checkout.'
    ]);
    exit;
}

foreach ($cartItems as $ci) {
    if (($ci['product_status'] ?? 'active') !== 'active') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => "'{$ci['product_name']}' is currently unavailable. Please remove or replace it in your cart."
        ]);
        exit;
    }
}

$cartTotals = get_cart_totals();
if ($cartTotals['total_amount'] <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => 'Invalid cart total amount.'
    ]);
    exit;
}

// 3. Validate Guest Customer Information
$errors = [];

$customerName = sanitize_text($inputData['customer_name'] ?? '');
if (strlen($customerName) < 2 || strlen($customerName) > 150) {
    $errors['customer_name'] = 'Please enter your full name (at least 2 characters).';
}

$emailRequired = is_feature_enabled('checkout_email_required', false);
$email = trim(strtolower($inputData['email'] ?? ''));
if (($emailRequired && $email === '') || ($email !== '' && !validate_email($email))) {
    $errors['email'] = $emailRequired ? 'Please enter a valid email address.' : 'Please enter a valid email address or leave it blank.';
}

$phone = trim($inputData['phone'] ?? '');
if (!validate_indian_phone($phone)) {
    $errors['phone'] = 'Please enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.';
}

// 4. Validate Delivery Address
$house = sanitize_text($inputData['house'] ?? '');
if (strlen($house) < 2 || strlen($house) > 150) {
    $errors['house'] = 'Please enter your House, Flat, or Building details.';
}

$street = sanitize_text($inputData['street'] ?? '');
if (strlen($street) < 3 || strlen($street) > 200) {
    $errors['street'] = 'Please enter your Street, Locality, or Area.';
}

$landmarkRequired = is_feature_enabled('checkout_landmark_required', false);
$landmark = sanitize_text($inputData['landmark'] ?? '');
if ($landmarkRequired && strlen($landmark) < 2) {
    $errors['landmark'] = 'Please enter a nearby landmark.';
}

$city = sanitize_text($inputData['city'] ?? '');
if (strlen($city) < 2 || strlen($city) > 100) {
    $errors['city'] = 'Please enter your City or Town.';
}

$state = sanitize_text($inputData['state'] ?? '');
$validStates = get_indian_states();
if (empty($state) || !in_array($state, $validStates, true)) {
    $errors['state'] = 'Please select a valid State / Union Territory.';
}

$pincode = trim($inputData['pincode'] ?? '');
if (!validate_indian_pincode($pincode)) {
    $errors['pincode'] = 'Please enter a valid 6-digit Indian PIN code.';
}

if (!empty($errors)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'error'   => 'Please correct the errors in the form.',
        'errors'  => $errors
    ]);
    exit;
}

// 5. Check Razorpay Service readiness & admin payment toggles
if (!is_feature_enabled('razorpay_enabled', true)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error'   => 'Online payments are currently disabled by the store administrator.'
    ]);
    exit;
}
$razorpay = new RazorpayService();
if (!$razorpay->isConfigured()) {
    error_log('PRINTCASY Razorpay config check failed: ' . json_encode($razorpay->getDiagnosticStatus()));
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Payment gateway is not currently configured on this server.'
    ]);
    exit;
}

try {
    $paymentOption = trim((string) ($inputData['payment_option'] ?? 'full_prepaid'));
    if ($paymentOption !== 'partial_cod_25') {
        $paymentOption = 'full_prepaid';
    }
    if ($paymentOption === 'full_prepaid' && !is_feature_enabled('payment_full_online_enabled', true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => '100% online payment option is currently disabled.']);
        exit;
    }
    if ($paymentOption === 'partial_cod_25' && !is_feature_enabled('payment_partial_cod_enabled', true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Partial COD option is currently disabled.']);
        exit;
    }

    // Recompute authoritative cart totals for the selected payment option (includes COD fee if applicable)
    $cartTotals = get_cart_totals(null, $paymentOption);

    // 6. Create internal pending order in MySQL
    $customerData = [
        'customer_id' => !empty($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : null,
        'name'        => $customerName,
        'phone'       => normalize_indian_phone($phone),
        'email'       => $email
    ];

    $deliveryData = [
        'house'    => $house,
        'street'   => $street,
        'landmark' => $landmark,
        'city'     => $city,
        'state'    => $state,
        'pincode'  => $pincode
    ];

    $createdOrder = create_pending_order($customerData, $deliveryData, $cartTotals, $cartItems, $paymentOption);
    $orderId = (int) $createdOrder['order_id'];
    $orderNumber = $createdOrder['order_number'];
    $onlinePayable = (float) $createdOrder['online_amount'];
    $codBalance = (float) $createdOrder['cod_balance'];
    $advPct = (int) ($createdOrder['advance_pct'] ?? 25);

    require_once __DIR__ . '/includes/EmailService.php';
    notify_order_event($orderId, 'order_placed');

    // 7. Create Razorpay order via API for authoritative online amount (100% or 25% advance)
    $amountInPaise = inr_to_paise($onlinePayable);
    $receipt = 'rcpt_' . substr(str_replace('-', '', $orderNumber), 0, 32);

    $notes = [
        'order_number'   => $orderNumber,
        'payment_option' => $paymentOption,
        'order_total'    => number_format((float) $cartTotals['total_amount'], 2, '.', ''),
        'cod_balance'    => number_format($codBalance, 2, '.', ''),
        'customer_name'  => $customerName,
        'customer_phone' => $customerData['phone'],
        'customer_email' => $email,
        'item_count'     => (string) $cartTotals['item_count']
    ];

    $rzpOrder = $razorpay->createOrder($amountInPaise, $receipt, $notes, 'INR');

    if (empty($rzpOrder['id'])) {
        throw new RuntimeException('Failed to receive Razorpay order identifier.');
    }

    $razorpayOrderId = (string) $rzpOrder['id'];

    // 8. Record payment record in MySQL payments table
    record_pending_payment($orderId, $razorpayOrderId, $onlinePayable, 'INR');

    // Store active checkout context in session
    $_SESSION['active_checkout'] = [
        'order_id'          => $orderId,
        'order_number'      => $orderNumber,
        'razorpay_order_id' => $razorpayOrderId,
        'amount_paise'      => $amountInPaise,
        'payment_option'    => $paymentOption,
        'created_at'        => time()
    ];

    if (!isset($_SESSION['authorized_orders']) || !is_array($_SESSION['authorized_orders'])) {
        $_SESSION['authorized_orders'] = [];
    }
    $_SESSION['authorized_orders'][(int) $orderId] = true;

    $orderDesc = ($paymentOption === 'partial_cod_25')
        ? "{$advPct}% Advance for Order {$orderNumber} (COD Balance: ₹" . number_format($codBalance, 2) . ")"
        : "Order {$orderNumber} ({$cartTotals['item_count']} item" . ($cartTotals['item_count'] > 1 ? 's' : '') . ")";

    // 9. Respond with verified parameters for the frontend Razorpay Checkout modal
    echo json_encode([
        'success'               => true,
        'key_id'                => $razorpay->getKeyId(),
        'razorpay_order_id'     => $razorpayOrderId,
        'amount'                => $amountInPaise,
        'currency'              => 'INR',
        'order_id'              => $orderId,
        'order_number'          => $orderNumber,
        'payment_option'        => $paymentOption,
        'online_amount'         => $onlinePayable,
        'cod_balance'           => $codBalance,
        'store_name'            => APP_NAME,
        'order_description'     => $orderDesc,
        'prefill'               => [
            'name'    => $customerName,
            'email'   => $email,
            'contact' => $customerData['phone']
        ],
        'notes'                 => $notes,
        'redirect_verify_url'   => 'verify-payment.php',
        'redirect_failure_url'  => 'payment-failed.php?order_id=' . $orderId
    ], JSON_UNESCAPED_SLASHES);
    exit;

} catch (Throwable $e) {
    error_log("process-checkout exception: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Failed to initiate order and payment gateway session: ' . $e->getMessage()
    ]);
    exit;
}

