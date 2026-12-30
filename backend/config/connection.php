<?php
// Keep connection secrets outside the document root, including during local development.
function hnuConfigPath(): string {
    $custom = getenv('HNU_CONFIG_FILE');
    if ($custom) return $custom;
    $home = getenv('USERPROFILE') ?: getenv('HOME');
    if (!$home) throw new RuntimeException('Set HNU_CONFIG_FILE to an absolute private path.');
    return $home . '/.hack4hnu/database.json';
}

$file = hnuConfigPath();
$config = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
define('DB_HOST', '127.0.0.1');
define('DB_PORT', (int)($config['port'] ?? 3307));
define('DB_NAME', 'hnu_ctf');
define('DB_USER', $config['user'] ?? '');
define('DB_PASS', $config['password'] ?? '');
unset($config, $file);
