<?php
if (file_exists(__DIR__ . '/paymongo_config.php')) {
    require_once __DIR__ . '/paymongo_config.php';
}

// Ilagay dito ang tunay mong secret key kung walang PAYMONGO_SECRET_KEY sa Render Environment
$fallbackSecretKey = 'sk_test_DAnY85PGi6mdKL4Z75WBFFhR';

$envSecret = getenv('PAYMONGO_SECRET_KEY');
if ($envSecret === false || $envSecret === '') {
    $envSecret = $_ENV['PAYMONGO_SECRET_KEY'] ?? ($_SERVER['PAYMONGO_SECRET_KEY'] ?? '');
}

$constSecret = defined('PAYMONGO_SECRET_KEY') ? (string) PAYMONGO_SECRET_KEY : '';
$pickedKey = $constSecret !== ''
    ? $constSecret
    : ((is_string($envSecret) && trim($envSecret) !== '') ? $envSecret : $fallbackSecretKey);

$finalSecret = trim((string) $pickedKey);

if (!defined('PAYMONGO_SECRET_KEY')) {
    define('PAYMONGO_SECRET_KEY', $finalSecret);
}

if (!defined('PAYMONGO_CONFIGURED')) {
    define('PAYMONGO_CONFIGURED', $finalSecret !== '');
}

if (!defined('PAYMONGO_PAYMENT_METHODS')) {
    define('PAYMONGO_PAYMENT_METHODS', ['gcash', 'paymaya', 'qrph', 'card']);
}

if (!class_exists('PayMongo')) {
    class PayMongo
    {
        public static function createCheckoutSession(array $payload): array
        {
            $key = defined('PAYMONGO_SECRET_KEY') ? trim((string) PAYMONGO_SECRET_KEY) : '';
            if ($key === '') {
                throw new RuntimeException('Missing PAYMONGO_SECRET_KEY.');
            }

            if (!function_exists('curl_init')) {
                throw new RuntimeException('PHP cURL extension is not enabled.');
            }

            if (empty($payload['payment_method_types']) && defined('PAYMONGO_PAYMENT_METHODS') && is_array(PAYMONGO_PAYMENT_METHODS) && !empty(PAYMONGO_PAYMENT_METHODS)) {
                $payload['payment_method_types'] = PAYMONGO_PAYMENT_METHODS;
            }

            $ch = curl_init('https://api.paymongo.com/v1/checkout_sessions');
            $body = json_encode(['data' => ['attributes' => $payload]]);

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_USERPWD        => $key . ':',
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_TIMEOUT        => 25,
            ]);

            $rawResponse = curl_exec($ch);
            $curlErr     = curl_error($ch);
            $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($rawResponse === false || $curlErr !== '') {
                throw new RuntimeException('PayMongo cURL error: ' . $curlErr);
            }

            $decoded = json_decode($rawResponse, true);
            if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded) || empty($decoded['data'])) {
                $detail = $decoded['errors'][0]['detail'] ?? ('HTTP ' . $httpCode);
                throw new RuntimeException('PayMongo API error: ' . $detail);
            }

            return $decoded['data'];
        }
    }
}
