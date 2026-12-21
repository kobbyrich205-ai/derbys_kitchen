<?php
require_once 'db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        $redirect = urlencode($_SERVER['REQUEST_URI'] ?? 'index.php');
        header('Location: login.php?redirect=' . $redirect);
        exit;
    }
    global $pdo;
    $stmt = $pdo->prepare("SELECT id, username, full_name, role, is_active FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user['id']]);
    $activeUser = $stmt->fetch();
    if (!$activeUser || !(bool) $activeUser['is_active']) {
        $_SESSION = [];
        header('Location: login.php');
        exit;
    }
    $validatedUser = [
        'id' => (int) $activeUser['id'],
        'username' => $activeUser['username'],
        'full_name' => $activeUser['full_name'],
        'role' => $activeUser['role']
    ];
    $_SESSION['user'] = $validatedUser;
    return $validatedUser;
}

function require_role(string $role): array
{
    $user = require_login();
    if ($user['role'] !== $role) {
        http_response_code(403);
        die('You do not have permission to access this page.');
    }
    return $user;
}

function require_admin(): array
{
    return require_role('Admin');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool
{
    return isset($_POST['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals((string) csrf_token(), $_POST['csrf_token']);
}

function profile_dropdown(array $user): string
{
    $initial = strtoupper(substr(trim($user['full_name']), 0, 1));
    $name = htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8');
    $username = htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8');
    $role = htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8');
    $initial = htmlspecialchars($initial, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<div class="dropdown profile-dropdown">
    <button class="btn profile-button dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Open profile menu">
        <span class="profile-avatar">{$initial}</span>
        <span class="profile-name d-none d-lg-inline">{$name}</span>
    </button>
    <div class="dropdown-menu dropdown-menu-end profile-menu shadow">
        <div class="profile-summary px-3 py-2">
            <strong>{$name}</strong>
            <div class="text-muted small">@{$username}</div>
            <span class="badge text-bg-warning mt-1">{$role}</span>
        </div>
        <div class="dropdown-divider"></div>
        <a class="dropdown-item" href="change_password.php">🔒 Change Password</a>
        <a class="dropdown-item text-danger" href="logout.php">↪ Sign Out</a>
    </div>
</div>
HTML;
}
