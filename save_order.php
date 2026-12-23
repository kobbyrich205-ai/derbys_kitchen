<?php
require 'db.php';
require_once 'auth.php';
$currentUser = require_login();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['csrf_token'], $_SESSION['csrf_token'])
    || !is_string($data['csrf_token'])
    || !hash_equals((string) $_SESSION['csrf_token'], $data['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'The page session expired. Refresh and try again']);
    exit;
}

if (!is_array($data) || empty($data['items']) || !is_array($data['items'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Empty order']);
    exit;
}

try {
    $allowedMethods = ['Cash', 'MoMo', 'Card'];
    $method = $data['payment_method'] ?? 'Cash';
    if (!in_array($method, $allowedMethods, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid payment method']);
        exit;
    }
    $allowedOrderTypes = ['Dine-in', 'Takeaway'];
    $orderType = $data['order_type'] ?? 'Dine-in';
    if (!in_array($orderType, $allowedOrderTypes, true)) {
        $orderType = 'Dine-in';
    }
    $quickNote = trim((string) ($data['quick_note'] ?? ''));
    if (strlen($quickNote) > 255) {
        throw new InvalidArgumentException('Quick note is too long');
    }

    $ids = [];
    foreach ($data['items'] as $item) {
        if (!is_array($item) || !isset($item['id'], $item['qty'])) {
            throw new InvalidArgumentException('Invalid order item');
        }
        $id = filter_var($item['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $qty = filter_var($item['qty'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);
        if ($id === false || $qty === false) {
            throw new InvalidArgumentException('Invalid order item');
        }
        $ids[$id] = ($ids[$id] ?? 0) + $qty;
    }
    if (count($ids) > 100) {
        throw new InvalidArgumentException('Too many different items');
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $menuStmt = $pdo->prepare("SELECT id, name, price FROM menu_items WHERE id IN ($placeholders)");
    $menuStmt->execute(array_keys($ids));
    $menuItems = [];
    foreach ($menuStmt->fetchAll() as $menuItem) {
        $menuItems[(int) $menuItem['id']] = $menuItem;
    }
    if (count($menuItems) !== count($ids)) {
        throw new InvalidArgumentException('One or more menu items are unavailable');
    }

    $totalCents = 0;
    $lineItems = [];
    foreach ($ids as $id => $qty) {
        $priceCents = (int) round(((float) $menuItems[$id]['price']) * 100);
        $subtotalCents = $priceCents * $qty;
        $totalCents += $subtotalCents;
        $lineItems[] = [
            'id' => $id,
            'name' => $menuItems[$id]['name'],
            'qty' => $qty,
            'price_cents' => $priceCents,
            'subtotal_cents' => $subtotalCents
        ];
    }
    if ($totalCents <= 0) {
        throw new InvalidArgumentException('Order total must be greater than zero');
    }

    $paid = filter_var($data['amount_paid'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($paid === false || !is_finite($paid) || $paid < 0) {
        throw new InvalidArgumentException('Invalid amount paid');
    }
    $paidCents = (int) round($paid * 100);
    if ($paidCents < $totalCents) {
        throw new InvalidArgumentException('Amount paid is less than the total bill');
    }

    $total = $totalCents / 100;
    $paid = $paidCents / 100;
    $change = ($paidCents - $totalCents) / 100;

    $pdo->beginTransaction();

    $receiptNo = 'DK-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));

    $stmt = $pdo->prepare("INSERT INTO orders (receipt_no, total_amount, amount_paid, change_due, payment_method, order_type, quick_note, cashier_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$receiptNo, $total, $paid, $change, $method, $orderType, $quickNote !== '' ? $quickNote : null, $currentUser['id']]);
    $orderId = $pdo->lastInsertId();

    $itemStmt = $pdo->prepare("INSERT INTO order_items (order_id, menu_item_id, item_name, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($lineItems as $item) {
        $itemStmt->execute([
            $orderId,
            $item['id'],
            $item['name'],
            $item['qty'],
            $item['price_cents'] / 100,
            $item['subtotal_cents'] / 100
        ]);
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'order_id' => $orderId]);
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to save order']);
}
?>