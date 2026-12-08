<?php

if (!defined('PAYMONGO_SECRET_KEY')) {
    define('PAYMONGO_SECRET_KEY', trim((string) (getenv('PAYMONGO_SECRET_KEY') ?: '')));
}

if (!defined('PAYMONGO_WEBHOOK_SECRET')) {
    define('PAYMONGO_WEBHOOK_SECRET', trim((string) (getenv('PAYMONGO_WEBHOOK_SECRET') ?: '')));
}

if (!defined('PAYMONGO_PAYMENT_METHODS')) {
    define('PAYMONGO_PAYMENT_METHODS', ['gcash', 'paymaya', 'card']);
}
