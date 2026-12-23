<?php
require 'db.php';
require_once 'auth.php';
$currentUser = require_admin();
$saleMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'void') {
    if (!verify_csrf()) {
        http_response_code(403);
        $saleMessage = 'The page session expired. Please try again.';
    } else {
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($orderId === false) {
            $saleMessage = 'Invalid order.';
        } elseif ($reason === '' || strlen($reason) > 255) {
            $saleMessage = 'Enter a void reason (maximum 255 characters).';
        } else {
            $stmt = $pdo->prepare("UPDATE orders SET voided_at = NOW(), voided_by = ?, void_reason = ? WHERE id = ? AND voided_at IS NULL");
            $stmt->execute([$currentUser['id'], $reason, $orderId]);
            $saleMessage = $stmt->rowCount() > 0 ? 'Order voided successfully.' : 'Order is already voided or could not be found.';
        }
    }
}

$date = $_GET['date'] ?? date('Y-m-d');
$validDate = false;
if (is_string($date)) {
    $dateTime = DateTime::createFromFormat('!Y-m-d', $date);
    $validDate = $dateTime && $dateTime->format('Y-m-d') === $date;
}
if (!$validDate) {
    $date = date('Y-m-d');
}

$stmt = $pdo->prepare("
    SELECT o.*, u.full_name AS cashier_name
    FROM orders o
    LEFT JOIN users u ON u.id = o.cashier_id
    WHERE DATE(o.created_at) = ?
    ORDER BY o.created_at DESC
");
$stmt->execute([$date]);
$orders = $stmt->fetchAll();

$summaryStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS order_count,
        COALESCE(SUM(total_amount), 0) AS total_revenue,
        COALESCE(AVG(total_amount), 0) AS average_order
    FROM orders
    WHERE DATE(created_at) = ? AND voided_at IS NULL
");
$summaryStmt->execute([$date]);
$summary = $summaryStmt->fetch();
$totalRevenue = (float) $summary['total_revenue'];
$totalOrders = (int) $summary['order_count'];
$averageOrder = (float) $summary['average_order'];

$itemStmt = $pdo->prepare("
    SELECT COALESCE(SUM(oi.quantity), 0) AS items_sold
    FROM order_items oi
    INNER JOIN orders o ON o.id = oi.order_id
    WHERE DATE(o.created_at) = ? AND o.voided_at IS NULL
");
$itemStmt->execute([$date]);
$itemsSold = (int) $itemStmt->fetchColumn();

$methodStmt = $pdo->prepare("
    SELECT payment_method, SUM(total_amount) AS method_total
    FROM orders
    WHERE DATE(created_at) = ? AND voided_at IS NULL
    GROUP BY payment_method
    ORDER BY payment_method
");
$methodStmt->execute([$date]);
$paymentTotals = [];
foreach ($methodStmt->fetchAll() as $row) {
    $method = $row['payment_method'] ?: 'Other';
    $paymentTotals[$method] = (float) $row['method_total'];
}
$typeStmt = $pdo->prepare("
    SELECT order_type, COUNT(*) AS order_count, SUM(total_amount) AS type_total
    FROM orders
    WHERE DATE(created_at) = ? AND voided_at IS NULL
    GROUP BY order_type
");
$typeStmt->execute([$date]);
$orderTypes = $typeStmt->fetchAll();

$cashierStmt = $pdo->prepare("
    SELECT u.full_name, COUNT(o.id) AS order_count, COALESCE(SUM(o.total_amount), 0) AS cashier_total
    FROM orders o
    LEFT JOIN users u ON u.id = o.cashier_id
    WHERE DATE(o.created_at) = ? AND o.voided_at IS NULL
    GROUP BY u.id, u.full_name
    ORDER BY u.full_name
");
$cashierStmt->execute([$date]);
$cashierTotals = $cashierStmt->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales-' . $date . '.csv"');
    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");
    $safeCsvValue = static function ($value): string {
        $value = (string) $value;
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    };
    fputcsv($output, ['Receipt', 'Date', 'Time', 'Order Type', 'Payment Method', 'Amount Paid', 'Change Due', 'Cashier', 'Status', 'Note', 'Total']);
    foreach ($orders as $order) {
        if (!empty($order['voided_at'])) continue;
        fputcsv($output, [
            $safeCsvValue($order['receipt_no']),
            date('Y-m-d', strtotime($order['created_at'])),
            date('h:i A', strtotime($order['created_at'])),
            $safeCsvValue($order['order_type'] ?? 'Dine-in'),
            $safeCsvValue($order['payment_method']),
            $order['amount_paid'],
            $order['change_due'],
            $safeCsvValue($order['cashier_name'] ?? 'Unknown'),
            'Active',
            $safeCsvValue($order['quick_note'] ?? ''),
            $order['total_amount']
        ]);
    }
    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derby's Kitchen | Daily Sales</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bg-light">

<nav class="navbar navbar-dark pos-navbar px-3 mb-4">
    <span class="navbar-brand fw-bold">📊 Daily Sales</span>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-light btn-sm" onclick="history.back()" aria-label="Go back">← Back</button>
        <a href="index.php" class="btn pos-nav-active btn-sm">POS / Order</a>
        <a href="menu.php" class="btn btn-dark btn-sm">📝 Menu</a>
        <a href="users.php" class="btn btn-dark btn-sm">👤 Users</a>
        <?= profile_dropdown($currentUser) ?>
    </div>
</nav>

<div class="container">
    <div class="mb-3">
        <h1 class="h4 mb-1">Sales for <?= htmlspecialchars(date('l, d M Y', strtotime($date))) ?></h1>
        <p class="text-muted mb-0">Summary and completed orders for the selected date.</p>
    </div>
    <?php if ($saleMessage !== ''): ?>
        <div class="alert <?= str_contains(strtolower($saleMessage), 'success') ? 'alert-success' : 'alert-warning' ?>">
            <?= htmlspecialchars($saleMessage) ?>
        </div>
    <?php endif; ?>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
        <form class="d-flex flex-wrap align-items-end gap-2">
            <div>
                <label class="form-label small fw-bold" for="sales-date">Select Date</label>
                <input id="sales-date" type="date" name="date" class="form-control" value="<?= htmlspecialchars($date) ?>">
            </div>
            <button type="submit" class="btn btn-primary">View</button>
        </form>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="sales.php?date=<?= date('Y-m-d', strtotime('-1 day', strtotime($date))) ?>">Previous Day</a>
            <a class="btn btn-outline-secondary btn-sm" href="sales.php?date=<?= date('Y-m-d') ?>">Today</a>
            <a class="btn btn-outline-success btn-sm" href="sales.php?date=<?= urlencode($date) ?>&export=csv">Export CSV</a>
            <button type="button" class="btn btn-dark btn-sm" onclick="window.print()">Print</button>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-success shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted">Total Revenue</h6>
                    <h2 class="text-success fw-bold mb-0">GH₵ <?= number_format($totalRevenue, 2) ?></h2>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-primary shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted">Orders Completed</h6>
                    <h2 class="text-primary fw-bold mb-0"><?= $totalOrders ?></h2>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-warning shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted" title="Total revenue divided by completed orders">Average Order</h6>
                    <h2 class="text-warning fw-bold mb-0">GH₵ <?= number_format($averageOrder, 2) ?></h2>
                    <small class="text-muted">Revenue ÷ completed orders</small>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-dark shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted">Items Sold</h6>
                    <h2 class="text-dark fw-bold mb-0"><?= $itemsSold ?></h2>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($paymentTotals)): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <h6 class="fw-bold mb-3">Sales by Payment Method</h6>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($paymentTotals as $method => $amount): ?>
                        <span class="badge rounded-pill text-bg-light border px-3 py-2">
                            <?= htmlspecialchars($method) ?>: <strong>GH₵ <?= number_format($amount, 2) ?></strong>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($orderTypes)): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <h6 class="fw-bold mb-3">Orders by Service Type</h6>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($orderTypes as $type): ?>
                        <span class="badge rounded-pill text-bg-light border px-3 py-2">
                            <?= htmlspecialchars($type['order_type'] ?: 'Dine-in') ?>:
                            <strong><?= (int) $type['order_count'] ?> orders</strong>
                            · <strong>GH₵ <?= number_format((float) $type['type_total'], 2) ?></strong>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($cashierTotals)): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <h6 class="fw-bold mb-3">Sales by Cashier</h6>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($cashierTotals as $cashier): ?>
                        <span class="badge rounded-pill text-bg-light border px-3 py-2">
                            <?= htmlspecialchars($cashier['full_name'] ?: 'Unknown cashier') ?>:
                            <strong><?= (int) $cashier['order_count'] ?> orders</strong>
                            · <strong>GH₵ <?= number_format((float) $cashier['cashier_total'], 2) ?></strong>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm report-card">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 justify-content-between mb-3 no-print">
                <label for="sales-search" class="visually-hidden">Search sales</label>
                <input id="sales-search" type="search" class="form-control" style="max-width:320px" placeholder="Search receipt, cashier, or payment...">
                <select id="sales-status-filter" class="form-select" style="max-width:180px" aria-label="Filter by status">
                    <option value="all">All statuses</option>
                    <option value="active">Active</option>
                    <option value="voided">Voided</option>
                </select>
            </div>
            <div class="table-responsive">
            <table class="table table-striped table-hover mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Receipt No.</th>
                        <th>Time</th>
                        <th>Type</th>
                        <th>Method</th>
                        <th>Cashier</th>
                        <th>Status</th>
                        <th>Total (GH₵)</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No sales recorded for this date.</td></tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td class="fw-bold"><?= htmlspecialchars($order['receipt_no']) ?></td>
                                <td><?= date('h:i A', strtotime($order['created_at'])) ?></td>
                                <td><?= htmlspecialchars($order['order_type'] ?? 'Dine-in') ?></td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($order['payment_method']) ?></span></td>
                                <td><?= htmlspecialchars($order['cashier_name'] ?: 'Unknown') ?></td>
                                <td>
                                    <?php if ($order['voided_at']): ?>
                                        <span class="badge text-bg-danger">Voided</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-success">Active</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold text-success"><?= number_format($order['total_amount'], 2) ?></td>
                                <td>
                                    <a href="receipt.php?id=<?= (int) $order['id'] ?>" target="_blank" class="btn btn-sm btn-outline-dark">Reprint</a>
                                    <?php if (!$order['voided_at']): ?>
                                        <form method="post" class="d-inline" onsubmit="const reason=prompt('Enter a reason for voiding this order:'); if(!reason) return false; this.elements.reason.value=reason; return confirm('Void this order? This cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="void">
                                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                            <input type="hidden" name="reason" value="Voided by administrator">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Void</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($orders)): ?>
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="6" class="text-end">Daily Total</th>
                            <th class="text-success">GH₵ <?= number_format($totalRevenue, 2) ?></th>
                            <th></th>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const search = document.getElementById('sales-search');
    const status = document.getElementById('sales-status-filter');
    const rows = Array.from(document.querySelectorAll('.report-card tbody tr'));

    function filterSales() {
        const term = (search?.value || '').trim().toLowerCase();
        const statusValue = status?.value || 'all';
        let visible = 0;
        rows.forEach(row => {
            if (!row.querySelector('td')) return;
            const text = row.textContent.toLowerCase();
            const rowStatus = text.includes('voided') ? 'voided' : 'active';
            const matches = (!term || text.includes(term)) && (statusValue === 'all' || rowStatus === statusValue);
            row.hidden = !matches;
            if (matches) visible++;
        });
    }

    search?.addEventListener('input', filterSales);
    status?.addEventListener('change', filterSales);
});
</script>
</body>
</html>