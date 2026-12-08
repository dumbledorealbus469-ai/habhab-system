<?php
session_start();
require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['customer']);

$user_id = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$ordersStmt = $pdo->prepare("
    SELECT o.*, f.name AS franchise_name
    FROM orders o
    LEFT JOIN franchises f ON o.franchise_id = f.id
    WHERE o.user_id = ?
    ORDER BY COALESCE(o.ordered_at, o.created_at) DESC, o.id DESC
");
$ordersStmt->execute([$user_id]);
$orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);

$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_map(static fn($r) => (int) $r['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $oiStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders) ORDER BY id ASC");
    $oiStmt->execute($orderIds);
    foreach ($oiStmt->fetchAll(PDO::FETCH_ASSOC) as $oi) {
        $oid = (int) $oi['order_id'];
        $itemsByOrder[$oid][] = $oi;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#0e0e0e">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<title>My Orders | HABHAB</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root {
    --bg-main: #0e0e0e;
    --bg-card: #151515;
    --bg-elevated: #1f1f1f;
    --border-subtle: rgba(255, 255, 255, 0.09);
    --border-strong: rgba(216, 190, 138, 0.35);
    --text-primary: #f5f5f4;
    --text-secondary: #a1a1aa;
    --text-muted: #71717a;
    --accent: #d8be8a;
    --accent-hover: #e5cf9f;
    --accent-ink: #121212;
    --accent-soft: rgba(216, 190, 138, 0.12);
    --success: #4ade80;
    --success-bg: rgba(74, 222, 128, 0.14);
    --success-border: rgba(74, 222, 128, 0.35);
}

* { margin: 0; padding: 0; box-sizing: border-box; -webkit-tap-highlight-color: transparent; }

body {
    min-height: 100vh;
    background:
        radial-gradient(circle at 18% 12%, rgba(216, 190, 138, 0.06), transparent 34%),
        radial-gradient(circle at 85% 25%, rgba(255, 255, 255, 0.03), transparent 30%),
        var(--bg-main);
    color: var(--text-primary);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    line-height: 1.5;
    overflow-x: hidden;
    padding-bottom: env(safe-area-inset-bottom);
}

a { text-decoration: none; color: inherit; }

.container {
    width: min(92%, 900px);
    margin: 0 auto;
    padding: clamp(1.5rem, 4vw, 2.5rem) 0 clamp(3.5rem, 6vw, 4.5rem);
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--text-secondary);
    font-size: 0.84rem;
    font-weight: 600;
    padding: 7px 12px;
    border-radius: 9px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid var(--border-subtle);
    margin-bottom: 1.25rem;
    transition: color 0.2s ease, background 0.2s ease, border-color 0.2s ease;
}

.back-link:hover {
    color: var(--accent);
    background: var(--accent-soft);
    border-color: var(--border-strong);
}

h1 {
    font-size: clamp(1.45rem, 3vw, 1.85rem);
    font-weight: 800;
    letter-spacing: -0.02em;
    margin-bottom: 1.5rem;
    color: var(--text-primary);
}

.order-card {
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 18px;
    padding: clamp(1.15rem, 3vw, 1.5rem);
    margin-bottom: 1.15rem;
    box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
    transition: border-color 0.25s ease, transform 0.25s ease;
}

.order-card:hover {
    border-color: var(--border-strong);
    transform: translateY(-2px);
}

.order-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 1rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid var(--border-subtle);
}

.order-id {
    font-weight: 800;
    font-size: 1.05rem;
    letter-spacing: -0.015em;
    color: var(--text-primary);
}

.order-franchise {
    font-size: 0.82rem;
    color: var(--accent);
    font-weight: 600;
    margin-top: 3px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.order-date {
    color: var(--text-muted);
    font-size: 0.78rem;
    margin-top: 4px;
}

.badges {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}

.status {
    padding: 5px 12px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    background: var(--accent-soft);
    color: var(--accent);
    border: 1px solid var(--border-strong);
}

.status.pending { background: rgba(251, 191, 36, 0.14); color: #fbbf24; border-color: rgba(251, 191, 36, 0.35); }
.status.confirmed, .status.order-confirmed, .status.paid { background: var(--accent-soft); color: var(--accent); border-color: var(--border-strong); }
.status.completed, .status.delivered { background: var(--success-bg); color: var(--success); border-color: var(--success-border); }
.status.cancelled { background: rgba(239, 68, 68, 0.14); color: #f87171; border-color: rgba(239, 68, 68, 0.35); }

.pay-badge {
    padding: 5px 11px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    background: var(--bg-elevated);
    color: var(--text-secondary);
    border: 1px solid var(--border-subtle);
}

.pay-badge.paid {
    background: var(--success-bg);
    color: var(--success);
    border-color: var(--success-border);
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 18px;
    margin-bottom: 1rem;
}

.info-item {
    font-size: 0.84rem;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.info-label {
    color: var(--accent);
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    margin-bottom: 2px;
}

.items-box {
    background: rgba(14, 14, 14, 0.7);
    border: 1px solid var(--border-subtle);
    border-radius: 12px;
    padding: 12px 14px;
    margin-bottom: 1rem;
}

.items-title {
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--text-muted);
    margin-bottom: 8px;
}

.item-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    font-size: 0.84rem;
    color: var(--text-primary);
    padding: 6px 0;
    border-bottom: 1px solid var(--border-subtle);
}

.item-line span:last-child {
    color: var(--accent);
    font-weight: 600;
    white-space: nowrap;
}

.item-line:last-child { border-bottom: none; }

.order-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding-top: 14px;
    border-top: 1px solid var(--border-subtle);
}

.order-total {
    font-size: clamp(1rem, 2vw, 1.15rem);
    font-weight: 800;
    color: var(--accent);
}

.btn-detail {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 16px;
    border-radius: 10px;
    background: var(--accent);
    color: var(--accent-ink);
    font-size: 0.82rem;
    font-weight: 700;
    transition: background 0.2s ease, transform 0.15s ease;
}

.btn-detail:hover {
    background: var(--accent-hover);
    transform: translateY(-1px);
}

.empty-state {
    text-align: center;
    padding: clamp(2.5rem, 6vw, 4rem) 1.5rem;
    color: var(--text-secondary);
    background: var(--bg-card);
    border: 1px dashed var(--border-strong);
    border-radius: 18px;
}

.empty-state i {
    font-size: 2.5rem;
    margin-bottom: 14px;
    color: var(--accent);
}

.empty-state p {
    font-size: 0.9rem;
    margin-top: 4px;
}

@media (max-width: 640px) {
    .container { width: 94%; }
    .info-grid { grid-template-columns: 1fr; }
    .btn-detail { width: 100%; justify-content: center; }
}
</style>
</head>
<body>
<?php include '../includes/navbar.php'; ?>

<div class="container">
    <a href="cart.php" class="back-link"><i class="fa-solid fa-arrow-left"></i> Balik sa Cart</a>
    <h1>📦 Aking Mga Order</h1>

    <?php if (empty($orders)): ?>
        <div class="empty-state">
            <i class="fa-solid fa-box-archive"></i>
            <p>Wala ka pang mga order.</p>
            <p>Pumunta sa tindahan para mag-order!</p>
        </div>
    <?php else: ?>
        <?php foreach ($orders as $order): ?>
            <?php
            $oid = (int) $order['id'];
            $rawStatus = trim((string) ($order['status'] ?? 'pending'));
            $statusSlug = strtolower(str_replace(' ', '-', $rawStatus !== '' ? $rawStatus : 'pending'));
            $payStatus = strtolower(trim((string) ($order['payment_status'] ?? 'pending')));
            $methodLabel = strtoupper(trim((string) ($order['payment_method'] ?? 'PAYMONGO')));
            $dateRaw = $order['ordered_at'] ?? $order['created_at'] ?? date('Y-m-d H:i:s');
            $customerName = trim((string) ($user['name'] ?? $user['full_name'] ?? 'Customer'));
            $customerEmail = trim((string) ($user['email'] ?? ''));
            $addressVal = trim((string) ($order['delivery_address'] ?? $user['address'] ?? '-'));
            $contactVal = trim((string) ($order['contact_number'] ?? $user['phone'] ?? '-'));
            $orderItems = $itemsByOrder[$oid] ?? [];
            ?>
            <div class="order-card">
                <div class="order-header">
                    <div>
                        <div class="order-id">Order #<?= $oid ?></div>
                        <div class="order-franchise">
                            <i class="fa-solid fa-store"></i> <?= htmlspecialchars((string) ($order['franchise_name'] ?? 'HABHAB Franchise')) ?>
                        </div>
                        <div class="order-date"><?= date('F j, Y g:i A', strtotime($dateRaw)) ?></div>
                    </div>
                    <div class="badges">
                        <span class="pay-badge <?= $payStatus === 'paid' ? 'paid' : '' ?>">
                            <?= htmlspecialchars($methodLabel) ?> • <?= strtoupper($payStatus) ?>
                        </span>
                        <span class="status <?= htmlspecialchars($statusSlug) ?>">
                            <?= htmlspecialchars(ucwords(str_replace(['_', '-'], ' ', $rawStatus !== '' ? $rawStatus : 'pending'))) ?>
                        </span>
                    </div>
                </div>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Customer</div>
                        <div><?= htmlspecialchars($customerName) ?><?= $customerEmail !== '' ? ' (' . htmlspecialchars($customerEmail) . ')' : '' ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Contact Number</div>
                        <div><?= htmlspecialchars($contactVal !== '' ? $contactVal : '-') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Delivery Address</div>
                        <div><?= htmlspecialchars($addressVal !== '' ? $addressVal : '-') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Payment Method</div>
                        <div><?= htmlspecialchars($methodLabel !== '' ? $methodLabel : 'PAYMONGO') ?></div>
                    </div>
                    <?php if (!empty($order['notes'])): ?>
                        <div class="info-item" style="grid-column: 1 / -1;">
                            <div class="info-label">Notes</div>
                            <div><?= htmlspecialchars((string) $order['notes']) ?></div>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($orderItems)): ?>
                    <div class="items-box">
                        <div class="items-title">Order Items</div>
                        <?php foreach ($orderItems as $oi): ?>
                            <?php
                            $itemName = (string) ($oi['item_name'] ?? $oi['name'] ?? 'Item');
                            $qty = (int) ($oi['quantity'] ?? $oi['qty'] ?? 1);
                            $sub = (float) ($oi['subtotal'] ?? (((float) ($oi['price'] ?? 0)) * $qty));
                            ?>
                            <div class="item-line">
                                <span><?= htmlspecialchars($itemName) ?> × <?= $qty ?></span>
                                <span>₱<?= number_format($sub, 2) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="order-footer">
                    <div class="order-total">Total: ₱<?= number_format((float) $order['total_amount'], 2) ?></div>
                    <a href="order_detail.php?id=<?= $oid ?>" class="btn-detail">
                        <i class="fa-solid fa-receipt"></i> View Receipt & Progress
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>