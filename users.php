<?php
require_once 'auth.php';
$currentUser = require_admin();
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(403);
        $message = 'The page session expired. Please try again.';
        $messageType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'create') {
                $username = strtolower(trim((string) ($_POST['username'] ?? '')));
                $fullName = trim((string) ($_POST['full_name'] ?? ''));
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                $password = (string) ($_POST['password'] ?? '');
                $role = (string) ($_POST['role'] ?? '');
                if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
                    throw new InvalidArgumentException('Username must be 3–50 characters using letters, numbers, dots, or hyphens.');
                }
                if ($fullName === '' || strlen($fullName) > 100) {
                    throw new InvalidArgumentException('Enter a valid full name.');
                }
                if ($email === '') {
                    throw new InvalidArgumentException('Enter an email address.');
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                    throw new InvalidArgumentException('Enter a valid email address.');
                }
                if (strlen($password) < 8) {
                    throw new InvalidArgumentException('Password must be at least 8 characters.');
                }
                if (!in_array($role, ['Admin', 'Cashier'], true)) {
                    throw new InvalidArgumentException('Select a valid role.');
                }
                $check = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
                $check->execute([$username]);
                if ($check->fetch()) {
                    throw new InvalidArgumentException('This username already exists.');
                }
                $emailCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $emailCheck->execute([$email]);
                if ($emailCheck->fetch()) {
                    throw new InvalidArgumentException('This email address already exists.');
                }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, full_name, email, password_hash, role) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$username, $fullName, $email, $hash, $role]);
                $message = 'User account created successfully.';
            } elseif ($action === 'toggle') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    throw new InvalidArgumentException('Invalid user.');
                }
                if ($id === $currentUser['id']) {
                    throw new InvalidArgumentException('You cannot deactivate your own account.');
                }
                $stmt = $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id = ?");
                $stmt->execute([$id]);
                $message = 'User status updated.';
            } elseif ($action === 'reset_password') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $password = (string) ($_POST['password'] ?? '');
                if ($id === false) {
                    throw new InvalidArgumentException('Invalid user.');
                }
                if (strlen($password) < 8) {
                    throw new InvalidArgumentException('Password must be at least 8 characters.');
                }
                $exists = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
                $exists->execute([$id]);
                if (!$exists->fetch()) {
                    throw new InvalidArgumentException('User account was not found.');
                }
                $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
                $message = 'Password reset successfully.';
            } elseif ($action === 'approve_reset') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    throw new InvalidArgumentException('Invalid reset request.');
                }
                $stmt = $pdo->prepare("
                    SELECT r.id, r.user_id, u.username, u.full_name
                    FROM password_reset_requests r
                    INNER JOIN users u ON u.id = r.user_id
                    WHERE r.id = ? AND r.status = 'Pending'
                    LIMIT 1
                ");
                $stmt->execute([$id]);
                $request = $stmt->fetch();
                if (!$request) {
                    throw new InvalidArgumentException('This reset request is no longer pending.');
                }

                $temporaryPassword = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
                $pdo->beginTransaction();
                try {
                    $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                        ->execute([password_hash($temporaryPassword, PASSWORD_DEFAULT), (int) $request['user_id']]);
                    $pdo->prepare("
                        UPDATE password_reset_requests
                        SET status = 'Approved', resolved_at = CURRENT_TIMESTAMP, resolved_by = ?
                        WHERE id = ? AND status = 'Pending'
                    ")->execute([$currentUser['id'], $id]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    throw $e;
                }
                $message = 'Password reset approved for ' . $request['full_name'] . '. Temporary password: ' . $temporaryPassword;
            } elseif ($action === 'deny_reset') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    throw new InvalidArgumentException('Invalid reset request.');
                }
                $stmt = $pdo->prepare("
                    UPDATE password_reset_requests
                    SET status = 'Denied', resolved_at = CURRENT_TIMESTAMP, resolved_by = ?
                    WHERE id = ? AND status = 'Pending'
                ");
                $stmt->execute([$currentUser['id'], $id]);
                if ($stmt->rowCount() === 0) {
                    throw new InvalidArgumentException('This reset request is no longer pending.');
                }
                $message = 'Password reset request denied.';
            } else {
                throw new InvalidArgumentException('Unknown action.');
            }
        } catch (InvalidArgumentException $e) {
            $message = $e->getMessage();
            $messageType = 'danger';
        } catch (Throwable $e) {
            $message = 'Unable to update the account.';
            $messageType = 'danger';
        }
    }
}

$users = $pdo->query("SELECT id, username, full_name, email, role, is_active, created_at FROM users ORDER BY role, full_name")->fetchAll();
$resetRequests = $pdo->query("
    SELECT r.id, r.requested_at, u.id AS user_id, u.username, u.full_name
    FROM password_reset_requests r
    INNER JOIN users u ON u.id = r.user_id
    WHERE r.status = 'Pending'
    ORDER BY r.requested_at ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derby's Kitchen | User Accounts</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark pos-navbar px-3 mb-4">
    <span class="navbar-brand fw-bold">User Accounts</span>
    <div class="d-flex gap-2">
        <a href="index.php" class="btn pos-nav-active btn-sm">POS</a>
        <a href="sales.php" class="btn btn-dark btn-sm">Sales</a>
        <a href="menu.php" class="btn btn-dark btn-sm">Menu</a>
        <?= profile_dropdown($currentUser) ?>
    </div>
</nav>
<main class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 mb-1">Admin & Cashier Accounts</h1>
            <p class="text-muted mb-0">Create and manage POS users.</p>
        </div>
        <button type="button" class="btn btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#createUserModal">+ Add User</button>
    </div>
    <?php if ($message): ?>
        <div class="alert alert-<?= htmlspecialchars($messageType) ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if (!empty($resetRequests)): ?>
        <div class="card shadow-sm border-warning mb-3">
            <div class="card-header bg-warning fw-bold">Pending Password Reset Requests (<?= count($resetRequests) ?>)</div>
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead><tr><th>Name</th><th>Username</th><th>Requested</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($resetRequests as $request): ?>
                        <tr>
                            <td class="fw-bold"><?= htmlspecialchars($request['full_name']) ?></td>
                            <td><?= htmlspecialchars($request['username']) ?></td>
                            <td><?= htmlspecialchars(date('M j, Y g:i A', strtotime($request['requested_at']))) ?></td>
                            <td class="text-end">
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="approve_reset">
                                    <input type="hidden" name="id" value="<?= (int) $request['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-success">Approve & Set Temporary Password</button>
                                </form>
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="deny_reset">
                                    <input type="hidden" name="id" value="<?= (int) $request['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Deny</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0">
                <thead class="table-dark"><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td class="fw-bold"><?= htmlspecialchars($user['full_name']) ?></td>
                        <td><?= htmlspecialchars($user['username']) ?></td>
                        <td><?= htmlspecialchars($user['email'] ?: '-') ?></td>
                        <td><span class="badge <?= $user['role'] === 'Admin' ? 'text-bg-warning' : 'text-bg-primary' ?>"><?= htmlspecialchars($user['role']) ?></span></td>
                        <td><span class="badge <?= $user['is_active'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $user['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                        <td class="text-end">
                            <?php if ($user['id'] !== $currentUser['id']): ?>
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $user['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>"><?= $user['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#resetModal" onclick="setResetUser(<?= (int) $user['id'] ?>, <?= htmlspecialchars(json_encode($user['full_name']), ENT_QUOTES, 'UTF-8') ?>)">Reset Password</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<div class="modal fade" id="createUserModal" tabindex="-1">
    <div class="modal-dialog"><form method="post" class="modal-content">
        <div class="modal-header"><h2 class="modal-title fs-5">Create User Account</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="create">
            <div class="mb-3"><label class="form-label fw-bold" for="full_name">Full Name</label><input id="full_name" name="full_name" class="form-control" maxlength="100" required></div>
            <div class="mb-3"><label class="form-label fw-bold" for="username">Username</label><input id="username" name="username" class="form-control" minlength="3" maxlength="50" required></div>
            <div class="mb-3"><label class="form-label fw-bold" for="email">Email Address</label><input id="email" name="email" type="email" class="form-control" maxlength="150" required></div>
            <div class="mb-3"><label class="form-label fw-bold" for="new_password">Password</label><div class="input-group"><input id="new_password" name="password" type="password" class="form-control" minlength="8" required><button type="button" class="btn btn-outline-secondary password-toggle" data-password-target="new_password" aria-label="Show password">👁</button></div></div>
            <div><label class="form-label fw-bold" for="role">Role</label><select id="role" name="role" class="form-select"><option value="Cashier">Cashier</option><option value="Admin">Admin</option></select></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning fw-bold">Create Account</button></div>
    </form></div>
</div>

<div class="modal fade" id="resetModal" tabindex="-1">
    <div class="modal-dialog"><form method="post" class="modal-content">
        <div class="modal-header"><h2 class="modal-title fs-5">Reset Password</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" id="reset-user-id" name="id">
            <p id="reset-user-name" class="text-muted"></p>
            <label class="form-label fw-bold" for="reset-password">New Password</label><div class="input-group"><input id="reset-password" name="password" type="password" class="form-control" minlength="8" required><button type="button" class="btn btn-outline-secondary password-toggle" data-password-target="reset-password" aria-label="Show password">👁</button></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning fw-bold">Reset Password</button></div>
    </form></div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function setResetUser(id, name) {
    document.getElementById('reset-user-id').value = id;
    document.getElementById('reset-user-name').textContent = 'Reset password for ' + name;
    document.getElementById('reset-password').value = '';
}

document.querySelectorAll('.password-toggle').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordTarget);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? '🙈' : '👁';
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
});
</script>
</body>
</html>
