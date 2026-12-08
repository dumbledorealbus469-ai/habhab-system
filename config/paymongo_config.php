<?php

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
            'paymongo'         => 'PayMongo',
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

// Palitan ito ng tunay mong sk_test_... o sk_live_... key (o ilagay sa Render Environment)
$__pmFallbackKey = 'sk_test_DAnY85PGi6mdKL4Z75WBFFhR';

// Kunin ang PAYMONGO_SECRET_KEY mula sa constant, Render environment variables, o fallback
$__pmEnvKey = getenv('PAYMONGO_SECRET_KEY');
if ($__pmEnvKey === false || $__pmEnvKey === '') {
    $__pmEnvKey = $_ENV['PAYMONGO_SECRET_KEY'] ?? ($_SERVER['PAYMONGO_SECRET_KEY'] ?? '');
}
$__pmConstKey = defined('PAYMONGO_SECRET_KEY') ? (string) PAYMONGO_SECRET_KEY : '';
$__pmRawPick  = $__pmConstKey !== ''
    ? $__pmConstKey
    : ((is_string($__pmEnvKey) && trim($__pmEnvKey) !== '') ? $__pmEnvKey : $__pmFallbackKey);
$__pmResolvedKey = trim((string) $__pmRawPick);

if (!defined('PAYMONGO_SECRET_KEY')) {
    define('PAYMONGO_SECRET_KEY', $__pmResolvedKey);
}

$__pmWebhookEnv = getenv('PAYMONGO_WEBHOOK_SECRET');
if ($__pmWebhookEnv === false || $__pmWebhookEnv === '') {
    $__pmWebhookEnv = $_ENV['PAYMONGO_WEBHOOK_SECRET'] ?? ($_SERVER['PAYMONGO_WEBHOOK_SECRET'] ?? '');
}
if (!defined('PAYMONGO_WEBHOOK_SECRET')) {
    define('PAYMONGO_WEBHOOK_SECRET', is_string($__pmWebhookEnv) ? trim($__pmWebhookEnv) : '');
}

if (!defined('PAYMONGO_PAYMENT_METHODS')) {
    define('PAYMONGO_PAYMENT_METHODS', ['gcash', 'paymaya', 'card']);
}

if (!defined('APP_BASE_URL')) {
    $__pmHttps = (!empty($_SERVER['HTTPS']) && strcasecmp((string) $_SERVER['HTTPS'], 'off') !== 0)
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    $__pmScheme = $__pmHttps ? 'https' : 'http';
    $__pmHost   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $__pmPath   = '';
    if (!empty($_SERVER['REQUEST_URI'])) {
        $__pmPath = (string) parse_url('http://x' . $_SERVER['REQUEST_URI'], PHP_URL_PATH);
        foreach (['/customer/', '/webhooks/', '/admin/'] as $__pmSeg) {
            $__pmPos = stripos($__pmPath, $__pmSeg);
            if ($__pmPos !== false) {
                $__pmPath = substr($__pmPath, 0, $__pmPos);
                break;
            }
        }
    }
    define('APP_BASE_URL', $__pmScheme . '://' . $__pmHost . rtrim($__pmPath, '/'));
}

$__pmKey = trim((string) PAYMONGO_SECRET_KEY);
if (!defined('PAYMONGO_CONFIGURED')) {
    define(
        'PAYMONGO_CONFIGURED',
        $__pmKey !== ''
        && strpos($__pmKey, 'REPLACE_WITH_YOUR') === false
        && stripos($__pmKey, 'EXAMPLE') === false
        && strpos($__pmKey, '.....') === false
        && (pm_str_starts_with($__pmKey, 'sk_test_') || pm_str_starts_with($__pmKey, 'sk_live_'))
    );
}

unset(
    $__pmConfigFile,
    $__pmExampleFile,
    $__pmFallbackKey,
    $__pmEnvKey,
    $__pmConstKey,
    $__pmRawPick,
    $__pmResolvedKey,
    $__pmWebhookEnv,
    $__pmHttps,
    $__pmScheme,
    $__pmHost,
    $__pmPath,
    $__pmSeg,
    $__pmPos,
    $__pmKey
);

if (!class_exists('PayMongo')) {
    class PayMongo
    {
        const API_BASE = 'https://api.paymongo.com/v1';

        private static function request(string $method, string $path, ?array $body = null): array
        {
            $key = defined('PAYMONGO_SECRET_KEY') ? trim((string) PAYMONGO_SECRET_KEY) : '';
            if ($key === '' || !PAYMONGO_CONFIGURED) {
                throw new RuntimeException(
                    'PayMongo is not configured yet: set a valid sk_test_ or sk_live_ secret key in Render Environment (PAYMONGO_SECRET_KEY) or config/paymongo_config.php.'
                );
            }

            if (!function_exists('curl_init')) {
                throw new RuntimeException('PHP cURL extension is not enabled.');
            }

            $ch = curl_init(self::API_BASE . $path);

            $auth = base64_encode($key . ':');
            $headers = [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Basic ' . $auth,
            ];

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_TIMEOUT        => 25,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }

            $raw  = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);

            if ($raw === false || $err !== '') {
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

        public static function createCheckoutSession(array $args): ?array
        {
            $methods = $args['payment_method_types']
                ?? (defined('PAYMONGO_PAYMENT_METHODS') && is_array(PAYMONGO_PAYMENT_METHODS) && !empty(PAYMONGO_PAYMENT_METHODS)
                    ? PAYMONGO_PAYMENT_METHODS
                    : ['gcash', 'paymaya', 'card']);

            $attributes = [
                'line_items'           => $args['line_items'],
                'payment_method_types' => $methods,
                'success_url'          => $args['success_url'],
                'cancel_url'           => $args['cancel_url'],
                'reference_number'     => $args['reference_number'] ?? null,
                'description'          => $args['description'] ?? 'HABHAB order',
                'send_email_receipt'   => false,
                'show_line_items'      => true,
                'show_description'     => true,
            ];

            if (!empty($args['metadata'])) {
                $attributes['metadata'] = $args['metadata'];
            }

            $response = self::request('POST', '/checkout_sessions', [
                'data' => ['attributes' => $attributes],
            ]);

            return $response['data'] ?? null;
        }

        public static function retrieveCheckoutSession(string $sessionId): ?array
        {
            $response = self::request('GET', '/checkout_sessions/' . rawurlencode($sessionId));
            return $response['data'] ?? null;
        }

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

        public static function verifyWebhookSignature(string $rawBody, string $header): bool
        {
            if (PAYMONGO_WEBHOOK_SECRET === '' || $header === '') {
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
                return false;
            }

            $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, PAYMONGO_WEBHOOK_SECRET);
            return hash_equals($expected, $signature);
        }

        public static function toCentavos($pesoAmount): int
        {
            return (int) round(((float) $pesoAmount) * 100);
        }
    }
}
