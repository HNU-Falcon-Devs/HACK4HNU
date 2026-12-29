<?php
require_once __DIR__ . '/../middleware/admin.php';
require_once __DIR__ . '/../includes/challenge_hints.php';

setupCorsHeaders();
$action = $_GET['action'] ?? 'list';
if (!in_array($action, ['list', 'create', 'update', 'delete', 'unlock'], true)) {
    sendJsonResponse(['status' => 'error', 'message' => 'Unknown hint action.'], 400);
}
$read = $action === 'list';
if ($_SERVER['REQUEST_METHOD'] !== ($read ? 'GET' : 'POST')) {
    sendJsonResponse(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}
$user = $read || $action === 'unlock' ? requireAuth() : requireAdmin();
$input = $read ? $_GET : json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || empty($input['challenge_id'])) {
    sendJsonResponse(['status' => 'error', 'message' => 'Challenge ID required.'], 400);
}
$pdo = getDatabaseConnection();
if (!$pdo || !isDatabaseConnected()) {
    sendJsonResponse(['status' => 'error', 'message' => 'Hints require a database connection.'], 503);
}
try {
    ensureHintStorage($pdo);
    $pdo->beginTransaction();
    $result = challengeHints($pdo, $user, $action, $input);
    $pdo->commit();
    sendJsonResponse(['status' => 'success'] + $result);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof HintRequestError) {
        sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()], $e->getCode());
    }
    error_log('Hint request failed: ' . $e->getMessage());
    sendJsonResponse(['status' => 'error', 'message' => 'Could not process hints. Please try again.'], 500);
}
