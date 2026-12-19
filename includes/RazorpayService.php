<?php
/**
 * CoverCraft - Razorpay Payment Service
 * Zero-dependency cURL implementation for Razorpay API v1
 *
 * Handles order creation, payment fetching, signature verification,
 * and webhook signature authentication using HMAC-SHA256 with timing-safe hash_equals.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

class RazorpayService {
    private const API_BASE_URL = 'https://api.razorpay.com/v1';

    private string $keyId;
    private string $keySecret;
    private string $webhookSecret;
    private int $timeout;

    /**
     * @param string|null $keyId Optional explicit Key ID (defaults to RAZORPAY_KEY_ID constant)
     * @param string|null $keySecret Optional explicit Key Secret (defaults to RAZORPAY_KEY_SECRET constant)
     * @param string|null $webhookSecret Optional explicit Webhook Secret (defaults to RAZORPAY_WEBHOOK_SECRET constant)
     * @param int $timeout cURL request timeout in seconds
     */
    public function __construct(
        ?string $keyId = null,
        ?string $keySecret = null,
        ?string $webhookSecret = null,
        int $timeout = 20
    ) {
        $this->keyId = $keyId ?? (defined('RAZORPAY_KEY_ID') ? RAZORPAY_KEY_ID : '');
        $this->keySecret = $keySecret ?? (defined('RAZORPAY_KEY_SECRET') ? RAZORPAY_KEY_SECRET : '');
        $this->webhookSecret = $webhookSecret ?? (defined('RAZORPAY_WEBHOOK_SECRET') ? RAZORPAY_WEBHOOK_SECRET : '');
        $this->timeout = $timeout;
    }

    /**
     * Check whether Razorpay credentials are fully configured.
     *
     * @return bool
     */
    public function isConfigured(): bool {
        return $this->keyId !== '' && $this->keySecret !== '';
    }

    /**
     * Return safe diagnostic configuration status without exposing any secret values.
     *
     * @return array<string, mixed>
     */
    public function getDiagnosticStatus(): array {
        $keyPrefix = '';
        if ($this->keyId !== '') {
            $keyPrefix = str_starts_with($this->keyId, 'rzp_test_') ? 'rzp_test_' : (str_starts_with($this->keyId, 'rzp_live_') ? 'rzp_live_' : 'custom_prefix');
        }
        return [
            'env_file_loaded'    => defined('ENV_FILE_LOADED') ? ENV_FILE_LOADED : false,
            'key_id_present'     => $this->keyId !== '',
            'key_id_prefix'      => $keyPrefix,
            'key_secret_present' => $this->keySecret !== '',
            'webhook_present'    => $this->webhookSecret !== '',
            'mode'               => defined('RAZORPAY_MODE') ? RAZORPAY_MODE : 'unknown',
            'curl_loaded'        => extension_loaded('curl'),
        ];
    }

    /**
     * Get the public Key ID (safe for frontend Razorpay checkout modal).
     *
     * @return string
     */
    public function getKeyId(): string {
        return $this->keyId;
    }

    /**
     * Create a Razorpay Order.
     *
     * @param int $amountInPaise Amount in smallest currency unit (e.g. ₹499.00 -> 49900 paise)
     * @param string $receipt Internal receipt identifier (e.g. "rcpt_order_123")
     * @param array $notes Optional key-value metadata for the order
     * @param string $currency Currency code, default 'INR'
     * @return array Decoded Razorpay Order response
     * @throws RuntimeException On missing credentials, network failure, or API error
     */
    public function createOrder(
        int $amountInPaise,
        string $receipt,
        array $notes = [],
        string $currency = 'INR'
    ): array {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Razorpay credentials are not configured.');
        }

        if ($amountInPaise <= 0) {
            throw new InvalidArgumentException('Order amount in paise must be greater than zero.');
        }

        $payload = [
            'amount'   => $amountInPaise,
            'currency' => strtoupper($currency),
            'receipt'  => substr($receipt, 0, 40), // Razorpay receipt max 40 chars
            'payment_capture' => 1 // Auto-capture payment when authorized
        ];

        if (!empty($notes)) {
            $cleanNotes = [];
            foreach ($notes as $k => $v) {
                $cleanNotes[(string) $k] = mb_substr((string) $v, 0, 255);
            }
            $payload['notes'] = $cleanNotes;
        }

        return $this->apiRequest('POST', '/orders', $payload);
    }

    /**
     * Fetch order details by Razorpay Order ID.
     *
     * @param string $razorpayOrderId E.g. "order_EKwxwAgItmmXdp"
     * @return array
     * @throws RuntimeException
     */
    public function fetchOrder(string $razorpayOrderId): array {
        $razorpayOrderId = trim($razorpayOrderId);
        if ($razorpayOrderId === '') {
            throw new InvalidArgumentException('Order ID is required.');
        }
        return $this->apiRequest('GET', '/orders/' . urlencode($razorpayOrderId));
    }

    /**
     * In-memory mock payments store for development test suite.
     * @var array<string, array>
     */
    private static array $mockPayments = [];

    /**
     * Register a mock payment entity for automated testing in development mode.
     *
     * @param string $paymentId
     * @param array $paymentData
     */
    public static function registerMockPayment(string $paymentId, array $paymentData): void {
        if (defined('APP_ENV') && APP_ENV === 'development') {
            self::$mockPayments[$paymentId] = $paymentData;
            $mockDir = STORAGE_PATH . DIRECTORY_SEPARATOR . 'test_mocks';
            if (!is_dir($mockDir)) {
                @mkdir($mockDir, 0755, true);
            }
            file_put_contents($mockDir . DIRECTORY_SEPARATOR . $paymentId . '.json', json_encode($paymentData, JSON_PRETTY_PRINT));
        }
    }

    /**
     * Clear mock payments from memory and storage.
     */
    public static function clearMockPayments(): void {
        self::$mockPayments = [];
        $mockDir = STORAGE_PATH . DIRECTORY_SEPARATOR . 'test_mocks';
        if (is_dir($mockDir)) {
            $files = glob($mockDir . DIRECTORY_SEPARATOR . '*.json');
            if (is_array($files)) {
                foreach ($files as $f) {
                    @unlink($f);
                }
            }
        }
    }

    /**
     * Fetch payment details by Razorpay Payment ID.
     *
     * @param string $razorpayPaymentId E.g. "pay_29QQoUBi66xm2f"
     * @return array
     * @throws RuntimeException
     */
    public function fetchPayment(string $razorpayPaymentId): array {
        $razorpayPaymentId = trim($razorpayPaymentId);
        if ($razorpayPaymentId === '') {
            throw new InvalidArgumentException('Payment ID is required.');
        }

        // In development mode, check registered mock payments for headless test automation
        if (defined('APP_ENV') && APP_ENV === 'development') {
            if (isset(self::$mockPayments[$razorpayPaymentId])) {
                return self::$mockPayments[$razorpayPaymentId];
            }
            $mockFile = STORAGE_PATH . DIRECTORY_SEPARATOR . 'test_mocks' . DIRECTORY_SEPARATOR . $razorpayPaymentId . '.json';
            if (file_exists($mockFile)) {
                $decoded = json_decode((string) file_get_contents($mockFile), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return $this->apiRequest('GET', '/payments/' . urlencode($razorpayPaymentId));
    }

    /**
     * Verify payment signature returned by the frontend Razorpay Checkout modal.
     * Formula: HMAC_SHA256(razorpay_order_id + "|" + razorpay_payment_id, secret)
     * Timing-safe verification using hash_equals().
     *
     * @param string $razorpayOrderId
     * @param string $razorpayPaymentId
     * @param string $razorpaySignature
     * @return bool True if valid, false otherwise
     */
    public function verifyPaymentSignature(
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $razorpaySignature
    ): bool {
        if (empty($razorpayOrderId) || empty($razorpayPaymentId) || empty($razorpaySignature) || empty($this->keySecret)) {
            return false;
        }

        $expectedPayload = $razorpayOrderId . '|' . $razorpayPaymentId;
        $expectedSignature = hash_hmac('sha256', $expectedPayload, $this->keySecret);

        return hash_equals($expectedSignature, $razorpaySignature);
    }

    /**
     * Verify webhook signature from Razorpay.
     * Header: X-Razorpay-Signature
     * Formula: HMAC_SHA256(rawRequestBody, webhookSecret)
     * Timing-safe verification using hash_equals().
     *
     * @param string $rawPayload
     * @param string $signatureHeader
     * @param string|null $overrideSecret
     * @return bool
     */
    public function verifyWebhookSignature(
        string $rawPayload,
        string $signatureHeader,
        ?string $overrideSecret = null
    ): bool {
        $secret = $overrideSecret ?? $this->webhookSecret;
        if (empty($secret) || empty($signatureHeader) || empty($rawPayload)) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $rawPayload, $secret);
        return hash_equals($expectedSignature, $signatureHeader);
    }

    /**
     * Send authenticated cURL request to Razorpay API.
     *
     * @param string $method 'GET' or 'POST'
     * @param string $endpoint E.g. '/orders'
     * @param array|null $payload
     * @return array Decoded JSON response
     * @throws RuntimeException
     */
    private function apiRequest(string $method, string $endpoint, ?array $payload = null): array {
        $url = self::API_BASE_URL . $endpoint;

        $ch = curl_init();
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        $headers = [
            'Accept: application/json',
            'User-Agent: CoverCraft-Ecom/1.0 (PHP ' . PHP_VERSION . ')'
        ];

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_USERPWD, $this->keyId . ':' . $this->keySecret);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        // Auto-detect CA certificate bundle if not configured in php.ini (common in XAMPP on Windows)
        $caBundle = ini_get('curl.cainfo');
        if (empty($caBundle) || !file_exists($caBundle)) {
            $knownCaPaths = [
                'C:/xampp/perl/vendor/lib/Mozilla/CA/cacert.pem',
                'C:/xampp/phpMyAdmin/vendor/composer/ca-bundle/res/cacert.pem',
                'C:/xampp/php/extras/ssl/cacert.pem'
            ];
            foreach ($knownCaPaths as $caPath) {
                if (file_exists($caPath)) {
                    $caBundle = $caPath;
                    break;
                }
            }
        }
        if (!empty($caBundle) && file_exists($caBundle)) {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        } elseif (defined('APP_ENV') && APP_ENV === 'development') {
            // Development fallback if local Windows machine has no CA bundle configured
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        }

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $jsonData = json_encode($payload, JSON_UNESCAPED_SLASHES);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
            $headers[] = 'Content-Type: application/json';
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        } else {
            unset($ch);
        }

        if ($responseBody === false) {
            throw new RuntimeException("Razorpay cURL network failure: {$curlError}");
        }

        $decoded = json_decode((string) $responseBody, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Invalid JSON response from Razorpay (HTTP {$httpCode}): " . substr((string) $responseBody, 0, 200));
        }

        if ($httpCode >= 400) {
            $errorMessage = $decoded['error']['description'] ?? ($decoded['error']['code'] ?? "HTTP error {$httpCode}");
            throw new RuntimeException("Razorpay API Error ({$httpCode}): {$errorMessage}");
        }

        return $decoded;
    }
}
