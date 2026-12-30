<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../backend/config/connection.php';

$admin = $argv[1] ?? '';
$port = filter_var($argv[2] ?? 3307, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);
if (!$admin || !$port) {
    fwrite(STDERR, "Usage: php scripts/setup-database.php MYSQL_ADMIN [PORT] [--password-stdin]\n");
    exit(1);
}
$path = hnuConfigPath();
if (file_exists($path)) {
    fwrite(STDERR, "Private configuration already exists. No changes made.\n");
    exit(1);
}
$adminPassword = in_array('--password-stdin', $argv, true) ? rtrim(fgets(STDIN), "\r\n") : '';
$dsn = "mysql:host=127.0.0.1;port=$port;dbname=hnu_ctf;charset=utf8mb4";
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5];
$created = false;
$saved = false;
$step = 'connect to hnu_ctf with the specified MySQL administrator';
try {
    $db = new PDO($dsn, $admin, $adminPassword, $options);
    unset($adminPassword);
    $step = 'check the installed schema';
    $db->query("SELECT id, password_hash FROM users LIMIT 0");
    $db->query("SELECT id, author FROM challenges LIMIT 0");
    $legacy = $db->query("SHOW COLUMNS FROM users LIKE 'plain_password'")->fetchColumn();
    if ($legacy) {
        $step = 'verify existing password hashes before removing plaintext';
        foreach ($db->query("SELECT password_hash FROM users") as $row) {
            if (!password_get_info($row['password_hash'])['algo']) {
                throw new RuntimeException();
            }
        }
    }
    // Older installations may be missing the hint and cooldown tables.
    $step = 'ensure the current tables exist';
    $db->exec(file_get_contents(__DIR__ . '/../database_schema.sql'));
    $step = 'create a private configuration directory';
    umask(0077);
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) throw new RuntimeException();

    $user = 'hnu_' . bin2hex(random_bytes(6));
    $password = bin2hex(random_bytes(24)) . 'Aa1!';
    $account = "'$user'@'127.0.0.1'";
    $step = 'create the local MySQL application account';
    $db->exec("CREATE USER $account IDENTIFIED BY '$password'");
    $created = true;
    $step = 'grant data access to the application';
    // Escape the database wildcard in MySQL installations using wildcard grants.
    $partial = $db->query("SHOW VARIABLES LIKE 'partial_revokes'")->fetch(PDO::FETCH_NUM);
    $name = ($partial[1] ?? '') === 'ON' ? 'hnu_ctf' : 'hnu\\_ctf';
    $db->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `$name`.* TO $account");
    $step = 'verify the new connection';
    $app = new PDO($dsn, $user, $password, $options);
    $app->query("SELECT id FROM users LIMIT 0");
    $step = 'remove the legacy plaintext column';
    if ($legacy) $db->exec('ALTER TABLE users DROP COLUMN plain_password');

    $step = 'upgrade assigned participant password storage';
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'assigned_secret'")->fetchColumn()) {
        $db->exec("ALTER TABLE users MODIFY password_hash VARCHAR(255) NULL, ADD assigned_secret BLOB NULL");
    }

    $step = 'save the private connection file';
    $json = json_encode(compact('port', 'user', 'password'), JSON_THROW_ON_ERROR);
    $handle = fopen($path, 'xb');
    if (!$handle) throw new RuntimeException();
    $saved = fwrite($handle, $json) === strlen($json);
    fclose($handle);
    if (!$saved) {
        unlink($path);
        throw new RuntimeException();
    }
    echo "Application connection tested and saved outside the project.\n";
    if ($legacy) echo "Removed legacy plaintext passwords. Existing hashes retained.\n";
} catch (Throwable $e) {
    if ($created && !$saved) {
        try { $db->exec("DROP USER $account"); }
        catch (Throwable $ignored) { fwrite(STDERR, "Check the unused MySQL account $user.\n"); }
    }
    fwrite(STDERR, "Could not $step. Check the database, permissions and settings. Error " . $e->getCode() . "\n");
    exit(1);
}
