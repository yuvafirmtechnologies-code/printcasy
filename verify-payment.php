<?php
/**
 * CoverCraft - Mobile Cover Store
 * Server-Side Razorpay Payment Verification (Phases 4 & Security Fix 04)
 *
 * Verifies Razorpay payment signatures using HMAC SHA-256 with constant-time
 * hash_equals comparison. Strictly validates:
 * 1. Cryptographic HMAC-SHA256 signature against secret.
 * 2. Payment ID belongs to expected Razorpay order ID.
 * 3. Payment status is 'captured'.
 * 4. Payment amount strictly matches order total converted to integer paise.
 * 5. Payment currency is strictly 'INR'.
 * 6. Payment belongs to the correct internal CoverCraft order.
 * 7. Payment ID has not already been processed for another order.
 *
 * Idempotent processing ensures duplicate requests return success without re-modifying state.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/RazorpayService.php';

start_secure_session();

$isAjax = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') ||
          str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');

/**
 * Emit an error response, optionally update order to failed, and exit.
 */
function fail_payment_verification(
    string $userMsg,
    string $logReason,
    bool $isAjax,
    ?int $internalOrderId = null,
    int $httpCode = 400
): void {
    error_log("CoverCraft Payment Verification FAILED: " . $logReason);

    if ($internalOrderId !== null && $internalOrderId > 0) {
        update_order_payment_failure($internalOrderId, $logReason);
    }

    if ($isAjax) {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => $userMsg]);
        exit;
    }

    $url = 'payment-failed.php?error=' . urlencode($userMsg);
    if ($internalOrderId !== null && $internalOrderId > 0) {
        $url .= '&order_id=' . $internalOrderId;
    }
    header('Location: ' . $url);
    exit;
}

// Read input parameters (POST form or JSON)
$inputData = [];
$rawInput = file_get_contents('php://input');
if (!empty($rawInput)) {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $inputData = $decoded;
    }
}
if (empty($inputData)) {
    $inputData = $_POST;
}

$paymentId  = trim((string) ($inputData['razorpay_payment_id'] ?? ''));
$orderIdRzp = trim((string) ($inputData['razorpay_order_id'] ?? ''));
$signature  = trim((string) ($inputData['razorpay_signature'] ?? ''));

// Validate required parameters from Razorpay modal
if (empty($paymentId) || empty($orderIdRzp) || empty($signature)) {
    fail_payment_verification(
        'Incomplete payment response parameters received.',
        'Missing paymentId, orderIdRzp, or signature',
        $isAjax,
        null,
        400
    );
}

$razorpay = new RazorpayService();

// -------------------------------------------------------------------------
// 1. Cryptographic HMAC-SHA256 Signature Verification
// -------------------------------------------------------------------------
$isValidSignature = $razorpay->verifyPaymentSignature($orderIdRzp, $paymentId, $signature);
if (!$isValidSignature) {
    fail_payment_verification(
        'Payment verification failed: Invalid digital signature.',
        "Invalid HMAC signature for payment {$paymentId} and order {$orderIdRzp}",
        $isAjax,
        null,
        400
    );
}

// -------------------------------------------------------------------------
// 2. Locate internal CoverCraft order and payment record in MySQL
// -------------------------------------------------------------------------
$pdo = getDB();
$stmt = $pdo->prepare("
    SELECT p.id AS payment_id, p.order_id, p.payment_status AS current_payment_status,
           p.gateway_payment_id,
           o.id AS internal_order_id, o.order_number, o.payment_status AS order_payment_status,
           o.total_amount, o.payment_option
    FROM `payments` p
    JOIN `orders` o ON p.order_id = o.id
    WHERE p.gateway_order_id = :gid
    ORDER BY p.id DESC
    LIMIT 1
");
$stmt->execute([':gid' => $orderIdRzp]);
$orderRecord = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$orderRecord) {
    fail_payment_verification(
        'No corresponding order record found for this transaction.',
        "No matching order in DB for gateway_order_id {$orderIdRzp}",
        $isAjax,
        null,
        404
    );
}

$internalOrderId = (int) $orderRecord['internal_order_id'];
$orderNumber     = (string) $orderRecord['order_number'];

// -------------------------------------------------------------------------
// 3. Idempotency Check: Order already paid with this exact payment ID
// -------------------------------------------------------------------------
if (in_array($orderRecord['order_payment_status'], ['paid', 'partially_paid'], true)) {
    if (!empty($orderRecord['gateway_payment_id']) && hash_equals($orderRecord['gateway_payment_id'], $paymentId)) {
        if (isset($_SESSION['active_checkout'])) {
            unset($_SESSION['active_checkout']);
        }
        if (!isset($_SESSION['authorized_orders']) || !is_array($_SESSION['authorized_orders'])) {
            $_SESSION['authorized_orders'] = [];
        }
        $_SESSION['authorized_orders'][$internalOrderId] = true;

        $redirectUrl = 'order-success.php?order_number=' . urlencode($orderNumber);
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'redirect' => $redirectUrl, 'order_number' => $orderNumber]);
            exit;
        }
        header('Location: ' . $redirectUrl);
        exit;
    } else {
        fail_payment_verification(
            'Order has already been processed under a different payment reference.',
            "Order {$orderNumber} is already paid with another payment ID",
            $isAjax,
            $internalOrderId,
            400
        );
    }
}

// -------------------------------------------------------------------------
// 4. Check 7: Payment Reuse Check — Payment must NOT belong to another order
// -------------------------------------------------------------------------
$dupStmt = $pdo->prepare("
    SELECT p.order_id, o.order_number
    FROM `payments` p
    JOIN `orders` o ON p.order_id = o.id
    WHERE p.gateway_payment_id = :pay_id
      AND p.order_id != :order_id
      AND p.payment_status = 'captured'
    LIMIT 1
");
$dupStmt->execute([
    ':pay_id'   => $paymentId,
    ':order_id' => $internalOrderId
]);
$reusedRecord = $dupStmt->fetch(PDO::FETCH_ASSOC);
if ($reusedRecord) {
    fail_payment_verification(
        'Payment verification failed: Payment has already been processed for another order.',
        "SECURITY ALERT: Payment ID {$paymentId} already captured on Order {$reusedRecord['order_number']}, attempted reuse on Order {$orderNumber}",
        $isAjax,
        $internalOrderId,
        400
    );
}

// -------------------------------------------------------------------------
// 5. Fetch payment details from Razorpay API
// -------------------------------------------------------------------------
$paymentDetails = [];
try {
    $paymentDetails = $razorpay->fetchPayment($paymentId);
} catch (Throwable $e) {
    fail_payment_verification(
        'Payment verification failed: Unable to verify transaction with payment gateway.',
        "Razorpay fetchPayment API error for {$paymentId}: " . $e->getMessage(),
        $isAjax,
        $internalOrderId,
        400
    );
}

if (empty($paymentDetails) || !is_array($paymentDetails)) {
    fail_payment_verification(
        'Payment verification failed: Invalid response from payment gateway.',
        "Razorpay fetchPayment returned empty payload for {$paymentId}",
        $isAjax,
        $internalOrderId,
        400
    );
}

// -------------------------------------------------------------------------
// 6. Check 2: Payment must belong to the expected Razorpay Order
// -------------------------------------------------------------------------
$paymentRzpOrderId = trim((string) ($paymentDetails['order_id'] ?? ''));
if ($paymentRzpOrderId === '' || !hash_equals($orderIdRzp, $paymentRzpOrderId)) {
    fail_payment_verification(
        'Payment verification failed: Payment does not belong to the expected order.',
        "SECURITY ALERT: Payment {$paymentId} belongs to Razorpay order '{$paymentRzpOrderId}', expected '{$orderIdRzp}' for Order {$orderNumber}",
        $isAjax,
        $internalOrderId,
        400
    );
}

// -------------------------------------------------------------------------
// 7. Check 3: Payment status must be 'captured'
// -------------------------------------------------------------------------
$paymentStatus = strtolower(trim((string) ($paymentDetails['status'] ?? '')));
if ($paymentStatus !== 'captured') {
    fail_payment_verification(
        "Payment verification failed: Payment status is {$paymentStatus} and was not captured.",
        "Payment {$paymentId} status is '{$paymentStatus}', expected 'captured'",
        $isAjax,
        $internalOrderId,
        400
    );
}

// -------------------------------------------------------------------------
// 8. Check 4: Payment amount must strictly match expected online amount (100% or 25% advance)
// -------------------------------------------------------------------------
$expectedSplit = calculate_split_payment((float) $orderRecord['total_amount'], (string) ($orderRecord['payment_option'] ?? 'full_prepaid'));
$expectedPaise = inr_to_paise($expectedSplit['online_amount']);
$actualPaise   = isset($paymentDetails['amount']) ? (int) $paymentDetails['amount'] : 0;

if ($actualPaise !== $expectedPaise) {
    fail_payment_verification(
        'Payment verification failed: Payment amount does not match order total.',
        "SECURITY ALERT: Amount mismatch for Order {$orderNumber}. Expected: {$expectedPaise} paise, Received: {$actualPaise} paise",
        $isAjax,
        $internalOrderId,
        400
    );
}

// -------------------------------------------------------------------------
// 9. Check 5: Payment currency must be strictly 'INR'
// -------------------------------------------------------------------------
$actualCurrency = strtoupper(trim((string) ($paymentDetails['currency'] ?? '')));
if ($actualCurrency !== 'INR') {
    fail_payment_verification(
        'Payment verification failed: Payment currency must be INR.',
        "SECURITY ALERT: Currency mismatch for Order {$orderNumber}. Expected: INR, Received: '{$actualCurrency}'",
        $isAjax,
        $internalOrderId,
        400
    );
}

// -------------------------------------------------------------------------
// 10. All checks passed! Finalize order, dissociate designs, clear cart
// -------------------------------------------------------------------------
$paymentMethod = (string) ($paymentDetails['method'] ?? 'online');

$updateSuccess = update_order_payment_success(
    $internalOrderId,
    $paymentId,
    $signature,
    $paymentMethod,
    $paymentDetails
);

if (!$updateSuccess) {
    fail_payment_verification(
        'Failed to finalize order in database.',
        "update_order_payment_success returned false for Order {$internalOrderId}",
        $isAjax,
        $internalOrderId,
        500
    );
}

// Preserve order authorization in customer session
if (!isset($_SESSION['authorized_orders']) || !is_array($_SESSION['authorized_orders'])) {
    $_SESSION['authorized_orders'] = [];
}
$_SESSION['authorized_orders'][(int) $internalOrderId] = true;

require_once __DIR__ . '/includes/EmailService.php';
$paidOrder = get_order_by_id((int) $internalOrderId);
$payEmailEvt = (($paidOrder['payment_option'] ?? '') === 'partial_cod_25') ? 'advance_paid' : 'payment_success';
notify_order_event((int) $internalOrderId, $payEmailEvt, ['transaction_id' => $paymentId]);

// Clear active checkout session context
if (isset($_SESSION['active_checkout'])) {
    unset($_SESSION['active_checkout']);
}

$redirectUrl = 'order-success.php?order_number=' . urlencode($orderNumber);

if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success'      => true,
        'redirect'     => $redirectUrl,
        'order_number' => $orderNumber,
        'payment_id'   => $paymentId
    ]);
    exit;
}

header('Location: ' . $redirectUrl);
exit;
