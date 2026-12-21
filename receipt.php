<?php
require 'db.php';
require_once 'auth.php';
require_login();
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    http_response_code(400);
    die("Invalid receipt.");
}

$stmt = $pdo->prepare("
    SELECT o.*, u.full_name AS cashier_name
    FROM orders o
    LEFT JOIN users u ON u.id = o.cashier_id
    WHERE o.id = ?
");
$stmt->execute([$id]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    die("Receipt not found.");
}

$itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt <?= htmlspecialchars($order['receipt_no']) ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body onload="window.print()">

<div class="receipt-container">
    <div style="text-align: center;">
        <h3 style="margin: 0;">DERBY'S KITCHEN</h3>
        <p style="margin: 2px 0;">Santasi - Ampatia, Kumasi</p>
        <p style="margin: 2px 0;">Local & Continental Dishes</p>
        <hr style="border-top: 1px dashed #000;">
        <p style="margin: 2px 0;"><strong>Receipt:</strong> <?= htmlspecialchars($order['receipt_no']) ?></p>
        <p style="margin: 2px 0;"><strong>Date:</strong> <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></p>
        <p style="margin: 2px 0;"><strong>Type:</strong> <?= htmlspecialchars($order['order_type'] ?? 'Dine-in') ?></p>
        <p style="margin: 2px 0;"><strong>Cashier:</strong> <?= htmlspecialchars($order['cashier_name'] ?: 'Unknown Cashier') ?></p>
        <?php if (!empty($order['voided_at'])): ?>
            <p style="margin: 2px 0; color:#b91c1c;"><strong>VOIDED RECEIPT</strong></p>
        <?php endif; ?>
        <?php if (!empty($order['quick_note'])): ?>
            <p style="margin: 2px 0;"><strong>Note:</strong> <?= htmlspecialchars($order['quick_note']) ?></p>
        <?php endif; ?>
        <hr style="border-top: 1px dashed #000;">
    </div>

    <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
        <thead>
            <tr>
                <th style="text-align: left;">Item</th>
                <th style="text-align: center;">Qty</th>
                <th style="text-align: right;">Amt</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= htmlspecialchars($item['item_name']) ?></td>
                    <td style="text-align: center;"><?= $item['quantity'] ?></td>
                    <td style="text-align: right;"><?= number_format($item['subtotal'], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <hr style="border-top: 1px dashed #000;">
    <p style="display:flex; justify-content:space-between; margin:3px 0;"><strong>TOTAL:</strong> <strong>GH₵ <?= number_format($order['total_amount'], 2) ?></strong></p>
    <p style="display:flex; justify-content:space-between; margin:3px 0;"><span>Paid (<?= htmlspecialchars($order['payment_method']) ?>):</span> <span>GH₵ <?= number_format($order['amount_paid'], 2) ?></span></p>
    <p style="display:flex; justify-content:space-between; margin:3px 0;"><span>Change:</span> <span>GH₵ <?= number_format($order['change_due'], 2) ?></span></p>
    <hr style="border-top: 1px dashed #000;">

    <p style="text-align: center; margin-top: 10px;">Thank you for dining with us!<br>Please come again.</p>
</div>

<div class="no-print" style="text-align:center; margin-top:15px;">
    <button onclick="window.print()">Print Again</button>
    <button onclick="window.close()">Close</button>
</div>

</body>
</html>