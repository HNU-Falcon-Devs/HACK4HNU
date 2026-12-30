<?php
// Only event passwords assigned by staff are recoverable. Bind them to the participant username.
function assignedKey(bool $create): ?string {
    $path = hnuConfigPath() . '.assigned.key';
    if ($create && !is_file($path)) {
        $old = umask(0077);
        $file = @fopen($path, 'xb');
        umask($old);
        if ($file) {
            fwrite($file, random_bytes(32));
            fclose($file);
        }
    }
    $key = @file_get_contents($path);
    return is_string($key) && strlen($key) === 32 ? $key : null;
}

function sealAssigned(string $password, string $username): string {
    $key = assignedKey(true);
    if (!$key) sendJsonResponse(['status'=>'error', 'message'=>'Private key unavailable.'], 503);
    $iv = random_bytes(12);
    $cipher = openssl_encrypt($password, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $username);
    if ($cipher === false) sendJsonResponse(['status'=>'error', 'message'=>'Cannot save assigned password.'], 503);
    return $iv . $tag . $cipher;
}

function openAssigned(?string $sealed, string $username): ?string {
    $key = assignedKey(false);
    if (!$key || !$sealed || strlen($sealed) <= 28) return null;
    $value = openssl_decrypt(substr($sealed, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
        substr($sealed, 0, 12), substr($sealed, 12, 16), $username);
    return $value === false ? null : $value;
}

function checkAccountPassword(array $user, string $candidate): bool {
    if ($user['password_hash'] !== null) return password_verify($candidate, $user['password_hash']);
    if ($user['role'] !== 'participant') return false;
    $assigned = openAssigned($user['assigned_secret'], $user['username']);
    return $assigned !== null && hash_equals($assigned, $candidate);
}
