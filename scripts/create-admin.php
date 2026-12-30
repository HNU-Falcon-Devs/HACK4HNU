<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../backend/config/database.php';

$username = trim($argv[1] ?? '');
if (!preg_match('/^[A-Za-z0-9_.-]{1,50}$/D', $username)) {
    fwrite(STDERR, "Usage: php scripts/create-admin.php USERNAME (1-50 letters, digits, _, . or -)\n");
    exit(1);
}

$pdo = getDatabaseConnection();
if (!$pdo || !isDatabaseConnected()) {
    fwrite(STDERR, "Check the database connection and import database_schema.sql first.\n");
    exit(1);
}

try {
    $pdo->beginTransaction();
    if ($pdo->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1 FOR UPDATE")->fetchColumn() !== false) {
        $pdo->rollBack();
        fwrite(STDERR, "An administrator already exists. Use the Accounts page.\n");
        exit(1);
    }
    $password = bin2hex(random_bytes(16));
    $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'admin')");
    $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
    $pdo->commit();
    echo "Administrator created: $username\nSave this password now. It is shown only once: $password\n";
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Could not create administrator. Check the schema, permissions and username availability.\n");
    exit(1);
}
