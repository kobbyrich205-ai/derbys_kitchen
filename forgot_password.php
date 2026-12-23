<?php
require_once 'auth.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

$message = '';
$messageType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $message = 'The request session expired. Please try again.';
        $messageType = 'danger';
    } else {
        $identifier = strtolower(trim((string) ($_POST['username'] ?? '')));
        if ($identifier !== '') {
            $stmt = $pdo->prepare("
                SELECT id FROM users
                WHERE (LOWER(username) = ? OR LOWER(email) = ?) AND is_active = 1
                LIMIT 1
            ");
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();

            if ($user) {
                $check = $pdo->prepare("
                    SELECT id
                    FROM password_reset_requests
                    WHERE user_id = ? AND status = 'Pending'
                    LIMIT 1
                ");
                $check->execute([(int) $user['id']]);
                if (!$check->fetch()) {
                    $insert = $pdo->prepare("
                        INSERT INTO password_reset_requests (user_id)
                        VALUES (?)
                    ");
                    $insert->execute([(int) $user['id']]);
                }
            }
        }

        $message = 'If the username or email exists, a password reset request has been submitted for administrator review.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derby's Kitchen | Forgot Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">
<main class="login-card card shadow-lg">
    <div class="card-body p-4">
        <div class="text-center mb-4">
            <div class="login-mark mx-auto mb-3">🔑</div>
            <h1 class="h4 mb-1">Forgot Password</h1>
            <p class="text-muted mb-0">Submit a request for an administrator to review.</p>
        </div>
        <?php if ($message !== ''): ?>
            <div class="alert alert-<?= htmlspecialchars($messageType) ?> py-2"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <div class="mb-3">
                <label for="username" class="form-label fw-bold">Username or Email</label>
                <input id="username" name="username" type="text" class="form-control" autocomplete="username" placeholder="username or name@example.com" required autofocus>
            </div>
            <button type="submit" class="btn btn-warning w-100 fw-bold py-2">Submit Reset Request</button>
            <div class="text-center mt-3">
                <a href="login.php" class="text-decoration-none">Back to sign in</a>
            </div>
        </form>
    </div>
</main>
</body>
</html>
