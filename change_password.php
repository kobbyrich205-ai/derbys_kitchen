<?php
require_once 'auth.php';
$currentUser = require_login();
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(403);
        $message = 'The page session expired. Please try again.';
        $messageType = 'danger';
    } else {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$currentUser['id']]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
            $message = 'Current password is incorrect.';
            $messageType = 'danger';
        } elseif (strlen($newPassword) < 8) {
            $message = 'New password must be at least 8 characters.';
            $messageType = 'danger';
        } elseif ($newPassword !== $confirmPassword) {
            $message = 'New passwords do not match.';
            $messageType = 'danger';
        } elseif (password_verify($newPassword, $user['password_hash'])) {
            $message = 'Choose a password different from the current password.';
            $messageType = 'danger';
        } else {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $update = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $update->execute([$hash, $currentUser['id']]);
            $message = 'Password changed successfully.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derby's Kitchen | Change Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bg-light">
<main class="container py-5">
    <div class="card shadow-sm mx-auto" style="max-width:520px">
        <div class="card-body p-4">
            <h1 class="h4 mb-3">Change Password</h1>
            <?php if ($message): ?>
                <div class="alert alert-<?= htmlspecialchars($messageType) ?>"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <div class="mb-3">
                    <label for="current_password" class="form-label fw-bold">Current Password</label>
                    <div class="input-group"><input id="current_password" name="current_password" type="password" class="form-control" autocomplete="current-password" required><button type="button" class="btn btn-outline-secondary password-toggle" data-password-target="current_password" aria-label="Show password">👁</button></div>
                </div>
                <div class="mb-3">
                    <label for="new_password" class="form-label fw-bold">New Password</label>
                    <div class="input-group"><input id="new_password" name="new_password" type="password" class="form-control" minlength="8" autocomplete="new-password" required><button type="button" class="btn btn-outline-secondary password-toggle" data-password-target="new_password" aria-label="Show password">👁</button></div>
                    <div class="progress mt-2" style="height:5px"><div id="password-strength" class="progress-bar" style="width:0%"></div></div>
                    <small id="password-strength-text" class="text-muted">Use at least 8 characters</small>
                </div>
                <div class="mb-4">
                    <label for="confirm_password" class="form-label fw-bold">Confirm New Password</label>
                    <div class="input-group"><input id="confirm_password" name="confirm_password" type="password" class="form-control" minlength="8" autocomplete="new-password" required><button type="button" class="btn btn-outline-secondary password-toggle" data-password-target="confirm_password" aria-label="Show password">👁</button></div>
                    <small id="password-match-text" class="text-muted"></small>
                </div>
                <div class="d-flex gap-2">
                    <a href="index.php" class="btn btn-outline-secondary">Back</a>
                    <button type="submit" class="btn btn-warning fw-bold flex-grow-1">Change Password</button>
                </div>
            </form>
        </div>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.password-toggle').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordTarget);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? '🙈' : '👁';
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
});

const newPassword = document.getElementById('new_password');
const confirmPassword = document.getElementById('confirm_password');
const strengthBar = document.getElementById('password-strength');
const strengthText = document.getElementById('password-strength-text');
const matchText = document.getElementById('password-match-text');

function updatePasswordFeedback() {
    const password = newPassword.value;
    let score = 0;
    if (password.length >= 8) score++;
    if (/[a-z]/.test(password) && /[A-Z]/.test(password)) score++;
    if (/\d/.test(password)) score++;
    if (/[^A-Za-z0-9]/.test(password)) score++;
    const levels = [
        { width: '0%', label: 'Use at least 8 characters', color: 'bg-secondary' },
        { width: '25%', label: 'Weak', color: 'bg-danger' },
        { width: '50%', label: 'Fair', color: 'bg-warning' },
        { width: '75%', label: 'Good', color: 'bg-info' },
        { width: '100%', label: 'Strong', color: 'bg-success' }
    ];
    const level = levels[password === '' ? 0 : score];
    strengthBar.className = 'progress-bar ' + level.color;
    strengthBar.style.width = level.width;
    strengthText.textContent = level.label;

    if (confirmPassword.value === '') {
        matchText.textContent = '';
    } else if (confirmPassword.value === password) {
        matchText.textContent = 'Passwords match';
        matchText.className = 'text-success';
    } else {
        matchText.textContent = 'Passwords do not match';
        matchText.className = 'text-danger';
    }
}
newPassword.addEventListener('input', updatePasswordFeedback);
confirmPassword.addEventListener('input', updatePasswordFeedback);
</script>
</body>
</html>
