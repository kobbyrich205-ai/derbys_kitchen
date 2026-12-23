<?php
require_once 'auth.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'The login session expired. Please try again.';
    } else {
        $identifier = strtolower(trim((string) ($_POST['username'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $attemptKey = 'login_attempts_' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'local') . $identifier);
        $attempts = $_SESSION[$attemptKey] ?? ['count' => 0, 'until' => 0];

        if (time() < (int) $attempts['until']) {
            $error = 'Too many failed attempts. Try again later.';
        } else {
            $stmt = $pdo->prepare("
                SELECT * FROM users
                WHERE (LOWER(username) = ? OR LOWER(email) = ?) AND is_active = 1
                LIMIT 1
            ");
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'id' => (int) $user['id'],
                    'username' => $user['username'],
                    'full_name' => $user['full_name'],
                    'role' => $user['role']
                ];
                unset($_SESSION[$attemptKey]);
                $redirect = $_POST['redirect'] ?? 'index.php';
                if (!preg_match('/^[a-zA-Z0-9_.\/-]+$/', $redirect) || str_starts_with($redirect, '//')) {
                    $redirect = 'index.php';
                }
                header('Location: ' . $redirect);
                exit;
            }

            $attempts['count'] = (int) $attempts['count'] + 1;
            if ($attempts['count'] >= 5) {
                $attempts['until'] = time() + 900;
            }
            $_SESSION[$attemptKey] = $attempts;
            $error = 'Invalid username, email, or password.';
        }
    }
}

$redirect = $_GET['redirect'] ?? 'index.php';
if (!preg_match('/^[a-zA-Z0-9_.\/-]+$/', $redirect) || str_starts_with($redirect, '//')) {
    $redirect = 'index.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derby's Kitchen | Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">
<main class="login-card card shadow-lg">
    <div class="card-body p-4">
        <div class="text-center mb-4">
            <div class="login-mark mx-auto mb-3">🍽</div>
            <h1 class="h4 mb-1">Derby's Kitchen</h1>
            <p class="text-muted mb-0">Secure POS Login</p>
        </div>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
            <div class="mb-3">
                <label for="username" class="form-label fw-bold">Username or Email</label>
                <input id="username" name="username" type="text" class="form-control" autocomplete="username" placeholder="username or name@example.com" required autofocus>
            </div>
            <div class="mb-4">
                <label for="password" class="form-label fw-bold">Password</label>
                <div class="input-group">
                    <input id="password" name="password" type="password" class="form-control" autocomplete="current-password" required>
                    <button type="button" class="btn btn-outline-secondary password-toggle" data-password-target="password" aria-label="Show password" title="Show password">👁</button>
                </div>
            </div>
            <button type="submit" class="btn btn-warning w-100 fw-bold py-2">Sign In</button>
            <div class="text-center mt-3">
                <a href="forgot_password.php" class="text-decoration-none">Forgot password?</a>
            </div>
        </form>
    </div>
</main>
<script>
document.querySelectorAll('.password-toggle').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordTarget);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? '🙈' : '👁';
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        button.setAttribute('title', show ? 'Hide password' : 'Show password');
    });
});
</script>
</body>
</html>
