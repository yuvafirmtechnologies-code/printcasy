<?php
/**
 * PRINTCASY - Policies & Legal Information Registry
 *
 * Centralizes policy metadata, default templates (with clearly marked
 * business placeholders where unconfirmed), database overrides via store_settings,
 * and shared responsive Blue & White page rendering.
 */

declare(strict_types=1);

/**
 * Return metadata for all 8 PRINTCASY policy pages.
 *
 * @return array<string, array{slug: string, setting_key: string, title: string, short_title: string, file: string, description: string}>
 */
function get_policy_definitions(): array {
    return [
        'terms' => [
            'slug'        => 'terms',
            'setting_key' => 'policy_terms',
            'title'       => 'Terms & Conditions',
            'short_title' => 'Terms & Conditions',
            'file'        => 'terms-and-conditions.php',
            'description' => 'Terms and conditions governing website usage, custom cover orders, payments, and customer responsibilities on PRINTCASY.',
        ],
        'privacy' => [
            'slug'        => 'privacy',
            'setting_key' => 'policy_privacy',
            'title'       => 'Privacy Policy',
            'short_title' => 'Privacy Policy',
            'file'        => 'privacy-policy.php',
            'description' => 'How PRINTCASY collects, uses, stores, and protects customer account, order, and uploaded photo data.',
        ],
        'shipping' => [
            'slug'        => 'shipping',
            'setting_key' => 'policy_shipping',
            'title'       => 'Shipping & Delivery Policy',
            'short_title' => 'Shipping & Delivery',
            'file'        => 'shipping-policy.php',
            'description' => 'Order processing, dispatch, courier tracking, delivery delays, and shipping charges on PRINTCASY.',
        ],
        'refund' => [
            'slug'        => 'refund',
            'setting_key' => 'policy_refund',
            'title'       => 'Cancellation & Refund Policy',
            'short_title' => 'Cancellation & Refund',
            'file'        => 'cancellation-refund-policy.php',
            'description' => 'Order cancellation rules, customization restrictions, refund eligibility, and payment failure handling.',
        ],
        'return' => [
            'slug'        => 'return',
            'setting_key' => 'policy_return',
            'title'       => 'Return & Replacement Policy',
            'short_title' => 'Return & Replacement',
            'file'        => 'return-replacement-policy.php',
            'description' => 'Damaged, defective, or incorrect product reporting, proof requirements, and replacement procedures.',
        ],
        'artwork' => [
            'slug'        => 'artwork',
            'setting_key' => 'policy_artwork',
            'title'       => 'Custom Photo & Artwork Policy',
            'short_title' => 'Custom Photo & Artwork',
            'file'        => 'custom-photo-artwork-policy.php',
            'description' => 'Content ownership, prohibited material, moderation rights, and photo storage practices for custom phone covers.',
        ],
        'payment' => [
            'slug'        => 'payment',
            'setting_key' => 'policy_payment',
            'title'       => 'Payment Policy',
            'short_title' => 'Payment Policy',
            'file'        => 'payment-policy.php',
            'description' => 'Supported online payment methods, Razorpay checkout processing, failed/duplicate payment handling, and refunds.',
        ],
        'contact' => [
            'slug'        => 'contact',
            'setting_key' => 'policy_contact',
            'title'       => 'Contact & Customer Support Policy',
            'short_title' => 'Contact & Support',
            'file'        => 'contact-support-policy.php',
            'description' => 'PRINTCASY customer support channels, order query guidelines, and issue reporting.',
        ],
    ];
}

/**
 * Build default plain-text policy template using verified store configuration
 * and explicit [PLACEHOLDER: ...] markers for unconfirmed business details.
 */
function get_default_policy_content(string $slug): string {
    $storeName = function_exists('get_store_setting') ? get_store_setting('store_name', 'PRINTCASY') : 'PRINTCASY';
    if (stripos($storeName, 'CoverCraft') !== false) {
        $storeName = 'PRINTCASY';
    }
    $supportPhone = function_exists('get_store_setting') ? get_store_setting('contact_phone', '9949004937') : '9949004937';
    $supportEmail = function_exists('get_store_setting') ? get_store_setting('contact_email', '[PLACEHOLDER: Support Email]') : '[PLACEHOLDER: Support Email]';
    $storeAddress = function_exists('get_store_setting') ? get_store_setting('store_address', '[PLACEHOLDER: Registered Business Address]') : '[PLACEHOLDER: Registered Business Address]';
    $shipCharge = function_exists('get_store_setting') ? get_store_setting('shipping_charge', (string) (defined('SHIPPING_FLAT_CHARGE') ? SHIPPING_FLAT_CHARGE : '49.00')) : '49.00';
    $freeThresh = function_exists('get_store_setting') ? get_store_setting('shipping_free_threshold', (string) (defined('SHIPPING_FREE_THRESHOLD') ? SHIPPING_FREE_THRESHOLD : '499.00')) : '499.00';

    switch ($slug) {
        case 'terms':
            return <<<TEXT
1. Website Usage Rules
Welcome to {$storeName}. By accessing or placing an order on this website, you agree to use the platform lawfully, provide accurate contact and delivery information, and refrain from attempting to disrupt site security or misuse customization tools.

2. Business & Operator Details
Store Name: {$storeName}
Legal Entity Name: [PLACEHOLDER: Legal Business / Proprietor Name]
Registered Address: {$storeAddress}
GSTIN (if applicable): [PLACEHOLDER: GSTIN or N/A]

3. Order Placement & Confirmation
An order is considered placed once you complete checkout and receive payment confirmation. You are responsible for verifying your selected phone brand, exact phone model, cover style, and uploaded image before submitting payment.

4. Product Details, Pricing & Availability
All prices are listed in Indian Rupees (INR). Product availability and model-wise cover compatibility depend on current stock and configured device support. {$storeName} reserves the right to update pricing, discontinue styles, or correct obvious pricing errors prior to dispatch.

5. Customer Responsibilities
You must verify that your smartphone model matches the model selected at checkout and that any uploaded photo or artwork complies with our Custom Photo & Artwork Policy.

6. Payment Terms
Orders are processed through online payment via Razorpay. Full payment is required at checkout before an order moves to print production.

7. Order Modification & Cancellation
Because custom phone covers are made to order using your uploaded photo and selected device model, modifications or cancellations are subject to our Cancellation & Refund Policy.

8. Limitation of Liability
To the extent permitted by applicable law, {$storeName} is not liable for indirect or consequential losses arising from customer-supplied low-resolution images, incorrect phone model selection, or courier delays beyond our reasonable control.

9. Dispute Resolution & Applicable Law
These Terms & Conditions are governed by the laws of India. Any disputes shall be subject to the jurisdiction of courts in [PLACEHOLDER: City, State, India].
TEXT;

        case 'privacy':
            return <<<TEXT
1. Information We Collect
When you browse, register, customize a cover, or place an order on {$storeName}, we collect:
- Contact details: Full name, phone number, and email address.
- Delivery details: Shipping address (house/building, street, landmark, city, state, PIN code).
- Order & device details: Selected phone brand, phone model, cover type, and order history.
- Customization data: Photos or artwork uploaded for custom phone cover printing.

2. Purpose of Data Collection
We use this information solely to process and print your custom phone cover, arrange delivery, send order updates, provide customer support, and prevent fraud.

3. Uploaded Photos & Customization Data
Uploaded photos (JPG, PNG, or WEBP up to 10 MB) are stored securely on our server and linked to your cart item or order for print fulfillment. Photos are not shared publicly or sold to third parties.

4. Payment Gateway Processing
Online payments are processed securely by Razorpay. {$storeName} does not store your full card number, CVV, UPI PIN, or net-banking credentials on our servers.

5. Data Storage, Protection & Retention
We use HTTPS/SSL encryption where configured, prepared database queries, and restricted upload storage directories. Order records and uploaded print files are retained for [PLACEHOLDER: Retention Period, e.g. X days/months] for fulfillment, accounting, and dispute resolution.

6. Data Deletion & Customer Rights
You may request access to, correction of, or deletion of your personal account details or uploaded customization files (where not required for active order fulfillment or legal record-keeping) by contacting us via our Contact & Customer Support Policy.

7. Privacy Contact
Email: {$supportEmail}
WhatsApp / Phone: {$supportPhone}
TEXT;

        case 'shipping':
            return <<<TEXT
1. Order Processing Time
Custom phone covers are printed to order after payment confirmation.
Current processing & print turnaround: [PLACEHOLDER: Confirm exact business days, e.g. 1–2 / 2–4 business days].

2. Dispatch & Estimated Delivery
Once printed and quality-checked, orders are handed over to our courier partners.
Estimated delivery timeline after dispatch: [PLACEHOLDER: Confirm metro & non-metro delivery days].

3. Courier & Tracking Information
After dispatch, tracking details (courier name and tracking number) are updated on your order and can be viewed on the Track Order page using your order number.

4. Delivery Delays
Delivery timelines are estimates and may be affected by weather, regional holidays, remote PIN codes, or courier operational delays.

5. Incorrect Address & Failed Delivery
Customers are responsible for providing a complete, accurate delivery address and reachable phone number. If a shipment is returned due to an incorrect address or repeated failed delivery attempts, re-shipping charges may apply as confirmed by support.

6. Shipping Charges
Current configured store shipping policy:
- Flat shipping charge: INR {$shipCharge} for orders below INR {$freeThresh}.
- Free shipping: Orders of INR {$freeThresh} or above.
(Exact shipping charges are always displayed clearly at checkout before payment.)
TEXT;

        case 'refund':
            return <<<TEXT
1. Order Cancellation Conditions
If you wish to cancel an order, please contact customer support immediately with your order number.
Cancellation window before print production begins: [PLACEHOLDER: Confirm exact window, e.g. within X hours of placing order / before status changes to Processing or Printed].

2. Restrictions After Customization / Production Begins
Because personalized phone covers are custom-printed specifically for your phone model and uploaded photo, orders cannot be cancelled once print production has started or the order has been dispatched.

3. Refund Eligibility
Refunds are eligible when:
- An order is cancelled within the permitted pre-production window.
- An order cannot be fulfilled due to stock or technical unavailability.
- A verified damaged, defective, or incorrect item qualifies under our Return & Replacement Policy and a replacement is unavailable.

4. Refund Processing Timeline
Approved refunds are initiated to your original payment method via Razorpay.
Expected refund credit timeline: [PLACEHOLDER: Confirm timeline, e.g. 5–7 business days depending on bank/UPI provider].

5. Payment Failure & Duplicate Payments
If your payment fails or remains pending, no order is confirmed for printing. If an amount is debited for a failed or duplicate transaction, it is either automatically reversed by Razorpay/your bank or refunded after verification—please contact support with your payment reference ID.
TEXT;

        case 'return':
            return <<<TEXT
1. Damaged, Defective, or Incorrect Products
If you receive a phone cover that is physically damaged in transit, has a manufacturing/printing defect, or does not match the cover style/phone model you ordered, we will arrange a replacement or eligible resolution.

2. Reporting Deadline
Please report any transit damage, defect, or wrong item within [PLACEHOLDER: Confirm reporting window, e.g. 48 hours / 7 days] of delivery.

3. Required Proof
To process a claim quickly, please share:
- Your Order Number
- Clear photos and/or an unboxing video showing the outer package, shipping label, and the product issue.

4. Replacement or Refund Procedure
Once our support team verifies the submitted proof, we will confirm approval and arrange a replacement dispatch or refund as applicable. [PLACEHOLDER: Confirm whether reverse pickup is arranged or photo proof suffices].

5. Conditions Where Returns Are Not Accepted
- Incorrect phone model or cover style selected by the customer during checkout.
- Low print clarity caused by a low-resolution, blurry, or poorly cropped customer-uploaded photo.
- Normal wear and tear or accidental damage after delivery.
- Requests raised after the reporting deadline without valid proof.
TEXT;

        case 'artwork':
            return <<<TEXT
1. Ownership & Permission
You may only upload photos, images, or artwork that you own or have explicit legal permission to reproduce on a custom phone cover.

2. Prohibited Content
You must not upload any content that is:
- Illegal, defamatory, obscene, hateful, harassing, or abusive.
- Infringing on any third party's copyright, trademark, publicity, or privacy rights.
- Depicting unauthorized commercial logos, celebrity/brand assets without permission, or harmful material.

3. Right to Reject Orders
{$storeName} reserves the right to review, reject, or cancel any order containing inappropriate, unlawful, or unauthorized artwork, in which case eligible payment refunds will be processed.

4. Customer Responsibility
You bear full responsibility for the legality, accuracy, and visual quality (resolution, framing, brightness) of the photo you submit.

5. Photo Storage, Usage & Deletion
Uploaded files (JPG, PNG, or WEBP, max 10 MB) are used strictly to preview and print your ordered phone cover. Unused cart uploads are removed when you delete items from your cart, and order files are retained only as needed for fulfillment and support.

6. Custom Order Return Conditions
Because custom covers are made specifically from your submitted artwork, returns for change of mind are generally not accepted, subject to applicable consumer protection laws.
TEXT;

        case 'payment':
            return <<<TEXT
1. Supported Payment Methods
{$storeName} accepts online payments processed through Razorpay Standard Checkout, including UPI, Debit Cards, Credit Cards, Net Banking, and supported wallets as enabled on the Razorpay checkout modal.
[PLACEHOLDER: Confirm if Cash on Delivery (COD) is offered or strictly Prepaid Online Only — currently website checkout is Online Payment via Razorpay only].

2. Payment Processing & Security
All online transactions are handled over encrypted HTTPS connections via Razorpay with server-side HMAC-SHA256 signature verification.

3. Order Confirmation
Your order is confirmed for processing only after Razorpay confirms successful payment capture and our server verifies the payment signature.

4. Failed, Pending & Duplicate Payments
- Failed or cancelled payments do not enter print production; you can retry payment from the order/checkout flow.
- If a duplicate payment occurs or money is deducted on a failed transaction, please share your Razorpay Payment ID and Order Number with customer support for prompt reconciliation.

5. Refunds on Eligible Orders
All eligible refunds are processed back to the original payment source through Razorpay.
TEXT;

        case 'contact':
            return <<<TEXT
1. Customer Support Channels
For order queries, customization help, cancellations, or issue reporting, reach {$storeName} at:
- WhatsApp: +91 9949004937 (https://wa.me/919949004937)
- Instagram: @nandumobiles1 (https://instagram.com/nandumobiles1)
- Support Email: {$supportEmail}
- Business Address: {$storeAddress}

2. Order-Related Queries
When contacting us about an existing order, please include your Order Number (e.g., PC-...), registered phone number, and a brief description of your request.

3. Complaints & Issue Reporting
For damaged, defective, or wrong items, attach clear photos/video along with your Order Number so our team can review and resolve the issue quickly.

4. Support Hours & Response Time
Support Hours: [PLACEHOLDER: Confirm working days and hours, e.g. Mon–Sat, 10:00 AM – 7:00 PM IST]
Expected Response Time: [PLACEHOLDER: Confirm expected response SLA, e.g. within 24 business hours]
TEXT;
    }

    return '';
}

/**
 * Retrieve active policy content (custom DB override from store_settings, or default template).
 */
function get_policy_content(string $slug): string {
    $defs = get_policy_definitions();
    if (!isset($defs[$slug])) {
        return '';
    }
    $key = $defs[$slug]['setting_key'];
    $custom = function_exists('get_store_setting') ? trim((string) get_store_setting($key, '')) : '';
    return $custom !== '' ? $custom : get_default_policy_content($slug);
}

/**
 * Format plain-text policy content safely into structured HTML paragraphs and section headings.
 */
function format_policy_html(string $rawText): string {
    $rawText = str_replace(["\r\n", "\r"], "\n", trim($rawText));
    if ($rawText === '') {
        return '';
    }
    $blocks = preg_split("/\n{2,}/", $rawText);
    $html = '';
    foreach ($blocks as $block) {
        $lines = explode("\n", trim($block));
        $firstLine = trim($lines[0]);
        // Detect numbered section headings like "1. Website Usage Rules"
        if (preg_match('/^\d+\.\s+.+$/', $firstLine) && mb_strlen($firstLine) <= 90) {
            $html .= '<h2 class="policy-section-heading">' . e($firstLine) . '</h2>';
            array_shift($lines);
        }
        if (!empty($lines)) {
            $isList = true;
            foreach ($lines as $ln) {
                if (!str_starts_with(trim($ln), '- ')) {
                    $isList = false;
                    break;
                }
            }
            if ($isList) {
                $html .= '<ul class="policy-list">';
                foreach ($lines as $ln) {
                    $html .= '<li>' . e(substr(trim($ln), 2)) . '</li>';
                }
                $html .= '</ul>';
            } else {
                $escapedLines = array_map(fn($l) => e(trim($l)), $lines);
                $html .= '<p class="policy-paragraph">' . implode('<br>', $escapedLines) . '</p>';
            }
        }
    }
    return $html;
}

/**
 * Render a standalone policy page using the shared PRINTCASY header and footer.
 */
function render_policy_page(string $slug): void {
    $defs = get_policy_definitions();
    if (!isset($defs[$slug])) {
        http_response_code(404);
        echo 'Policy not found.';
        exit;
    }

    $policy = $defs[$slug];
    $content = get_policy_content($slug);
    $pageTitle = $policy['title'] . ' | PRINTCASY';
    $pageDescription = $policy['description'];

    include ROOT_PATH . '/includes/header.php';
    ?>
    <main class="site-main policy-page-main">
      <div class="site-container">
        <nav class="breadcrumb-nav" aria-label="Breadcrumb">
          <ol class="breadcrumb-list">
            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
            <li class="breadcrumb-separator">/</li>
            <li class="breadcrumb-item active" aria-current="page"><?= e($policy['title']) ?></li>
          </ol>
        </nav>

        <div class="policy-layout">
          <article class="policy-card">
            <header class="policy-card-header">
              <span class="policy-kicker">PRINTCASY • Policies &amp; Information</span>
              <h1 class="policy-title"><?= e($policy['title']) ?></h1>
              <p class="policy-meta">Last updated: <?= date('F Y') ?></p>
            </header>

            <div class="policy-body">
              <?= format_policy_html($content) ?>
            </div>
          </article>

          <aside class="policy-sidebar" aria-label="All Policies">
            <div class="policy-sidebar-card">
              <h2 class="policy-sidebar-title">Policies &amp; Information</h2>
              <nav class="policy-sidebar-nav">
                <?php foreach ($defs as $pSlug => $pInfo): ?>
                  <a href="<?= e($pInfo['file']) ?>" class="policy-sidebar-link <?= $pSlug === $slug ? 'active' : '' ?>">
                    <?= e($pInfo['title']) ?>
                  </a>
                <?php endforeach; ?>
              </nav>
            </div>
          </aside>
        </div>
      </div>
    </main>
    <?php
    include ROOT_PATH . '/includes/footer.php';
}
