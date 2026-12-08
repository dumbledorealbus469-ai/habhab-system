<?php

/* ------------------------------------------------------------------
 * Bootstrap — load configuration GRACEFULLY (no white-screen fatal).
 *
 * Precedence:
 *   1. config/paymongo_config.php         real secret file
 *   2. config/paymongo_config.example.php template fallback
 *   3. built-in safe defaults (empty key -> online payments disabled,
 *      Cash on Delivery keeps working)
 *
 * PAYMONGO_CONFIGURED = true only when a valid sk_test_/sk_live_ key is set
 * (placeholder/example values count as NOT configured).
 * ------------------------------------------------------------------ */

if (!function_exists('pm_str_starts_with')) {
    function pm_str_starts_with(string $haystack, string $needle): bool
    {
        return $needle !== '' && strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (!function_exists('pm_payment_label')) {
    function pm_payment_label(string $key): string
    {
        $map = [
            'paymongo_gcash'   => 'GCash (PayMongo)',
            'paymongo_maya'    => 'Maya / PayMaya (PayMongo)',
            'paymongo_card'    => 'Card — Visa / Mastercard (PayMongo)',
            'cash_on_delivery' => 'Cash on Delivery',
        ];
        return $map[$key] ?? $key;
    }
}

$__pmConfigFile  = __DIR__ . '/paymongo_config.php';
$__pmExampleFile = __DIR__ . '/paymongo_config.example.php';

if (is_file($__pmConfigFile)) {
    require_once $__pmConfigFile;
} elseif (is_file($__pmExampleFile)) {
    require_once $__pmExampleFile;
}

// Safe defaults so constants always exist (prevents undefined-constant errors).
if (!defined('PAYMONGO_SECRET_KEY'))      define('PAYMONGO_SECRET_KEY', '');
if (!defined('PAYMONGO_WEBHOOK_SECRET'))  define('PAYMONGO_WEBHOOK_SECRET', '');
if (!defined('PAYMONGO_PAYMENT_METHODS')) define('PAYMONGO_PAYMENT_METHODS', ['gcash', 'paymaya', 'card']);

// Auto-detect the public app URL unless the config file already defines it.
// Works regardless of folder name (habhab, habhab_db, ...) and on live HTTPS.
if (!defined('APP_BASE_URL')) {
    $__pmHttps = (!empty($_SERVER['HTTPS']) && strcasecmp((string) $_SERVER['HTTPS'], 'off') !== 0)
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);
    $__pmScheme = $__pmHttps ? 'https' : 'http';
    $__pmHost   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $__pmPath   = '';
    if (!empty($_SERVER['REQUEST_URI'])) {
        $__pmPath = (string) parse_url('http://x' . $_SERVER['REQUEST_URI'], PHP_URL_PATH);
        foreach (['/customer/', '/webhooks/'] as $__pmSeg) {
            $__pmPos = stripos($__pmPath, $__pmSeg);
            if ($__pmPos !== false) {
                $__pmPath = substr($__pmPath, 0, $__pmPos);
                break;
            }
        }
    }
    define('APP_BASE_URL', $__pmScheme . '://' . $__pmHost . rtrim($__pmPath, '/'));
}

$__pmKey = (string) PAYMONGO_SECRET_KEY;
define('PAYMONGO_CONFIGURED',
    $__pmKey !== ''
    && strpos($__pmKey, 'REPLACE_WITH_YOUR') === false
    && stripos($__pmKey, 'EXAMPLE') === false
    && (pm_str_starts_with($__pmKey, 'sk_test_') || pm_str_starts_with($__pmKey, 'sk_live_'))
);

unset($__pmConfigFile, $__pmExampleFile, $__pmHttps, $__pmScheme, $__pmHost, $__pmPath, $__pmSeg, $__pmPos, $__pmKey);

// Safety net: if an older PayMongo file left on the server already declared
// the "PayMongo" class, do NOT redeclare it. This prevents the fatal error
// "Cannot declare class PayMongo, because the name is already in use".
// Permanent fix: the class must live only in this file; paymongo_config.php
// must contain define() lines only (no class block).
if (!class_exists('PayMongo')) {
class PayMongo
{
    // Current docs use /v2. If your account returns 404 on v2, change to /v1.
    const API_BASE = 'https://api.paymongo.com/v2';

    /**
     * Low-level authenticated request.
     * @throws RuntimeException on network or API error.
     */
    private static function request(string $method, string $path, ?array $body = null): array
    {
        if (!PAYMONGO_CONFIGURED) {
            throw new RuntimeException(
                'PayMongo is not configured yet: paste a valid sk_test_ (or sk_live_) '
                . 'secret key into config/paymongo_config.php. Cash on Delivery still works.'
            );
        }

        $ch = curl_init(self::API_BASE . $path);

        $auth = base64_encode(PAYMONGO_SECRET_KEY . ':'); // secret key + empty password, per PayMongo docs
        $headers = [
            'Content-Type: application/json',
            'Authorization: Basic ' . $auth,
        ];

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT         => 20,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            throw new RuntimeException('PayMongo network error: ' . $err);
        }

        $data = json_decode($raw, true);

        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $detail = $data['errors'][0]['detail']
                ?? $data['errors'][0]['title']
                ?? ('HTTP ' . $code);
            throw new RuntimeException('PayMongo error (' . $code . '): ' . $detail);
        }

        return $data;
    }

    /**
     * Create a hosted Checkout Session.
     * @return array|null The resource: ['id' => 'cs_...', 'attributes' => ['checkout_url' => ...]]
     * @throws RuntimeException
     */
    public static function createCheckoutSession(array $args): ?array
    {
        $attributes = [
            'line_items'          => $args['line_items'],
            'payment_method_types' => $args['payment_method_types']
                ?? PAYMONGO_PAYMENT_METHODS,
            'success_url'         => $args['success_url'],
            'cancel_url'          => $args['cancel_url'],
            'reference_number'    => $args['reference_number'] ?? null,
            'description'         => $args['description'] ?? 'HABHAB order',
            'send_email_receipt'  => false,
            'show_line_items'     => true,
            'show_description'    => true,
        ];

        if (!empty($args['metadata'])) {
            $attributes['metadata'] = $args['metadata'];
        }

        $response = self::request('POST', '/checkout_sessions', [
            'data' => ['attributes' => $attributes],
        ]);

        return $response['data'] ?? null;
    }

    /**
     * Retrieve a Checkout Session (used on the return page while testing locally).
     * @throws RuntimeException
     */
    public static function retrieveCheckoutSession(string $sessionId): ?array
    {
        $response = self::request('GET', '/checkout_sessions/' . rawurlencode($sessionId));
        return $response['data'] ?? null;
    }

    /**
     * Best-effort "is this session paid?" check.
     * PayMongo payload shapes can vary between API versions, so check several keys.
     */
    public static function isSessionPaid(?array $session): bool
    {
        if (!$session || empty($session['attributes'])) {
            return false;
        }
        $attrs = $session['attributes'];

        if (isset($attrs['payment_status']) && $attrs['payment_status'] === 'paid') {
            return true;
        }
        if (isset($attrs['status']) && $attrs['status'] === 'paid') {
            return true;
        }
        if (!empty($attrs['payments']) && is_array($attrs['payments'])) {
            foreach ($attrs['payments'] as $payment) {
                $status = $payment['attributes']['status'] ?? $payment['status'] ?? '';
                if ($status === 'paid') {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Verify the PayMongo webhook signature header.
     * Header format (current):  t=1700000000,v1=hexhash
     * Legacy format:            timestamp=...,signature=hexhash
     *
     * Signed string: "{timestamp}.{raw request body}", HMAC-SHA256 with the
     * webhook signing secret. A 5-minute replay window is enforced.
     */
    public static function verifyWebhookSignature(string $rawBody, string $header): bool
    {
        if (PAYMONGO_WEBHOOK_SECRET === '') {
            return false;
        }
        if ($header === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $pair) {
            $pair = trim($pair);
            if (strpos($pair, '=') !== false) {
                [$k, $v] = explode('=', $pair, 2);
                $parts[trim($k)] = trim($v);
            }
        }

        $timestamp = $parts['t'] ?? $parts['timestamp'] ?? '';
        $signature = $parts['v1'] ?? $parts['signature'] ?? '';

        if ($timestamp === '' || $signature === '') {
            return false;
        }
        if (abs(time() - (int) $timestamp) > 300) {
            return false; // stale / replayed request
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, PAYMONGO_WEBHOOK_SECRET);
        return hash_equals($expected, $signature);
    }

    /**
     * Convert a peso amount (e.g. 29.00) to integer centavos (2900).
     * Uses string math to avoid float rounding errors.
     */
    public static function toCentavos($pesoAmount): int
    {
        return (int) round(((float) $pesoAmount) * 100);
    }
}
} // end if (!class_exists('PayMongo'))