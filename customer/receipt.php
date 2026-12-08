<?php
session_start();
require_once '../config/database.php'; // Adjust path if your DB file is elsewhere

$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
$user_id  = $_SESSION['user_id'] ?? 0;

if ($order_id <= 0 || $user_id <= 0) {
    http_response_code(403);
    exit('Unauthorized access.');
}

// Fetch order, franchise, and customer details
$stmt = $pdo->prepare("
    SELECT o.*,
           f.name AS store_name,
           f.address AS store_address,
           u.name AS customer_name,
           u.email AS customer_email
      FROM orders o
      LEFT JOIN franchises f ON f.id = o.franchise_id
      LEFT JOIN users u ON u.id = o.user_id
     WHERE o.id = ? AND o.user_id = ?
     LIMIT 1
");
$stmt->execute([$order_id, $user_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    exit('Receipt not found.');
}

// Fetch order items (safely falls back if your schema differs)
$items = [];
try {
    $itemStmt = $pdo->prepare("
        SELECT oi.quantity, oi.price, p.name AS product_name
          FROM order_items oi
          LEFT JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = ?
    ");
    $itemStmt->execute([$order_id]);
    $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $items = [];
}

$reference     = 'HABHAB-' . str_pad((string)$order_id, 6, '0', STR_PAD_LEFT);
$orNumber      = 'OR-' . date('ymd', strtotime($order['created_at'] ?? 'now')) . '-' . str_pad((string)$order_id, 5, '0', STR_PAD_LEFT);
$storeName     = (string)($order['store_name'] ?? 'HABHAB Franchise');
$storeAddress  = (string)($order['store_address'] ?? 'Main Branch, Philippines');
$customerName  = (string)($order['customer_name'] ?? 'Customer');
$paymentMethod = function_exists('pm_payment_label')
    ? pm_payment_label((string)($order['payment_method'] ?? ''))
    : strtoupper((string)($order['payment_method'] ?? 'PAYMONGO'));
$paymentStatus = strtoupper((string)($order['payment_status'] ?? 'PENDING'));
$txnId         = (string)($order['paymongo_payment_id'] ?: ($order['paymongo_session_id'] ?: 'PENDING-TXN'));
$receiptDate   = !empty($order['paid_at'])
    ? date('M d, Y · h:i A', strtotime($order['paid_at']))
    : date('M d, Y · h:i A', strtotime($order['created_at'] ?? 'now'));

$totalAmount   = (float)($order['total_amount'] ?? 0);
$deliveryFee   = (float)($order['delivery_fee'] ?? 0);
$discount      = (float)($order['discount_amount'] ?? 0);
$subtotal      = !empty($items)
    ? array_reduce($items, fn($sum, $r) => $sum + ((float)$r['price'] * (int)$r['quantity']), 0.0)
    : max(0.0, $totalAmount - $deliveryFee + $discount);

$vatableSales  = $totalAmount / 1.12;
$vatAmount     = $totalAmount - $vatableSales;

// Handle server-side TXT or CSV downloads directly
$downloadType = strtolower((string)($_GET['download'] ?? ''));
if ($downloadType === 'txt' || $downloadType === 'csv') {
    $lineItemsForExport = !empty($items)
        ? array_map(fn($r) => [
            'qty'   => (int)$r['quantity'],
            'name'  => (string)($r['product_name'] ?? 'Item'),
            'price' => (float)$r['price'],
            'total' => (float)$r['price'] * (int)$r['quantity'],
        ], $items)
        : [[
            'qty'   => 1,
            'name'  => "Order #{$order_id}",
            'price' => $subtotal,
            'total' => $subtotal,
        ]];

    if ($downloadType === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $reference . '-receipt.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Receipt Ref', 'OR Number', 'Order ID', 'Store', 'Date', 'Status', 'Method', 'Transaction ID']);
        fputcsv($out, [$reference, $orNumber, $order_id, $storeName, $receiptDate, $paymentStatus, $paymentMethod, $txnId]);
        fputcsv($out, []);
        fputcsv($out, ['Qty', 'Item', 'Unit Price (PHP)', 'Line Total (PHP)']);
        foreach ($lineItemsForExport as $row) {
            fputcsv($out, [$row['qty'], $row['name'], number_format($row['price'], 2, '.', ''), number_format($row['total'], 2, '.', '')]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Subtotal (PHP)', number_format($subtotal, 2, '.', '')]);
        fputcsv($out, ['Discount (PHP)', number_format($discount, 2, '.', '')]);
        fputcsv($out, ['Delivery Fee (PHP)', number_format($deliveryFee, 2, '.', '')]);
        fputcsv($out, ['Total (PHP)', number_format($totalAmount, 2, '.', '')]);
        fputcsv($out, ['VATable Sales (PHP)', number_format($vatableSales, 2, '.', '')]);
        fputcsv($out, ['VAT 12% (PHP)', number_format($vatAmount, 2, '.', '')]);
        fclose($out);
        exit;
    }

    if ($downloadType === 'txt') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $reference . '-receipt.txt"');
        $lines = [
            "========================================",
            "               HABHAB.",
            strtoupper($storeName),
            $storeAddress,
            "========================================",
            "Status     : {$paymentStatus}",
            "OR No.     : {$orNumber}",
            "Reference  : {$reference}",
            "Order No.  : #{$order_id}",
            "Date       : {$receiptDate}",
            "Customer   : {$customerName}",
            "Method     : {$paymentMethod}",
            "Txn ID     : {$txnId}",
            "----------------------------------------",
            "ITEMS",
        ];
        foreach ($lineItemsForExport as $row) {
            $lines[] = sprintf("%dx %-22s PHP %7.2f", $row['qty'], mb_strimwidth($row['name'], 0, 22, '..'), $row['total']);
        }
        $lines[] = "----------------------------------------";
        $lines[] = sprintf("Subtotal                 PHP %7.2f", $subtotal);
        if ($discount > 0) {
            $lines[] = sprintf("Discount                -PHP %7.2f", $discount);
        }
        if ($deliveryFee > 0) {
            $lines[] = sprintf("Delivery Fee             PHP %7.2f", $deliveryFee);
        }
        $lines[] = sprintf("TOTAL                    PHP %7.2f", $totalAmount);
        $lines[] = "----------------------------------------";
        $lines[] = sprintf("VATable Sales            PHP %7.2f", $vatableSales);
        $lines[] = sprintf("VAT (12%%)                PHP %7.2f", $vatAmount);
        $lines[] = "========================================";
        $lines[] = "Thank you for ordering with HABHAB!";
        echo implode("\n", $lines) . "\n";
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt <?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?> · HABHAB</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&family=JetBrains+Mono:wght@400;500;700&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: #0d0d0f;
            color: #f4f4f5;
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            padding: 28px 16px 64px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .top-bar {
            width: 100%;
            max-width: 440px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 22px;
        }
        .btn {
            background: #18181b;
            color: #f4f4f5;
            border: 1px solid #2e2e34;
            border-radius: 8px;
            padding: 9px 12px;
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            flex: 1 1 auto;
            transition: background 0.15s, border-color 0.15s;
        }
        .btn:hover { background: #242429; border-color: #45454f; }
        .btn-accent {
            background: #f59e0b;
            color: #111;
            border-color: #f59e0b;
        }
        .btn-accent:hover { background: #eab308; }

        .sheet-wrap {
            width: 100%;
            max-width: 410px;
            filter: drop-shadow(0 24px 40px rgba(0, 0, 0, 0.65));
        }
        #receipt {
            background: #ffffff;
            color: #18181b;
            font-family: 'JetBrains Mono', monospace;
            font-size: 12px;
            line-height: 1.5;
            padding: 28px 24px 32px;
            position: relative;
        }
        #receipt::before,
        #receipt::after {
            content: "";
            position: absolute;
            left: 0;
            width: 100%;
            height: 10px;
            background-size: 18px 18px;
        }
        #receipt::before {
            top: -10px;
            background-image: linear-gradient(135deg, transparent 50%, #ffffff 50%),
                              linear-gradient(45deg, #ffffff 50%, transparent 50%);
        }
        #receipt::after {
            bottom: -10px;
            background-image: linear-gradient(135deg, #ffffff 50%, transparent 50%),
                              linear-gradient(45deg, transparent 50%, #ffffff 50%);
        }

        .center { text-align: center; }
        .bold { font-weight: 700; }
        .muted { color: #52525b; font-size: 10.5px; }
        .logo {
            font-family: 'Inter', sans-serif;
            font-weight: 800;
            font-size: 22px;
            letter-spacing: -0.5px;
        }
        .stamp {
            display: inline-block;
            margin-top: 10px;
            padding: 2px 10px;
            border: 2px solid <?= $paymentStatus === 'PAID' ? '#15803d' : '#b45309' ?>;
            color: <?= $paymentStatus === 'PAID' ? '#15803d' : '#b45309' ?>;
            border-radius: 4px;
            font-weight: 700;
            letter-spacing: 1.5px;
            transform: rotate(-2deg);
        }
        .hr {
            border-top: 1.5px dashed #d4d4d8;
            margin: 13px 0;
        }
        .row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 4px;
        }
        .row span:last-child { text-align: right; }
        .total {
            font-size: 15px;
            font-weight: 700;
            margin-top: 6px;
        }
        .barcode {
            height: 34px;
            width: 78%;
            margin: 14px auto 6px;
            background: repeating-linear-gradient(
                to right,
                #18181b 0px, #18181b 2px,
                transparent 2px, transparent 4px,
                #18181b 4px, #18181b 6px,
                transparent 6px, transparent 9px,
                #18181b 9px, #18181b 11px,
                transparent 11px, transparent 14px
            );
        }

        @media print {
            body { background: #fff; padding: 0; }
            .top-bar { display: none !important; }
            .sheet-wrap { filter: none; max-width: 100%; }
            #receipt::before, #receipt::after { display: none; }
        }
    </style>
</head>
<body>
    <div class="top-bar">
        <a href="paymongo_success.php?order_id=<?= (int)$order_id ?>" class="btn">← Back</a>
        <button type="button" onclick="saveAsPDF()" class="btn btn-accent">PDF</button>
        <button type="button" onclick="saveAsPNG()" class="btn">PNG</button>
        <a href="receipt.php?order_id=<?= (int)$order_id ?>&download=csv" class="btn">CSV</a>
        <a href="receipt.php?order_id=<?= (int)$order_id ?>&download=txt" class="btn">TXT</a>
        <button type="button" onclick="window.print()" class="btn">Print</button>
    </div>

    <div class="sheet-wrap">
        <div id="receipt">
            <div class="center">
                <div class="logo">HABHAB.</div>
                <div class="bold"><?= htmlspecialchars(strtoupper($storeName), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="muted"><?= htmlspecialchars($storeAddress, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="muted">ELECTRONIC TRANSACTION RECEIPT</div>
                <div class="stamp"><?= htmlspecialchars($paymentStatus, ENT_QUOTES, 'UTF-8') ?></div>
            </div>

            <div class="hr"></div>

            <div class="row"><span class="muted">OR NO.</span><span class="bold"><?= htmlspecialchars($orNumber, ENT_QUOTES, 'UTF-8') ?></span></div>
            <div class="row"><span class="muted">REFERENCE</span><span class="bold"><?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?></span></div>
            <div class="row"><span class="muted">ORDER NO.</span><span>#<?= (int)$order_id ?></span></div>
            <div class="row"><span class="muted">DATE</span><span><?= htmlspecialchars($receiptDate, ENT_QUOTES, 'UTF-8') ?></span></div>
            <div class="row"><span class="muted">CUSTOMER</span><span><?= htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') ?></span></div>
            <div class="row"><span class="muted">METHOD</span><span><?= htmlspecialchars($paymentMethod, ENT_QUOTES, 'UTF-8') ?></span></div>
            <div class="row"><span class="muted">TXN ID</span><span class="muted"><?= htmlspecialchars($txnId, ENT_QUOTES, 'UTF-8') ?></span></div>

            <div class="hr"></div>

            <div class="row bold"><span>ITEM</span><span>AMOUNT</span></div>
            <?php if (!empty($items)): ?>
                <?php foreach ($items as $it):
                    $lineAmt = (float)$it['price'] * (int)$it['quantity'];
                ?>
                    <div class="row">
                        <span><?= (int)$it['quantity'] ?>x <?= htmlspecialchars((string)($it['product_name'] ?? 'Item'), ENT_QUOTES, 'UTF-8') ?></span>
                        <span>₱<?= number_format($lineAmt, 2) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="row">
                    <span>1x Order #<?= (int)$order_id ?></span>
                    <span>₱<?= number_format($subtotal, 2) ?></span>
                </div>
            <?php endif; ?>

            <div class="hr"></div>

            <div class="row"><span>Subtotal</span><span>₱<?= number_format($subtotal, 2) ?></span></div>
            <?php if ($discount > 0): ?>
                <div class="row"><span>Discount</span><span>-₱<?= number_format($discount, 2) ?></span></div>
            <?php endif; ?>
            <?php if ($deliveryFee > 0): ?>
                <div class="row"><span>Delivery Fee</span><span>₱<?= number_format($deliveryFee, 2) ?></span></div>
            <?php endif; ?>
            <div class="row total"><span>TOTAL</span><span>₱<?= number_format($totalAmount, 2) ?></span></div>

            <div class="hr"></div>

            <div class="row muted"><span>VATable Sales</span><span>₱<?= number_format($vatableSales, 2) ?></span></div>
            <div class="row muted"><span>VAT (12%)</span><span>₱<?= number_format($vatAmount, 2) ?></span></div>

            <div class="hr"></div>

            <div class="center">
                <div class="barcode"></div>
                <div class="bold" style="letter-spacing: 2px;"><?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?></div>
                <p class="muted" style="margin-top: 8px;">
                    Thank you for choosing HABHAB!<br>
                    Keep this receipt for order verification.
                </p>
            </div>
        </div>
    </div>

    <script>
        const baseName = <?= json_encode($reference . '-receipt') ?>;

        async function renderReceiptCanvas() {
            const el = document.getElementById('receipt');
            return await html2canvas(el, { scale: 3, backgroundColor: '#ffffff', useCORS: true });
        }

        async function saveAsPNG() {
            const canvas = await renderReceiptCanvas();
            const a = document.createElement('a');
            a.download = baseName + '.png';
            a.href = canvas.toDataURL('image/png');
            a.click();
        }

        async function saveAsPDF() {
            const canvas = await renderReceiptCanvas();
            const { jsPDF } = window.jspdf;
            const widthMm = 80;
            const heightMm = (canvas.height * widthMm) / canvas.width;
            const pdf = new jsPDF({
                orientation: 'portrait',
                unit: 'mm',
                format: [widthMm, heightMm]
            });
            pdf.addImage(canvas.toDataURL('image/png'), 'PNG', 0, 0, widthMm, heightMm);
            pdf.save(baseName + '.pdf');
        }

        window.addEventListener('DOMContentLoaded', () => {
            const fmt = new URLSearchParams(window.location.search).get('download');
            if (fmt === 'pdf') setTimeout(saveAsPDF, 400);
            if (fmt === 'png') setTimeout(saveAsPNG, 400);
        });
    </script>
<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
