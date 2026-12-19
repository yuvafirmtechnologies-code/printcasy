<?php
/**
 * CoverCraft - Mobile Cover Store
 * Razorpay Webhook Endpoint (Phases 4 & Security Fix 04)
 *
 * Listens for asynchronous payment status updates from Razorpay:
 * payment.captured, order.paid, payment.failed.
 *
 * Verifies authenticity via HMAC-SHA256 signature against RAZORPAY_WEBHOOK_SECRET.
 * Applies strict server-side validation:
 * 1. Webhook HMAC-SHA256 signature verification.
 * 2. Payment ID belongs to expected Razorpay order ID.
 * 3. Payment status is 'captured' (for payment.captured events).
 * 4. Payment amount strictly matches order total in integer paise.
 * 5. Payment currency is strictly 'INR'.
 * 6. Payment belongs to the correct internal CoverCraft order.
 * 7. Payment has not already been captured on another order.
 *
 * Idempotent processing ensures no duplicate state transitions.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/RazorpayService.php';

header('Content-Type: application/json; charset=utf-8');

// Ensure request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
    exit;
}

$rawPayload = (string) file_get_contents('php://input');
$signatureHeader = (string) ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');

if (empty($rawPayload) || empty($signatureHeader)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing payload or signature header']);
    exit;
}

$razorpay = new RazorpayService();

// 1. Verify webhook signature cryptographically
if (!$razorpay->verifyWebhookSignature($rawPayload, $signatureHeader)) {
    error_log("Razorpay Webhook: Invalid signature received.");
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid webhook signature']);
    exit;
}

$data = json_decode($rawPayload, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Malformed JSON payload']);
    exit;
}

$event = (string) ($data['event'] ?? '');
$pdo = getDB();

try {
    switch ($event) {
        case 'payment.captured':
        case 'order.paid':
            $paymentEntity  = $data['payload']['payment']['entity'] ?? [];
            $rzpOrderId     = trim((string) ($paymentEntity['order_id'] ?? ''));
            $paymentId      = trim((string) ($paymentEntity['id'] ?? ''));
            $method         = (string) ($paymentEntity['method'] ?? 'online');
            $actualPaise    = isset($paymentEntity['amount']) ? (int) $paymentEntity['amount'] : 0;
            $actualCurrency = strtoupper(trim((string) ($paymentEntity['currency'] ?? '')));
            $status         = strtolower(trim((string) ($paymentEntity['status'] ?? '')));

            if (empty($rzpOrderId)) {
                $orderEntity = $data['payload']['order']['entity'] ?? [];
                $rzpOrderId = trim((string) ($orderEntity['id'] ?? ''));
            }

            if (empty($rzpOrderId) || empty($paymentId)) {
                error_log("Razorpay Webhook: Missing order_id or payment_id in {$event} payload");
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Missing order or payment identifier']);
                exit;
            }

            $stmt = $pdo->prepare("
                SELECT p.id AS payment_record_id, p.order_id, p.payment_status AS current_payment_status,
                       p.gateway_payment_id,
                       o.order_number, o.payment_status AS order_payment_status,
                       o.total_amount, o.payment_option
                FROM `payments` p
                JOIN `orders` o ON p.order_id = o.id
                WHERE p.gateway_order_id = :gid
                ORDER BY p.id DESC
                LIMIT 1
            ");
            $stmt->execute([':gid' => $rzpOrderId]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                error_log("Razorpay Webhook: No order matching gateway order ID {$rzpOrderId}");
                // Return 200 OK so Razorpay does not retry forever for unmapped test orders
                echo json_encode(['status' => 'ignored', 'message' => 'Order not found in CoverCraft']);
                exit;
            }

            $internalOrderId = (int) $record['order_id'];
            $orderNumber     = (string) $record['order_number'];

            // 1. Idempotency Check: already paid/partially_paid with this exact payment ID
            if (in_array($record['order_payment_status'], ['paid', 'partially_paid'], true)) {
                error_log("Razorpay Webhook: Order {$orderNumber} is already marked paid (idempotent ignore)");
                echo json_encode(['status' => 'success', 'message' => 'Order already processed']);
                exit;
            }

            // 2. Check 7: Payment Reuse Check — Payment must NOT belong to another order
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
                error_log("Razorpay Webhook SECURITY ALERT: Payment {$paymentId} already captured for Order {$reusedRecord['order_number']}; rejected reuse on Order {$orderNumber}");
                update_order_payment_failure($internalOrderId, "Payment already used on Order {$reusedRecord['order_number']}");
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Payment already processed for another order']);
                exit;
            }

            // 3. Check 2: Payment entity order_id association
            if (!empty($paymentEntity['order_id']) && !hash_equals($rzpOrderId, (string) $paymentEntity['order_id'])) {
                error_log("Razorpay Webhook SECURITY ALERT: Payment order_id '{$paymentEntity['order_id']}' does not match expected '{$rzpOrderId}' for Order {$orderNumber}");
                update_order_payment_failure($internalOrderId, "Payment belongs to a different Razorpay order");
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Payment order ID mismatch']);
                exit;
            }

            // 4. Check 3: Status must be captured
            if ($event === 'payment.captured' && $status !== 'captured') {
                error_log("Razorpay Webhook: Payment status '{$status}' is not captured for Order {$orderNumber}");
                update_order_payment_failure($internalOrderId, "Payment status is {$status}, not captured");
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Payment is not captured']);
                exit;
            }

            // 5. Check 4: Amount Verification in Integer Paise (100% or 25% advance)
            $expectedSplit = calculate_split_payment((float) $record['total_amount'], (string) ($record['payment_option'] ?? 'full_prepaid'));
            $expectedPaise = inr_to_paise($expectedSplit['online_amount']);
            if ($actualPaise !== $expectedPaise) {
                error_log("Razorpay Webhook SECURITY ALERT: Amount mismatch for Order {$orderNumber}. Expected: {$expectedPaise} paise, Received: {$actualPaise} paise");
                update_order_payment_failure($internalOrderId, "Webhook amount mismatch: expected {$expectedPaise}, got {$actualPaise}");
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Payment amount mismatch']);
                exit;
            }

            // 6. Check 5: Currency must be INR
            if ($actualCurrency !== 'INR') {
                error_log("Razorpay Webhook SECURITY ALERT: Currency mismatch for Order {$orderNumber}. Expected: INR, Received: '{$actualCurrency}'");
                update_order_payment_failure($internalOrderId, "Webhook currency mismatch: expected INR, got {$actualCurrency}");
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Payment currency mismatch']);
                exit;
            }

            // All checks passed! Finalize order in database
            update_order_payment_success(
                $internalOrderId,
                $paymentId,
                $signatureHeader,
                $method,
                $paymentEntity
            );
            require_once __DIR__ . '/includes/EmailService.php';
            $paidOrder = get_order_by_id((int) $internalOrderId);
            $payEmailEvt = (($paidOrder['payment_option'] ?? '') === 'partial_cod_25') ? 'advance_paid' : 'payment_success';
            notify_order_event((int) $internalOrderId, $payEmailEvt, ['transaction_id' => $paymentId]);
            error_log("Razorpay Webhook: Successfully processed {$event} for Order ID {$internalOrderId} ({$orderNumber})");
            break;

        case 'payment.failed':
            $paymentEntity = $data['payload']['payment']['entity'] ?? [];
            $rzpOrderId = trim((string) ($paymentEntity['order_id'] ?? ''));
            $errorDesc = (string) ($paymentEntity['error_description'] ?? 'Payment failed via webhook');

            if (!empty($rzpOrderId)) {
                $stmt = $pdo->prepare("
                    SELECT p.order_id, o.payment_status 
                    FROM `payments` p 
                    JOIN `orders` o ON p.order_id = o.id 
                    WHERE p.gateway_order_id = :gid 
                    LIMIT 1
                ");
                $stmt->execute([':gid' => $rzpOrderId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && $row['payment_status'] !== 'paid') {
                    $orderId = (int) $row['order_id'];
                    update_order_payment_failure($orderId, $errorDesc);
                    error_log("Razorpay Webhook: Marked Order ID {$orderId} as failed");
                }
            }
            break;

        default:
            // Unhandled event; respond 200 OK so Razorpay does not retry unnecessarily
            break;
    }

    echo json_encode(['status' => 'success', 'event' => $event]);
    exit;

} catch (Throwable $e) {
    error_log("Razorpay Webhook execution exception: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Internal server error processing webhook']);
    exit;
}
