<?php
if (file_exists(__DIR__ . '/paymongo_config.php')) {
    require_once __DIR__ . '/paymongo_config.php';
}

$pmRawKey = getenv('sk_test_DAnY85PGi6mdKL4Z75WBFFhR')
    ?: ($_ENV['sk_test_DAnY85PGi6mdKL4Z75WBFFhR'] ?? ($_SERVER['sk_test_DAnY85PGi6mdKL4Z75WBFFhR'] ?? ''));

$pmKey = trim((string) (
    (defined('sk_test_DAnY85PGi6mdKL4Z75WBFFhR') && trim((string) PAYMONGO_SECRET_KEY) !== '')
        ? PAYMONGO_SECRET_KEY
        : $pmRawKey
));

if (!defined('sk_test_DAnY85PGi6mdKL4Z75WBFFhR')) {
    define('sk_test_DAnY85PGi6mdKL4Z75WBFFhR', $pmKey);
}

if (!defined('PAYMONGO_CONFIGURED')) {
    define('PAYMONGO_CONFIGURED', PAYMONGO_SECRET_KEY !== '');
}

if (!defined('PAYMONGO_PAYMENT_METHODS')) {
    define('PAYMONGO_PAYMENT_METHODS', []);
}

if (!class_exists('PayMongo')) {
    class PayMongo
    {
        public static function createCheckoutSession(array $payload): array
        {
            $key = defined('sk_test_DAnY85PGi6mdKL4Z75WBFFhR') ? trim((string) PAYMONGO_SECRET_KEY) : '';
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
