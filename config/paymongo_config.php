<?php
// config/paymongo_config.php

if (!defined('sk_test_DAnY85PGi6mdKL4Z75WBFFhR')) {
    $envSecret = getenv('sk_test_DAnY85PGi6mdKL4Z75WBFFhR');
    if ($envSecret === false || $envSecret === '') {
        $envSecret = $_ENV['sk_test_DAnY85PGi6mdKL4Z75WBFFhR'] ?? ($_SERVER['sk_test_DAnY85PGi6mdKL4Z75WBFFhR'] ?? '');
    }
    define('sk_test_DAnY85PGi6mdKL4Z75WBFFhR', is_string($envSecret) ? trim($envSecret) : '');
}

if (!defined('PAYMONGO_WEBHOOK_SECRET')) {
    $envWebhook = getenv('PAYMONGO_WEBHOOK_SECRET');
    if ($envWebhook === false || $envWebhook === '') {
        $envWebhook = $_ENV['PAYMONGO_WEBHOOK_SECRET'] ?? ($_SERVER['PAYMONGO_WEBHOOK_SECRET'] ?? '');
    }
    define('PAYMONGO_WEBHOOK_SECRET', is_string($envWebhook) ? trim($envWebhook) : '');
}

if (!defined('PAYMONGO_PAYMENT_METHODS')) {
    define('PAYMONGO_PAYMENT_METHODS', []);
}

if (!defined('APP_BASE_URL')) {
    $envBaseUrl = getenv('APP_BASE_URL');
    if ($envBaseUrl === false || $envBaseUrl === '') {
        $envBaseUrl = $_ENV['APP_BASE_URL'] ?? ($_SERVER['APP_BASE_URL'] ?? '');
    }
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
