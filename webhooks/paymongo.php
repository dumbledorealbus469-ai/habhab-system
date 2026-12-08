<?php
/**
 * webhooks/paymongo.php — PayMongo event receiver (LIVE SERVER ONLY).
 *
 * Register sa dashboard: Settings → Webhooks → Add endpoint
 *   URL:   https://YOUR-PUBLIC-SITE/habhab_db/webhooks/paymongo.php
 *   Event: checkout_session.payment.paid
 * Pagkatapos, kopyahin ang Signing Secret sa config/paymongo_config.php
 * (PAYMONGO_WEBHOOK_SECRET).
 *
 * Local XAMPP: hindi makatanggap ng webhook ang localhost — gamitin ang
 * paymongo_success.php Retrieve verification habang nagde-develop.
 *
 * Idempotent lang ang handler: ina-update lang ang row na 'pending' kapag
 * dumating ang paid event, safe kung mag-retries ang PayMongo.
 */

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../config/paymongo.php';

$rawBody         = file_get_contents('php://input');
$signatureHeader = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';

header('Content-Type: application/json');

if (!PayMongo::verifyWebhookSignature($rawBody, $signatureHeader)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid_signature']);
    exit;
}

$event = json_decode($rawBody, true);
if (!is_array($event)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid_json']);
    exit;
}

// Suportado ang dalawang nesting shapes (v1 / v2 API):
// data.attributes.type + data.attributes.data
// data.type            + data.data
$type     = $event['data']['attributes']['type'] ?? ($event['data']['type'] ?? '');
$resource = $event['data']['attributes']['data'] ?? ($event['data']['data'] ?? null);

http_response_code(200);

if ($type === 'checkout_session.payment.paid' && is_array($resource)) {
    $csId     = $resource['id'] ?? '';
    $attrs    = $resource['attributes'] ?? [];
    $paymentId = $attrs['payments'][0]['id'] ?? null;

    $stmt = $pdo->prepare("SELECT id, payment_status FROM orders WHERE paymongo_session_id = ? LIMIT 1");
    $stmt->execute([$csId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($order && $order['payment_status'] !== 'paid') {
        $up = $pdo->prepare(
            "UPDATE orders
                SET payment_status = 'paid',
                    paid_at = NOW(),
                    paymongo_payment_id = ?
              WHERE id = ? AND payment_status <> 'paid'"
        );
        $up->execute([$paymentId, $order['id']]);
    }

    echo json_encode(['received' => true, 'event' => $type, 'order_id' => $order['id'] ?? null]);
    exit;
}

// Acknowledge ibang event types para hindi mag-retry si PayMongo.
echo json_encode(['received' => true, 'event' => $type, 'ignored' => true]);