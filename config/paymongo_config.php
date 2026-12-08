<?php
if (file_exists(__DIR__ . '/paymongo_config.php')) {
    require_once __DIR__ . '/paymongo_config.php';
}

// SAMPLE LANG ITO — palitan ng tunay mong secret key (hal. 'sk_test_...')
$secretKey = 'sk_test_DAnY85PGi6mdKL4Z75WBFFhR';

$envSecret = getenv('PAYMONGO_SECRET_KEY');
if ($envSecret === false || $envSecret === '') {
    $envSecret = $_ENV['PAYMONGO_SECRET_KEY'] ?? ($_SERVER['PAYMONGO_SECRET_KEY'] ?? '');
}

$constSecret = defined('PAYMONGO_SECRET_KEY') ? (string) PAYMONGO_SECRET_KEY : '';
$rawPick = $constSecret !== ''
    ? $constSecret
    : ((is_string($envSecret) && trim($envSecret) !== '') ? $envSecret : $secretKey);

$finalSecret = trim((string) $rawPick);

if (!defined('PAYMONGO_SECRET_KEY')) {
    define('PAYMONGO_SECRET_KEY', $finalSecret);
}

if (!defined('PAYMONGO_CONFIGURED')) {
    define('PAYMONGO_CONFIGURED', $finalSecret !== '');
}

if (!defined('PAYMONGO_PAYMENT_METHODS')) {
    define('PAYMONGO_PAYMENT_METHODS', []);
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
                throw new RuntimeException('PHP cURL is not enabled.');
            }

            $ch = curl_init('https://api.paymongo.com/v1/checkout_sessions');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode(['data' => ['attributes' => $payload]]),
                CURLOPT_USERPWD        => $key . ':',
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_TIMEOUT        => 25,
            ]);

            $res  = curl_exec($ch);
            $err  = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($res === false || $err !== '') {
                throw new RuntimeException('cURL error: ' . $err);
            }

            $data = json_decode($res, true);
            if ($code < 200 || $code >= 300 || !is_array($data) || empty($data['data'])) {
                $detail = $data['errors'][0]['detail'] ?? ('HTTP ' . $code);
                throw new RuntimeException('PayMongo API error: ' . $detail);
            }

            return $data['data'];
        }
    }
}
