<?php
require 'db.php';
require_once 'auth.php';
$currentUser = require_login();
$items = $pdo->query("SELECT * FROM menu_items ORDER BY category, name")->fetchAll();
$categories = array_unique(array_column($items, 'category'));
$todayOrders = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE() AND voided_at IS NULL")->fetchColumn();
$csrfToken = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derby's Kitchen | POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<nav class="navbar navbar-dark pos-navbar px-3 mb-3">
    <div class="brand-block">
        <div class="brand-mark" aria-hidden="true">🍽</div>
        <div>
            <span class="navbar-brand fw-bold mb-0">Derby's Kitchen</span>
            <small class="d-block text-warning">Santasi-Ampatia, Kumasi • POS System</small>
        </div>
    </div>
    <div class="pos-nav-links d-flex align-items-center gap-2">
        <a href="index.php" class="btn pos-nav-active btn-sm" aria-current="page">POS / Order</a>
        <?php if ($currentUser['role'] === 'Admin'): ?>
            <a href="sales.php" class="btn btn-dark btn-sm">📊 Daily Sales <span class="badge bg-warning text-dark ms-1"><?= $todayOrders ?></span></a>
            <a href="menu.php" class="btn btn-dark btn-sm">📝 Menu</a>
        <?php endif; ?>
        <?php if ($currentUser['role'] === 'Admin'): ?>
            <a href="users.php" class="btn btn-dark btn-sm">👤 Users</a>
        <?php endif; ?>
        <?= profile_dropdown($currentUser) ?>
        <div class="live-clock text-end d-none d-md-block">
            <strong id="live-time">--:--:-- --</strong>
            <small id="live-date" class="d-block text-light">Loading date...</small>
        </div>
    </div>
</nav>

<div class="container-fluid px-3">
    <div class="row g-3">
        <!-- Menu Section -->
        <div class="col-lg-8">
            <div class="mb-3">
                <label for="menu-search" class="visually-hidden">Search menu</label>
                <div class="search-wrap">
                    <span aria-hidden="true">⌕</span>
                    <input id="menu-search" type="search" class="form-control" placeholder="Search for a dish... (Press /)" autocomplete="off">
                </div>
            </div>
            <div class="mb-3 d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-dark btn-sm filter-btn active" data-category="all">All Items</button>
                <?php foreach ($categories as $cat): ?>
                    <button type="button" class="btn btn-outline-dark btn-sm filter-btn" data-category="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($cat) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="row g-2" id="menu-grid">
                <?php foreach ($items as $item): ?>
                    <div class="col-6 col-md-4 col-xl-3 menu-item" data-category="<?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?>">
                        <div class="card menu-card h-100 p-2" role="button" tabindex="0" onclick="addToCart(<?= (int) $item['id'] ?>)" onkeydown="if(event.key==='Enter'||event.key===' ') { event.preventDefault(); addToCart(<?= (int) $item['id'] ?>); }">
                            <div class="card-body p-2 d-flex flex-column justify-content-between">
                                <div>
                                    <span class="badge bg-secondary mb-1" style="font-size: 0.7rem;"><?= htmlspecialchars($item['category']) ?></span>
                                    <h6 class="card-title mb-2 fw-semibold"><?= htmlspecialchars($item['name']) ?></h6>
                                </div>
                                <div class="d-flex justify-content-between align-items-end">
                                    <div class="text-success fw-bold fs-5">GH₵ <?= number_format($item['price'], 2) ?></div>
                                    <button type="button" class="btn menu-add-btn" aria-label="Add <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?> to order" onclick="event.stopPropagation(); addToCart(<?= (int) $item['id'] ?>)">+</button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div id="no-menu-results" class="text-center text-muted py-5 d-none">No dishes match your search.</div>
        </div>

        <!-- Cart / Checkout Section -->
        <div class="col-lg-4">
            <div class="card shadow-sm cart-panel">
                <div class="card-header bg-warning text-dark fw-bold d-flex justify-content-between align-items-center">
                    <span>Current Order <span id="cart-count" class="badge bg-dark ms-1">0</span></span>
                    <div class="order-type-toggle" role="group" aria-label="Order type">
                        <button type="button" class="order-type-btn active" data-order-type="Dine-in">Dine-in</button>
                        <button type="button" class="order-type-btn" data-order-type="Takeaway">Takeaway</button>
                    </div>
                </div>
                <div class="card-body">
                    <button type="button" id="clear-cart-btn" class="btn btn-sm btn-outline-secondary mb-2" onclick="clearCart()">Clear Cart</button>
                    <div id="cart-items" class="mb-3" style="min-height: 150px;">
                        <p class="text-muted text-center mt-4">Tap a dish to add to order.</p>
                    </div>

                    <input id="quick-note" type="text" maxlength="255" class="form-control mb-3" placeholder="Quick note (e.g. No pepper, extra soup...)">

                    <hr>
                    <div class="d-flex justify-content-between fs-5 fw-bold mb-3">
                        <span>Total Due:</span>
                        <span class="text-success">GH₵ <span id="cart-total">0.00</span></span>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-bold">Payment Method</label>
                        <div id="payment-method" class="payment-methods" role="group" aria-label="Payment method">
                            <button type="button" class="payment-btn active" data-method="Cash">Cash</button>
                            <button type="button" class="payment-btn" data-method="MoMo">MoMo</button>
                            <button type="button" class="payment-btn" data-method="Card">Card</button>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-bold" for="amount-paid">Cash Received</label>
                        <div class="cash-input-wrap">
                            <span>GH₵</span>
                            <input type="number" id="amount-paid" class="form-control" step="0.01" min="0" inputmode="decimal" placeholder="0.00" oninput="calculateChange()">
                        </div>
                        <div id="quick-cash" class="d-flex flex-wrap gap-1 mt-2">
                            <button type="button" class="btn btn-sm btn-light border cash-shortcut" data-cash="20">20</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary cash-shortcut" data-cash="50">GH₵ 50</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary cash-shortcut" data-cash="100">GH₵ 100</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary cash-shortcut" data-cash="200">GH₵ 200</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setExactPayment()">Exact</button>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between fw-bold mb-3">
                        <span>Change Due:</span>
                        <span class="text-danger">GH₵ <span id="change-due">0.00</span></span>
                    </div>

                    <button id="checkout-btn" class="btn btn-success w-100 fw-bold py-2" onclick="completeOrder()" disabled>
                        Complete Order & Print Receipt
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="toast" class="toast align-items-center text-bg-success border-0 position-fixed bottom-0 end-0 m-3" role="status" aria-live="polite">
    <div class="d-flex">
        <div id="toast-message" class="toast-body">Order saved successfully.</div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
const menuItems = <?= json_encode(array_reduce($items, static function (array $map, array $item): array {
    $map[(int) $item['id']] = [
        'id' => (int) $item['id'],
        'name' => $item['name'],
        'price' => (float) $item['price']
    ];
    return $map;
}, []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
let cart = [];
let checkoutInProgress = false;
let activeCategory = 'all';
let selectedPaymentMethod = 'Cash';
let selectedOrderType = 'Dine-in';
const csrfToken = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const cartStorageKey = 'derbys-kitchen-cart';

function updateLiveClock() {
    const now = new Date();
    document.getElementById('live-time').textContent = now.toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit'
    });
    document.getElementById('live-date').textContent = now.toLocaleDateString([], {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric'
    });
}
updateLiveClock();
setInterval(updateLiveClock, 1000);
restoreCart();
renderCart();

document.querySelectorAll('.order-type-btn').forEach(button => {
    button.addEventListener('click', () => {
        document.querySelectorAll('.order-type-btn').forEach(item => item.classList.remove('active'));
        button.classList.add('active');
        selectedOrderType = button.dataset.orderType;
        persistCart();
    });
});

document.querySelectorAll('.payment-btn').forEach(button => {
    button.addEventListener('click', () => {
        document.querySelectorAll('.payment-btn').forEach(item => item.classList.remove('active'));
        button.classList.add('active');
        selectedPaymentMethod = button.dataset.method;
        const amountPaid = document.getElementById('amount-paid');
        if (selectedPaymentMethod !== 'Cash') {
            amountPaid.disabled = true;
            setExactPayment();
        } else {
            amountPaid.disabled = false;
        }
        persistCart();
        calculateChange();
    });
});

document.querySelectorAll('.filter-btn').forEach(button => {
    button.addEventListener('click', () => {
        filterMenu(button.dataset.category || 'all', button);
    });
});
document.querySelectorAll('.cash-shortcut').forEach(button => {
    button.addEventListener('click', () => {
        document.getElementById('amount-paid').value = button.dataset.cash;
        calculateChange();
    });
});
document.getElementById('menu-search').addEventListener('input', applyMenuFilters);
document.getElementById('payment-method').addEventListener('change', calculateChange);
document.getElementById('quick-note').addEventListener('input', persistCart);

document.addEventListener('keydown', event => {
    if (event.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
        event.preventDefault();
        document.getElementById('menu-search').focus();
    }
    if (event.key === 'Escape' && document.activeElement === document.getElementById('menu-search')) {
        document.getElementById('menu-search').value = '';
        applyMenuFilters();
    }
});

function filterMenu(category, btn) {
    activeCategory = category;
    document.querySelectorAll('.filter-btn').forEach(b => b.classList.replace('btn-dark', 'btn-outline-dark'));
    btn.classList.replace('btn-outline-dark', 'btn-dark');
    applyMenuFilters();
}

function applyMenuFilters() {
    const search = document.getElementById('menu-search').value.trim().toLowerCase();
    let visibleCount = 0;
    document.querySelectorAll('.menu-item').forEach(card => {
        const name = card.textContent.toLowerCase();
        const categoryMatches = activeCategory === 'all' || card.dataset.category === activeCategory;
        const searchMatches = search === '' || name.includes(search);
        const visible = categoryMatches && searchMatches;
        card.style.display = visible ? 'block' : 'none';
        if (visible) visibleCount++;
    });
    document.getElementById('no-menu-results').classList.toggle('d-none', visibleCount > 0);
}

function persistCart() {
    if (cart.length === 0) {
        localStorage.removeItem(cartStorageKey);
        return;
    }
    try {
        localStorage.setItem(cartStorageKey, JSON.stringify({
            cart,
            orderType: selectedOrderType,
            paymentMethod: selectedPaymentMethod,
            quickNote: document.getElementById('quick-note').value
        }));
    } catch (_) {}
}

function restoreCart() {
    try {
        const saved = JSON.parse(localStorage.getItem(cartStorageKey) || 'null');
        if (!saved || !Array.isArray(saved.cart)) return;
        cart = saved.cart.filter(item =>
            menuItems[Number(item.id)] &&
            Number.isInteger(Number(item.qty)) &&
            Number(item.qty) > 0
        ).map(item => ({
            id: Number(item.id),
            name: menuItems[Number(item.id)].name,
            price: Number(menuItems[Number(item.id)].price),
            qty: Math.min(Number(item.qty), 999)
        }));
        if (['Dine-in', 'Takeaway'].includes(saved.orderType)) {
            selectedOrderType = saved.orderType;
            document.querySelectorAll('.order-type-btn').forEach(button =>
                button.classList.toggle('active', button.dataset.orderType === selectedOrderType)
            );
        }
        if (['Cash', 'MoMo', 'Card'].includes(saved.paymentMethod)) {
            selectedPaymentMethod = saved.paymentMethod;
            document.querySelectorAll('.payment-btn').forEach(button =>
                button.classList.toggle('active', button.dataset.method === selectedPaymentMethod)
            );
        }
        document.getElementById('quick-note').value = typeof saved.quickNote === 'string' ? saved.quickNote : '';
    } catch (_) {
        localStorage.removeItem(cartStorageKey);
    }
}

function addToCart(itemId) {
    const item = menuItems[Number(itemId)];
    if (!item) return;
    const existing = cart.find(i => i.id === item.id);
    if (existing) {
        existing.qty++;
    } else {
        cart.push({ id: item.id, name: item.name, price: parseFloat(item.price), qty: 1 });
    }
    renderCart();
}

function updateQty(id, delta) {
    const item = cart.find(i => i.id == id);
    if (!item) return;
    item.qty += delta;
    if (item.qty <= 0) {
        cart = cart.filter(i => i.id != id);
    }
    renderCart();
}

function clearCart(confirmFirst = true) {
    if (confirmFirst && cart.length > 0 && !window.confirm('Clear all items from the current order?')) return;
    cart = [];
    document.getElementById('amount-paid').value = '';
    document.getElementById('quick-note').value = '';
    localStorage.removeItem(cartStorageKey);
    renderCart();
}

function renderCart() {
    persistCart();
    const container = document.getElementById('cart-items');
    const itemCount = cart.reduce((count, item) => count + item.qty, 0);
    document.getElementById('cart-count').textContent = itemCount;
    if (cart.length === 0) {
        container.replaceChildren();
        const empty = document.createElement('p');
        empty.className = 'text-muted text-center mt-4';
        empty.textContent = 'Tap a dish to add to order.';
        container.appendChild(empty);
        document.getElementById('cart-total').textContent = '0.00';
        document.getElementById('change-due').textContent = '0.00';
        document.getElementById('checkout-btn').disabled = true;
        return;
    }

    let total = 0;
    container.replaceChildren();
    cart.forEach(item => {
        const sub = item.price * item.qty;
        total += sub;
        const row = document.createElement('div');
        row.className = 'd-flex justify-content-between align-items-center mb-2 pb-2 border-bottom';

        const details = document.createElement('div');
        details.style.maxWidth = '55%';
        const name = document.createElement('div');
        name.className = 'small fw-bold';
        name.textContent = item.name;
        const price = document.createElement('div');
        price.className = 'text-muted';
        price.style.fontSize = '0.75rem';
        price.textContent = `GH₵ ${item.price.toFixed(2)}`;
        details.append(name, price);

        const controls = document.createElement('div');
        controls.className = 'd-flex align-items-center gap-1';
        const minus = document.createElement('button');
        minus.type = 'button';
        minus.className = 'btn btn-sm btn-outline-secondary py-0 px-2';
        minus.textContent = '-';
        minus.addEventListener('click', () => updateQty(item.id, -1));
        const qty = document.createElement('span');
        qty.className = 'fw-bold px-1';
        qty.textContent = item.qty;
        const plus = document.createElement('button');
        plus.type = 'button';
        plus.className = 'btn btn-sm btn-outline-secondary py-0 px-2';
        plus.textContent = '+';
        plus.addEventListener('click', () => updateQty(item.id, 1));
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-sm btn-link text-danger px-1';
        remove.textContent = '×';
        remove.setAttribute('aria-label', `Remove ${item.name}`);
        remove.addEventListener('click', () => {
            cart = cart.filter(i => i.id !== item.id);
            renderCart();
        });
        controls.append(minus, qty, plus, remove);

        const subtotal = document.createElement('div');
        subtotal.className = 'fw-bold small';
        subtotal.textContent = `GH₵ ${sub.toFixed(2)}`;
        row.append(details, controls, subtotal);
        container.appendChild(row);
    });

    document.getElementById('cart-total').textContent = total.toFixed(2);
    document.getElementById('checkout-btn').disabled = false;
    calculateChange();
}

function calculateChange() {
    const total = parseFloat(document.getElementById('cart-total').textContent) || 0;
    const paid = parseFloat(document.getElementById('amount-paid').value) || 0;
    const change = paid >= total ? (paid - total) : 0;
    const changeElement = document.getElementById('change-due');
    document.getElementById('change-due').textContent = change.toFixed(2);
    changeElement.closest('.d-flex').classList.toggle('text-warning', paid > 0 && paid < total);
    const checkout = document.getElementById('checkout-btn');
    checkout.classList.toggle('checkout-pulse', cart.length > 0 && paid >= total);
}

function setExactPayment() {
    const total = parseFloat(document.getElementById('cart-total').textContent) || 0;
    document.getElementById('amount-paid').value = total > 0 ? total.toFixed(2) : '';
    calculateChange();
}

function showToast(message, success = true) {
    const toastElement = document.getElementById('toast');
    toastElement.classList.toggle('text-bg-success', success);
    toastElement.classList.toggle('text-bg-danger', !success);
    document.getElementById('toast-message').textContent = message;
    bootstrap.Toast.getOrCreateInstance(toastElement).show();
}

async function completeOrder() {
    if (checkoutInProgress) return;
    const total = parseFloat(document.getElementById('cart-total').textContent) || 0;
    const paidInput = parseFloat(document.getElementById('amount-paid').value);
    const amountPaid = Number.isFinite(paidInput) ? paidInput : total;
    const method = selectedPaymentMethod;
    const orderType = selectedOrderType;
    const quickNote = document.getElementById('quick-note').value.trim();

    if (cart.length === 0) {
        alert('Add at least one item to the order.');
        return;
    }
    if (!Number.isFinite(amountPaid) || amountPaid < total) {
        alert('Amount paid is less than the total bill.');
        return;
    }

    checkoutInProgress = true;
    const checkoutButton = document.getElementById('checkout-btn');
    checkoutButton.disabled = true;
    checkoutButton.textContent = 'Saving...';

    try {
        const res = await fetch('save_order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
                items: cart,
                amount_paid: amountPaid,
                payment_method: method,
                order_type: orderType,
                quick_note: quickNote,
                csrf_token: csrfToken
            })
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Unable to save order');
        }
        window.open('receipt.php?id=' + encodeURIComponent(data.order_id), '_blank', 'width=400,height=600');
        clearCart(false);
        showToast('Order saved successfully.');
    } catch (error) {
        showToast(error.message, false);
    } finally {
        checkoutInProgress = false;
        checkoutButton.textContent = 'Complete Order & Print Receipt';
        if (cart.length > 0) {
            checkoutButton.disabled = false;
        }
    }
}
</script>
</body>
</html>