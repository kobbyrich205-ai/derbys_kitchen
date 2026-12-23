<?php
$host = 'localhost';
$dbname = 'derbys_kitchen';
$username = 'root';
$password = '1234';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            username VARCHAR(50) NOT NULL,
            full_name VARCHAR(100) NOT NULL,
            email VARCHAR(150) DEFAULT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('Admin', 'Cashier') NOT NULL DEFAULT 'Cashier',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_users_username (username),
            UNIQUE KEY uq_users_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1
    ");

    $userColumns = $pdo->query("SHOW COLUMNS FROM users")->fetchAll();
    $hasEmail = false;
    foreach ($userColumns as $column) {
        if (($column['Field'] ?? '') === 'email') {
            $hasEmail = true;
            break;
        }
    }
    if (!$hasEmail) {
        $pdo->exec("ALTER TABLE users ADD COLUMN email VARCHAR(150) DEFAULT NULL AFTER full_name");
    }
    $emailIndexes = $pdo->query("SHOW INDEX FROM users WHERE Key_name = 'uq_users_email'")->fetchAll();
    if (empty($emailIndexes)) {
        $duplicateEmail = $pdo->query("
            SELECT email
            FROM users
            WHERE email IS NOT NULL AND email <> ''
            GROUP BY email
            HAVING COUNT(*) > 1
            LIMIT 1
        ")->fetchColumn();
        if ($duplicateEmail === false) {
            $pdo->exec("ALTER TABLE users ADD UNIQUE KEY uq_users_email (email)");
        }
    }
    $pdo->exec("UPDATE users SET email = 'admin@derbys-kitchen.local' WHERE username = 'admin' AND email IS NULL");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS password_reset_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            status ENUM('Pending', 'Approved', 'Denied') NOT NULL DEFAULT 'Pending',
            requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            resolved_at TIMESTAMP NULL DEFAULT NULL,
            resolved_by INT UNSIGNED DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_reset_status (status),
            KEY idx_reset_user_status (user_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1
    ");

    $userCount = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($userCount === 0) {
        $adminHash = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("
            INSERT INTO users (username, full_name, email, password_hash, role, is_active)
            VALUES (?, ?, 'admin@derbys-kitchen.local', ?, 'Admin', 1)
        ");
        $stmt->execute(['admin', 'System Administrator', $adminHash]);
    }
} catch (PDOException $e) {
    http_response_code(500);
    die("Database connection failed.");
}
?>