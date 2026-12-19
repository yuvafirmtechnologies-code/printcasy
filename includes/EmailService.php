<?php
/**
 * PRINTCASY - Zero-Dependency SMTP Email Service & Notification Dispatcher
 *
 * Sends branded HTML + plain-text emails over SMTP (TLS/STARTTLS/plain)
 * using credentials stored outside the webroot in .env.
 * Includes idempotent deduplication via `notification_logs` and never
 * throws uncaught exceptions into checkout, payment, or order workflows.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/functions.php';

class EmailService {
    private string $host;
    private int $port;
    private string $encryption;
    private string $user;
    private string $pass;
    private string $fromEmail;
    private string $fromName;
    private int $timeout;

    public function __construct(int $timeout = 15) {
        $this->host       = trim((string) env('SMTP_HOST', ''));
        $this->port       = (int) env('SMTP_PORT', 587);
        $this->encryption = strtolower(trim((string) env('SMTP_ENCRYPTION', 'tls')));
        $this->user       = trim((string) env('SMTP_USER', ''));
        $this->pass       = (string) env('SMTP_PASS', '');
        $this->fromEmail  = trim((string) env('SMTP_FROM_EMAIL', $this->user ?: 'no-reply@printcasy.local'));
        $this->fromName   = trim((string) env('SMTP_FROM_NAME', 'PRINTCASY'));
        $this->timeout    = $timeout;
    }

    public function isConfigured(): bool {
        return $this->host !== '' && $this->port > 0 && $this->user !== '' && $this->pass !== '';
    }

    public function getDiagnosticStatus(): array {
        return [
            'host_present'       => $this->host !== '',
            'host_masked'        => $this->host !== '' ? $this->host . ':' . $this->port : 'Not set',
            'encryption'         => $this->encryption ?: 'none',
            'user_present'       => $this->user !== '',
            'user_display'       => $this->user !== '' ? $this->user : 'Not set',
            'pass_present'       => $this->pass !== '',
            'from_email'         => $this->fromEmail,
            'configured'         => $this->isConfigured(),
        ];
    }

    /**
     * Send an email via SMTP and record the delivery attempt in `notification_logs`.
     *
     * @return array{success: bool, status: string, error: ?string}
     */
    public function send(
        string $toEmail,
        string $subject,
        string $htmlBody,
        string $textBody,
        string $dedupKey = ''
    ): array {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'status' => 'invalid_recipient', 'error' => 'Invalid recipient email address.'];
        }

        if ($dedupKey !== '' && $this->wasAlreadySent($dedupKey, $toEmail)) {
            return ['success' => true, 'status' => 'deduplicated', 'error' => null];
        }

        if (!$this->isConfigured()) {
            $this->logAttempt($toEmail, $subject, 'not_configured', trim("{$dedupKey} SMTP credentials not configured in .env"));
            return ['success' => false, 'status' => 'not_configured', 'error' => 'SMTP credentials are not configured in .env.'];
        }

        try {
            $this->sendSmtp($toEmail, $subject, $htmlBody, $textBody);
            $this->logAttempt($toEmail, $subject, 'sent', $dedupKey !== '' ? $dedupKey : 'Delivered via SMTP');
            return ['success' => true, 'status' => 'sent', 'error' => null];
        } catch (Throwable $e) {
            $errMsg = $e->getMessage();
            error_log('PRINTCASY EmailService SMTP error: ' . $errMsg);
            $this->logAttempt($toEmail, $subject, 'failed', trim(($dedupKey !== '' ? $dedupKey . ' | ' : '') . $errMsg));
            return ['success' => false, 'status' => 'failed', 'error' => $errMsg];
        }
    }

    private function wasAlreadySent(string $dedupKey, string $recipient): bool {
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare("
                SELECT id FROM `notification_logs`
                WHERE `channel` = 'email'
                  AND `recipient` = :r
                  AND `status` = 'sent'
                  AND `details` LIKE :k
                LIMIT 1
            ");
            $stmt->execute([':r' => $recipient, ':k' => '%' . $dedupKey . '%']);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function logAttempt(string $recipient, string $subject, string $status, string $details): void {
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare("
                INSERT INTO `notification_logs` (`channel`, `recipient`, `subject_or_template`, `status`, `details`)
                VALUES ('email', :r, :s, :st, :d)
            ");
            $stmt->execute([
                ':r'  => substr($recipient, 0, 150),
                ':s'  => substr($subject, 0, 200),
                ':st' => substr($status, 0, 50),
                ':d'  => substr($details, 0, 1000),
            ]);
        } catch (Throwable $e) {
            error_log('EmailService logAttempt error: ' . $e->getMessage());
        }
    }

    private function sendSmtp(string $toEmail, string $subject, string $htmlBody, string $textBody): void {
        $transport = ($this->encryption === 'ssl') ? 'ssl://' : 'tcp://';
        $target = $transport . $this->host . ':' . $this->port;

        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($target, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT);
        if (!$fp) {
            throw new RuntimeException("SMTP connection failed ({$errno}): {$errstr}");
        }

        stream_set_timeout($fp, $this->timeout);

        try {
            $this->expectCode($fp, [220]);
            $ehloHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
            $this->writeCmd($fp, "EHLO {$ehloHost}");
            $this->expectCode($fp, [250]);

            if ($this->encryption === 'tls') {
                $this->writeCmd($fp, 'STARTTLS');
                $this->expectCode($fp, [220]);
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP STARTTLS negotiation failed.');
                }
                $this->writeCmd($fp, "EHLO {$ehloHost}");
                $this->expectCode($fp, [250]);
            }

            $this->writeCmd($fp, 'AUTH LOGIN');
            $this->expectCode($fp, [334]);
            $this->writeCmd($fp, base64_encode($this->user));
            $this->expectCode($fp, [334]);
            $this->writeCmd($fp, base64_encode($this->pass));
            $this->expectCode($fp, [235]);

            $this->writeCmd($fp, 'MAIL FROM:<' . $this->sanitizeHeaderAddr($this->fromEmail) . '>');
            $this->expectCode($fp, [250]);
            $this->writeCmd($fp, 'RCPT TO:<' . $this->sanitizeHeaderAddr($toEmail) . '>');
            $this->expectCode($fp, [250, 251]);

            $this->writeCmd($fp, 'DATA');
            $this->expectCode($fp, [354]);

            $boundary = 'pc_' . bin2hex(random_bytes(12));
            $encodedSubject = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $subject)) . '?=';
            $safeFromName = str_replace(["\r", "\n", '"'], '', $this->fromName);

            $headers = [
                'Date: ' . date('r'),
                'From: "' . $safeFromName . '" <' . $this->sanitizeHeaderAddr($this->fromEmail) . '>',
                'To: <' . $this->sanitizeHeaderAddr($toEmail) . '>',
                'Subject: ' . $encodedSubject,
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];

            $mimeBody = implode("\r\n", $headers) . "\r\n\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($textBody)) . "\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($htmlBody)) . "\r\n"
                . "--{$boundary}--\r\n.";

            // Dot-stuff lines starting with '.' per RFC 5321
            $mimeBody = preg_replace('/^\./m', '..', substr($mimeBody, 0, -1)) . '.';
            fwrite($fp, $mimeBody . "\r\n");
            $this->expectCode($fp, [250]);

            $this->writeCmd($fp, 'QUIT');
        } finally {
            @fclose($fp);
        }
    }

    private function sanitizeHeaderAddr(string $addr): string {
        return str_replace(["\r", "\n", '<', '>'], '', trim($addr));
    }

    private function writeCmd($fp, string $cmd): void {
        fwrite($fp, $cmd . "\r\n");
    }

    private function expectCode($fp, array $allowedCodes): void {
        $resp = '';
        while (($line = fgets($fp, 515)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($resp, 0, 3);
        if (!in_array($code, $allowedCodes, true)) {
            throw new RuntimeException("Unexpected SMTP response ({$code}): " . trim($resp));
        }
    }
}

/**
 * Render a branded PRINTCASY HTML + plain-text email pair.
 *
 * @return array{html: string, text: string}
 */
function build_printcasy_email(string $headline, string $introText, array $order = [], array $items = [], array $extraRows = []): array {
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $safeHeadline = $esc($headline);
    $safeIntro = nl2br($esc($introText));

    $rowsHtml = '';
    $rowsText = '';
    if (!empty($order)) {
        $baseRows = [
            'Order Number'   => (string) ($order['order_number'] ?? ''),
            'Order Status'   => strtoupper((string) ($order['order_status'] ?? 'pending')),
            'Payment Status' => strtoupper(str_replace('_', ' ', (string) ($order['payment_status'] ?? 'pending'))),
            'Total Amount'   => format_inr_price((float) ($order['total_amount'] ?? 0)),
        ];
        if (!empty($order['payment_option']) && $order['payment_option'] === 'partial_cod_25') {
            $baseRows['Advance Paid'] = format_inr_price((float) ($order['advance_paid'] ?? 0));
            $baseRows['COD Balance']  = format_inr_price((float) ($order['cod_balance'] ?? 0));
        }
        foreach (array_merge($baseRows, $extraRows) as $k => $v) {
            if ($v === '') continue;
            $rowsHtml .= '<tr><td style="padding:8px 12px;border-bottom:1px solid #E5E7EB;color:#6B7280;font-size:13px;">' . $esc((string) $k) . '</td>'
                . '<td style="padding:8px 12px;border-bottom:1px solid #E5E7EB;color:#111827;font-weight:700;font-size:13px;text-align:right;">' . $esc((string) $v) . '</td></tr>';
            $rowsText .= "{$k}: {$v}\n";
        }
    }

    $itemsHtml = '';
    $itemsText = '';
    if (!empty($items)) {
        $itemsHtml .= '<div style="margin-top:16px;"><strong style="color:#0B1F3A;font-size:14px;">Order Items</strong><table style="width:100%;border-collapse:collapse;margin-top:8px;">';
        $itemsText .= "\nItems:\n";
        foreach ($items as $it) {
            $title = (string) ($it['product_name_snapshot'] ?? $it['product_name'] ?? 'Custom Cover');
            $model = trim((string) ($it['phone_brand_snapshot'] ?? '') . ' ' . (string) ($it['phone_model_snapshot'] ?? ''));
            $qty = (int) ($it['quantity'] ?? 1);
            $sub = format_inr_price((float) ($it['line_total'] ?? $it['subtotal'] ?? 0));
            $itemsHtml .= '<tr><td style="padding:8px 10px;border-bottom:1px solid #F3F4F6;font-size:13px;color:#111827;">'
                . '<strong>' . $esc($title) . '</strong>' . ($model !== '' ? ' <span style="color:#6B7280;">(' . $esc($model) . ')</span>' : '')
                . ' × ' . $qty . '</td><td style="padding:8px 10px;border-bottom:1px solid #F3F4F6;text-align:right;font-weight:600;font-size:13px;">' . $esc($sub) . '</td></tr>';
            $itemsText .= "- {$title}" . ($model !== '' ? " ({$model})" : '') . " x {$qty} = {$sub}\n";
        }
        $itemsHtml .= '</table></div>';
    }

    $addrText = '';
    $addrHtml = '';
    if (!empty($order['address_line1'])) {
        $addrParts = array_filter([
            (string) ($order['customer_name'] ?? ''),
            (string) ($order['address_line1'] ?? ''),
            (string) ($order['address_line2'] ?? ''),
            trim((string) ($order['city'] ?? '') . ', ' . (string) ($order['state'] ?? '') . ' - ' . (string) ($order['pincode'] ?? '')),
            !empty($order['phone']) ? 'Phone: ' . $order['phone'] : ''
        ]);
        $addrText = "\nDelivery Details:\n" . implode("\n", $addrParts) . "\n";
        $addrHtml = '<div style="margin-top:16px;padding:12px;background:#F5F7FA;border:1px solid #E5E7EB;border-radius:8px;font-size:13px;color:#111827;">'
            . '<strong style="color:#0B1F3A;">Delivery Details</strong><br>' . implode('<br>', array_map($esc, $addrParts)) . '</div>';
    }

    $html = '<!doctype html><html><body style="margin:0;padding:20px;background:#F5F7FA;font-family:Arial,Helvetica,sans-serif;color:#111827;">'
        . '<div style="max-width:600px;margin:0 auto;background:#FFFFFF;border:1px solid #E5E7EB;border-radius:12px;overflow:hidden;">'
        . '<div style="background:#0B1F3A;padding:18px 24px;color:#FFFFFF;">'
        . '<span style="font-size:20px;font-weight:800;letter-spacing:-0.02em;">PRINTCASY</span>'
        . '<span style="float:right;background:#0066CC;color:#FFFFFF;font-size:11px;font-weight:700;padding:4px 10px;border-radius:999px;">YOUR STYLE YOUR CASE</span>'
        . '</div>'
        . '<div style="padding:24px;">'
        . '<h1 style="margin:0 0 12px;font-size:20px;color:#0B1F3A;">' . $safeHeadline . '</h1>'
        . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">' . $safeIntro . '</p>'
        . ($rowsHtml !== '' ? '<table style="width:100%;border-collapse:collapse;border:1px solid #E5E7EB;border-radius:8px;">' . $rowsHtml . '</table>' : '')
        . $itemsHtml
        . $addrHtml
        . '</div>'
        . '<div style="background:#F9FAFB;padding:14px 24px;border-top:1px solid #E5E7EB;font-size:12px;color:#6B7280;text-align:center;">'
        . '&copy; ' . date('Y') . ' PRINTCASY • Need help? WhatsApp +91 99490 04937'
        . '</div></div></body></html>';

    $text = "PRINTCASY — {$headline}\n\n{$introText}\n\n{$rowsText}{$itemsText}{$addrText}\n© " . date('Y') . " PRINTCASY";

    return ['html' => $html, 'text' => $text];
}

/**
 * Dispatch customer & admin email notifications for an order lifecycle event.
 * Never throws; failures are logged to notification_logs & error_log.
 */
function notify_order_event(int $orderId, string $eventType, array $extra = []): void {
    try {
        if (!function_exists('is_feature_enabled') || !is_feature_enabled('notify_email_enabled', false)) {
            return;
        }

        $order = get_order_by_id($orderId);
        if (!$order) {
            return;
        }
        $items = get_order_items($orderId);
        $orderNo = (string) ($order['order_number'] ?? ('#' . $orderId));
        $custName = (string) ($order['customer_name'] ?? 'Customer');
        $custEmail = trim((string) ($order['email'] ?? ''));
        $mailer = new EmailService();

        $eventMap = [
            'order_placed'    => ['tpl' => 'order_placed', 'evt' => 'notify_evt_order_placed', 'subject' => "Order Confirmed: {$orderNo} — PRINTCASY", 'headline' => 'Order Received!'],
            'payment_success' => ['tpl' => 'payment_success', 'evt' => 'notify_evt_payment_success', 'subject' => "Payment Received for Order {$orderNo} — PRINTCASY", 'headline' => 'Payment Confirmed'],
            'advance_paid'    => ['tpl' => 'advance_paid', 'evt' => 'notify_evt_payment_success', 'subject' => "Advance Payment Confirmed for {$orderNo} — PRINTCASY", 'headline' => 'Advance Payment Confirmed'],
            'processing'      => ['tpl' => 'processing', 'evt' => 'notify_evt_processing', 'subject' => "Your Cover Order {$orderNo} is in Production — PRINTCASY", 'headline' => 'Order in Production'],
            'dispatched'      => ['tpl' => 'dispatched', 'evt' => 'notify_evt_dispatched', 'subject' => "Order {$orderNo} Shipped! — PRINTCASY", 'headline' => 'Order Shipped'],
            'delivered'       => ['tpl' => 'delivered', 'evt' => 'notify_evt_delivered', 'subject' => "Order {$orderNo} Delivered — PRINTCASY", 'headline' => 'Order Delivered'],
            'cancelled'       => ['tpl' => 'cancelled', 'evt' => 'notify_evt_cancelled', 'subject' => "Order {$orderNo} Cancelled — PRINTCASY", 'headline' => 'Order Cancelled'],
            'refunded'        => ['tpl' => 'refunded', 'evt' => 'notify_evt_refunded', 'subject' => "Refund Processed for Order {$orderNo} — PRINTCASY", 'headline' => 'Refund Processed'],
        ];

        if (!isset($eventMap[$eventType])) {
            return;
        }
        $cfg = $eventMap[$eventType];

        // Build template intro text
        $defaultMsg = "Hi {$custName}, update for your PRINTCASY order {$orderNo}: {$cfg['headline']}.";
        $tplRaw = function_exists('site_setting') ? site_setting('notify_tpl_' . $cfg['tpl'], $defaultMsg) : $defaultMsg;
        $intro = str_replace(
            ['{customer_name}', '{order_number}', '{total_amount}'],
            [$custName, $orderNo, format_inr_price((float) ($order['total_amount'] ?? 0))],
            $tplRaw
        );

        $extraRows = [];
        if (!empty($extra['transaction_id'])) {
            $extraRows['Transaction Ref'] = (string) $extra['transaction_id'];
        }
        if (!empty($order['courier_name'])) {
            $extraRows['Courier'] = (string) $order['courier_name'];
        }
        if (!empty($order['tracking_number'])) {
            $extraRows['Tracking Number'] = (string) $order['tracking_number'];
        }
        if (!empty($extra['refund_note'])) {
            $extraRows['Refund Details'] = (string) $extra['refund_note'];
        }

        // 1. Customer notification
        if ($custEmail !== '' && is_feature_enabled($cfg['evt'], true)) {
            $msg = build_printcasy_email($cfg['headline'], $intro, $order, $items, $extraRows);
            $mailer->send($custEmail, $cfg['subject'], $msg['html'], $msg['text'], "[order:{$orderId}:{$eventType}:cust]");
        }

        // 2. Admin notification for key events
        $adminEvents = ['order_placed', 'payment_success', 'advance_paid', 'cancelled', 'refunded'];
        $adminEmail = trim((string) (function_exists('site_setting') ? site_setting('admin_notify_email', env('ADMIN_NOTIFY_EMAIL', '')) : env('ADMIN_NOTIFY_EMAIL', '')));
        if ($adminEmail !== '' && in_array($eventType, $adminEvents, true) && is_feature_enabled('notify_evt_admin_alerts', true)) {
            $adminSubject = "[Admin Alert] {$cfg['headline']} — {$orderNo}";
            $adminIntro = "Store alert for order {$orderNo} ({$custName}, {$order['phone']}). Event: {$cfg['headline']}.";
            $adminMsg = build_printcasy_email("Admin Alert: {$cfg['headline']}", $adminIntro, $order, $items, $extraRows);
            $mailer->send($adminEmail, $adminSubject, $adminMsg['html'], $adminMsg['text'], "[order:{$orderId}:{$eventType}:admin]");
        }
    } catch (Throwable $e) {
        error_log("notify_order_event({$orderId}, {$eventType}) error: " . $e->getMessage());
    }
}
