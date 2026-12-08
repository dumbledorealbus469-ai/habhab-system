<?php
session_start();
require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['admin']);

$orders = [];
$error = '';

try {
    $stmt = $pdo->query("SELECT * FROM orders ORDER BY id DESC");
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Admin order list failed: ' . $e->getMessage());
    $error = "Unable to load orders right now. Please try again later.";
}

$status_labels = [
    'pending'          => 'Pending',
    'confirmed'        => 'Confirmed',
    'preparing'        => 'Preparing',
    'ready_for_pickup' => 'Ready for Pickup',
    'out_for_delivery' => 'Out for Delivery',
    'delivered'        => 'Delivered',
    'cancelled'        => 'Cancelled'
];

$total_orders = count($orders);
$pending = 0;
$processing = 0;
$delivered = 0;
$cancelled = 0;

foreach ($orders as $order) {
    $s = isset($order['status']) ? $order['status'] : '';
    switch ($s) {
        case 'pending':
            $pending++;
            break;
        case 'confirmed':
        case 'preparing':
        case 'ready_for_pickup':
        case 'out_for_delivery':
            $processing++;
            break;
        case 'delivered':
            $delivered++;
            break;
        case 'cancelled':
            $cancelled++;
            break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>All Orders | HABHAB Admin</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body {
    font-family: 'Inter', sans-serif;
    background: #0b0b0b;
    color: #f5f5f5;
    min-height: 100vh;
    padding: 20px;
}
.container {
    width: 94%;
    max-width: 1350px;
    margin: 0 auto;
}
.page-header {
    background: linear-gradient(120deg, #191919, #101010);
    border: 1px solid #303030;
    border-radius: 16px;
    padding: 25px;
    margin-bottom: 25px;
}
.page-header h1 { font-size: 28px; margin-bottom: 8px; }
.page-header h1 span { color: #888; }
.page-header p { color: #888; font-size: 14px; }
.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}
.stat-card {
    background: #151515;
    border: 1px solid #292929;
    border-radius: 12px;
    padding: 18px;
    transition: transform 0.2s;
}
.stat-card:hover { transform: translateY(-2px); }
.stat-card small { color: #888; font-size: 12px; text-transform: uppercase; display: block; margin-bottom: 5px; }
.stat-card h2 { font-size: 26px; }
.toolbar {
    background: #151515;
    border: 1px solid #292929;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}
.toolbar-title { font-size: 15px; font-weight: 600; }
.search-box { position: relative; flex: 1; min-width: 250px; }
.search-box i {
    position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #777;
}
.search-box input {
    width: 100%; padding: 10px 12px 10px 38px;
    background: #222; border: 1px solid #333; border-radius: 8px;
    color: #fff; font-size: 14px;
}
.filter-select {
    padding: 10px 12px; background: #222; border: 1px solid #333;
    border-radius: 8px; color: #fff; font-size: 14px; cursor: pointer;
}
.orders-list { margin-top: 20px; }
.order-card {
    background: #151515;
    border: 1px solid #292929;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 15px;
    transition: border-color 0.2s;
}
.order-card:hover { border-color: #444; }
.order-header {
    display: flex; justify-content: space-between; align-items: flex-start;
    margin-bottom: 15px; flex-wrap: wrap; gap: 10px;
}
.order-id { font-size: 18px; font-weight: 700; }
.status-badge {
    padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 600; text-transform: uppercase;
}
.status-pending { background: #3b3319; color: #f0d060; border: 1px solid #5a4d20; }
.status-confirmed { background: #192b3b; color: #8ac4f0; border: 1px solid #2a4560; }
.status-preparing { background: #2b193b; color: #d0a8f0; border: 1px solid #452a60; }
.status-ready_for_pickup { background: #193b2b; color: #a8f0c8; border: 1px solid #2a6045; }
.status-out_for_delivery { background: #3b2b19; color: #f0c890; border: 1px solid #60452a; }
.status-delivered { background: #193b25; color: #8cf0a8; border: 1px solid #2a6035; }
.status-cancelled { background: #3b1919; color: #f08c8c; border: 1px solid #602a2a; }
.order-details {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;
    padding-top: 15px; border-top: 1px solid #292929;
}
.detail-item small { color: #777; font-size: 11px; text-transform: uppercase; display: block; margin-bottom: 4px; }
.detail-item span { font-size: 14px; color: #ddd; }
.detail-item .amount { color: #fff; font-weight: 700; font-size: 16px; }
.empty-state { text-align: center; padding: 60px 20px; color: #666; }
.empty-state i { font-size: 48px; color: #333; margin-bottom: 15px; }
.no-results { display: none; text-align: center; padding: 40px; color: #888; }
</style>
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container">

    <?php if ($error): ?>
        <div style="background:#301b1b; border:1px solid #713d3d; color:#f1b4b4; padding:15px; border-radius:8px; margin-bottom:20px;">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <div class="page-header">
        <h1>Order <span>Command Center</span></h1>
        <p>Monitor every franchise transaction in one place.</p>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <small>Total Orders</small>
            <h2><?php echo $total_orders; ?></h2>
        </div>
        <div class="stat-card">
            <small>Pending</small>
            <h2><?php echo $pending; ?></h2>
        </div>
        <div class="stat-card">
            <small>Processing</small>
            <h2><?php echo $processing; ?></h2>
        </div>
        <div class="stat-card">
            <small>Delivered</small>
            <h2><?php echo $delivered; ?></h2>
        </div>
    </div>

    <div class="toolbar">
        <div class="toolbar-title">📋 All Orders</div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="orderSearch" placeholder="Search orders...">
            </div>
            <select class="filter-select" id="statusFilter">
                <option value="all">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="confirmed">Confirmed</option>
                <option value="preparing">Preparing</option>
                <option value="ready_for_pickup">Ready for Pickup</option>
                <option value="out_for_delivery">Out for Delivery</option>
                <option value="delivered">Delivered</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>
    </div>

    <div class="orders-list" id="ordersList">
        <?php if (empty($orders)): ?>
            <div class="empty-state">
                <i class="fa-solid fa-inbox"></i>
                <h3>No Orders Yet</h3>
                <p>There are no orders in the database yet.</p>
            </div>
        <?php else: ?>
            <?php foreach ($orders as $o): 
                $status = isset($o['status']) ? $o['status'] : 'pending';
                $status_text = isset($status_labels[$status]) ? $status_labels[$status] : ucfirst(str_replace('_', ' ', $status));
                $order_date = '';
                if (!empty($o['ordered_at'])) {
                    $order_date = date('F j, Y g:i A', strtotime($o['ordered_at']));
                } elseif (!empty($o['created_at'])) {
                    $order_date = date('F j, Y g:i A', strtotime($o['created_at']));
                } else {
                    $order_date = 'N/A';
                }
                $search_data = 'Order #' . $o['id'] . ' ' . $status_text . ' ' . (isset($o['delivery_address']) ? $o['delivery_address'] : '');
            ?>
                <div class="order-card" data-search="<?php echo htmlspecialchars(strtolower($search_data)); ?>" data-status="<?php echo htmlspecialchars($status); ?>">
                    <div class="order-header">
                        <div class="order-id">ORDER #<?php echo isset($o['id']) ? htmlspecialchars($o['id']) : 'N/A'; ?></div>
                        <span class="status-badge status-<?php echo htmlspecialchars($status); ?>">
                            <?php echo htmlspecialchars($status_text); ?>
                        </span>
                    </div>
                    <div class="order-details">
                        <div class="detail-item">
                            <small>Total Amount</small>
                            <span class="amount">₱<?php echo isset($o['total_amount']) ? number_format((float)$o['total_amount'], 2) : '0.00'; ?></span>
                        </div>
                        <div class="detail-item">
                            <small>Payment Method</small>
                            <span><?php echo isset($o['payment_method']) ? strtoupper(htmlspecialchars($o['payment_method'])) : 'N/A'; ?></span>
                        </div>
                        <div class="detail-item">
                            <small>Date Ordered</small>
                            <span><?php echo $order_date; ?></span>
                        </div>
                        <div class="detail-item" style="grid-column: 1 / -1;">
                            <small>Delivery Address</small>
                            <span><i class="fa-solid fa-location-dot" style="color:#666; margin-right:6px;"></i>
                            <?php echo isset($o['delivery_address']) ? htmlspecialchars($o['delivery_address']) : 'No address provided'; ?></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            <div class="no-results" id="noResults">
                <i class="fa-solid fa-magnifying-glass" style="font-size:32px; color:#444; margin-bottom:10px;"></i>
                <p>No orders match your search or filter.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
const searchInput = document.getElementById('orderSearch');
const statusFilter = document.getElementById('statusFilter');
const orderCards = document.querySelectorAll('.order-card');
const noResults = document.getElementById('noResults');

function filterOrders() {
    const searchValue = searchInput.value.toLowerCase().trim();
    const selectedStatus = statusFilter.value;
    let visibleCount = 0;

    orderCards.forEach(function(card) {
        const searchData = card.getAttribute('data-search') || '';
        const cardStatus = card.getAttribute('data-status') || '';
        const matchesSearch = searchData.indexOf(searchValue) !== -1;
        const matchesStatus = selectedStatus === 'all' || cardStatus === selectedStatus;

        if (matchesSearch && matchesStatus) {
            card.style.display = '';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    if (noResults) {
        noResults.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

searchInput.addEventListener('input', filterOrders);
statusFilter.addEventListener('change', filterOrders);
</script>

</body>
</html>
