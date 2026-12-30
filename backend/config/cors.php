<?php
function setupCorsHeaders(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    header('Vary: Origin', false);
    if ($origin !== '') {
        $allowed = ['http://localhost:5173', 'http://127.0.0.1:5173',
                    'http://localhost:8000', 'http://127.0.0.1:8000'];
        foreach (explode(',', getenv('HNU_ALLOWED_ORIGINS') ?: '') as $extra) {
            $extra = trim($extra);
            if (preg_match('~^https?://[a-z0-9.-]+(:[0-9]{1,5})?$~iD', $extra)) $allowed[] = $extra;
        }
        if (!in_array($origin, $allowed, true)) {
            http_response_code(403);
            exit;
        }
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}
