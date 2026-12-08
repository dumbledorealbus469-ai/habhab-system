<?php
/**
 * config/paymongo_config.php
 * Binabasa ang PAYMONGO_SECRET_KEY at APP_BASE_URL mula sa Environment Variables
 * (o sa define() fallback kung naka-local).
 */

$envSecret = getenv('sk_test_DAnY85PGi6mdKL4Z75WBFFhR') ?: ($_ENV['sk_test_DAnY85PGi6mdKL4Z75WBFFhR'] ?? '');
if (!defined('PAYMONGO_SECRET_KEY')) {
    define('PAYMONGO_SECRET_KEY', is_string($envSecret) ? trim($envSecret) : '');
}

$envWebhook = getenv('PAYMONGO_WEBHOOK_SECRET') ?: ($_ENV['PAYMONGO_WEBHOOK_SECRET'] ?? '');
if (!defined('PAYMONGO_WEBHOOK_SECRET')) {
    define('PAYMONGO_WEBHOOK_SECRET', is_string($envWebhook) ? trim($envWebhook) : '');
}

if (!defined('PAYMONGO_PAYMENT_METHODS')) {
    define('PAYMONGO_PAYMENT_METHODS', ['qrph', 'gcash', 'paymaya', 'card']);
}

if (!defined('APP_BASE_URL')) {
    $envBaseUrl = getenv('APP_BASE_URL') ?: ($_ENV['APP_BASE_URL'] ?? '');
    if (is_string($envBaseUrl) && trim($envBaseUrl) !== '') {
        define('APP_BASE_URL', rtrim(trim($envBaseUrl), '/'));
    } else {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $isLocal = stripos($host, 'localhost') !== false || stripos($host, '127.0.0.1') !== false;
        $scheme = (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
            (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        ) ? 'https' : 'http';
        define('APP_BASE_URL', $scheme . '://' . $host . ($isLocal ? '/habhab' : ''));
    }
}
