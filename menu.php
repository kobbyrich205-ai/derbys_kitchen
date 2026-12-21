<?php
require 'db.php';
require_once 'auth.php';
$currentUser = require_admin();
$csrfToken = csrf_token();
$allowedCategories = ['Local Dishes', 'Continental', 'Sides & Extras', 'Drinks'];
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        $message = 'The page session expired. Please try again.';
        $messageType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';

        try {
            if ($action === 'add' || $action === 'edit') {
                $name = trim((string) ($_POST['name'] ?? ''));
                $category = (string) ($_POST['category'] ?? '');
                $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);

                $nameLength = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
                if ($name === '' || $nameLength > 100) {
                    throw new InvalidArgumentException('Enter a menu item name (maximum 100 characters).');
                }
                if (!in_array($category, $allowedCategories, true)) {
                    throw new InvalidArgumentException('Select a valid category.');
                }
                if ($price === false || !is_finite($price) || $price <= 0 || $price > 9999999) {
                    throw new InvalidArgumentException('Enter a valid price greater than zero.');
                }

                $priceCents = (int) round($price * 100);
                $price = $priceCents / 100;

                if ($action === 'add') {
                    $duplicate = $pdo->prepare("SELECT id FROM menu_items WHERE LOWER(name) = LOWER(?) LIMIT 1");
                    $duplicate->execute([$name]);
                    if ($duplicate->fetch()) {
                        throw new InvalidArgumentException('A menu item with this name already exists.');
                    }

                    $stmt = $pdo->prepare("INSERT INTO menu_items (name, category, price) VALUES (?, ?, ?)");
                    $stmt->execute([$name, $category, $price]);
                    $message = 'Menu item added successfully.';
                } else {
                    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($id === false) {
                        throw new InvalidArgumentException('Invalid menu item.');
                    }
                    $exists = $pdo->prepare("SELECT id FROM menu_items WHERE id = ? LIMIT 1");
                    $exists->execute([$id]);
                    if (!$exists->fetch()) {
                        throw new InvalidArgumentException('Menu item was not found.');
                    }

                    $duplicate = $pdo->prepare("SELECT id FROM menu_items WHERE LOWER(name) = LOWER(?) AND id <> ? LIMIT 1");
                    $duplicate->execute([$name, $id]);
                    if ($duplicate->fetch()) {
                        throw new InvalidArgumentException('A menu item with this name already exists.');
                    }

                    $stmt = $pdo->prepare("UPDATE menu_items SET name = ?, category = ?, price = ? WHERE id = ?");
                    $stmt->execute([$name, $category, $price, $id]);
                    $message = 'Menu item updated successfully.';
                }
            } elseif ($action === 'delete') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    throw new InvalidArgumentException('Invalid menu item.');
                }

                $stmt = $pdo->prepare("DELETE FROM menu_items WHERE id = ?");
                $stmt->execute([$id]);
                if ($stmt->rowCount() === 0) {
                    throw new InvalidArgumentException('Menu item was not found.');
                }
                $message = 'Menu item deleted successfully.';
            } else {
                throw new InvalidArgumentException('Unknown action.');
            }
        } catch (InvalidArgumentException $e) {
            $message = $e->getMessage();
            $messageType = 'danger';
        } catch (Throwable $e) {
            $message = 'Unable to update the menu. Please try again.';
            $messageType = 'danger';
        }
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
if ($search !== '') {
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE name LIKE ? OR category LIKE ? ORDER BY category, name");
    $term = '%' . $search . '%';
    $stmt->execute([$term, $term]);
    $items = $stmt->fetchAll();
} else {
    $items = $pdo->query("SELECT * FROM menu_items ORDER BY category, name")->fetchAll();
}
$itemCount = count($items);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derby's Kitchen | Menu Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark pos-navbar px-3 mb-4">
    <div class="brand-block">
        <div class="brand-mark" aria-hidden="true">🍽</div>
        <div>
            <span class="navbar-brand fw-bold mb-0">Derby's Kitchen</span>
            <small class="d-block text-warning">Menu Management</small>
        </div>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-light btn-sm" onclick="history.back()" aria-label="Go back">← Back</button>
        <a href="index.php" class="btn pos-nav-active btn-sm">POS / Order</a>
        <a href="sales.php" class="btn btn-dark btn-sm">📊 Daily Sales</a>
        <a href="users.php" class="btn btn-dark btn-sm">👤 Users</a>
        <?= profile_dropdown($currentUser) ?>
    </div>
</nav>

<main class="container">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">Menu Items</h1>
            <p class="text-muted mb-0"><?= $itemCount ?> item<?= $itemCount === 1 ? '' : 's' ?><?= $search !== '' ? ' found' : '' ?></p>
        </div>
        <button type="button" class="btn btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#menuModal" onclick="openAddModal()">+ Add Menu Item</button>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($messageType) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-body">
            <form class="row g-2 mb-3" method="get">
                <div class="col-md-8">
                    <label for="menu-search" class="visually-hidden">Search menu</label>
                    <input id="menu-search" name="search" type="search" class="form-control" value="<?= htmlspecialchars($search) ?>" placeholder="Search by item name or category">
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary">Search</button>
                </div>
                <div class="col-md-2 d-grid">
                    <a href="menu.php" class="btn btn-outline-secondary">Clear</a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Item Name</th>
                            <th>Category</th>
                            <th>Price (GH₵)</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">No menu items found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td class="fw-bold"><?= htmlspecialchars($item['name']) ?></td>
                                <td><span class="badge text-bg-light border"><?= htmlspecialchars($item['category']) ?></span></td>
                                <td class="fw-bold text-success"><?= number_format((float) $item['price'], 2) ?></td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#menuModal"
                                        onclick='openEditModal(<?= json_encode([
                                            "id" => (int) $item["id"],
                                            "name" => $item["name"],
                                            "category" => $item["category"],
                                            "price" => (float) $item["price"]
                                        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Delete this menu item? It will remain in previously saved receipts.');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="menuModal" tabindex="-1" aria-labelledby="menuModalTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="menuModalTitle">Add Menu Item</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" id="menu-action" name="action" value="add">
                <input type="hidden" id="menu-id" name="id" value="">
                <div class="mb-3">
                    <label for="menu-name" class="form-label fw-bold">Item Name</label>
                    <input id="menu-name" name="name" type="text" maxlength="100" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label for="menu-category" class="form-label fw-bold">Category</label>
                    <select id="menu-category" name="category" class="form-select" required>
                        <?php foreach ($allowedCategories as $category): ?>
                            <option value="<?= htmlspecialchars($category) ?>"><?= htmlspecialchars($category) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-0">
                    <label for="menu-price" class="form-label fw-bold">Price (GH₵)</label>
                    <input id="menu-price" name="price" type="number" min="0.01" step="0.01" class="form-control" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning fw-bold" id="menu-submit">Add Item</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openAddModal() {
    document.getElementById('menuModalTitle').textContent = 'Add Menu Item';
    document.getElementById('menu-action').value = 'add';
    document.getElementById('menu-id').value = '';
    document.getElementById('menu-name').value = '';
    document.getElementById('menu-category').value = 'Local Dishes';
    document.getElementById('menu-price').value = '';
    document.getElementById('menu-submit').textContent = 'Add Item';
}

function openEditModal(item) {
    document.getElementById('menuModalTitle').textContent = 'Edit Menu Item';
    document.getElementById('menu-action').value = 'edit';
    document.getElementById('menu-id').value = item.id;
    document.getElementById('menu-name').value = item.name;
    document.getElementById('menu-category').value = item.category;
    document.getElementById('menu-price').value = item.price.toFixed(2);
    document.getElementById('menu-submit').textContent = 'Save Changes';
}
</script>
</body>
</html>
