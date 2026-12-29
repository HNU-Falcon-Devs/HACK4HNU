<?php

// Run before opening a transaction. MySQL DDL implicitly commits.
function ensureHintStorage(PDO $pdo): void {
    if ($pdo->query("SHOW TABLES LIKE 'challenge_hints'")->fetchColumn()) return;

    $pdo->exec("CREATE TABLE IF NOT EXISTS challenge_hints (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        challenge_id INT UNSIGNED NOT NULL,
        content TEXT NOT NULL,
        announcement_id INT UNSIGNED NULL,
        FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// The caller holds the challenge row lock. Keep disabled challenges private.
function announcePendingHints(PDO $pdo, int $challengeId, int $adminId): void {
    $stmt = $pdo->prepare('SELECT h.id, c.title FROM challenge_hints h
        JOIN challenges c ON c.id = h.challenge_id
        WHERE c.id = ? AND c.is_enabled = 1 AND h.announcement_id IS NULL
        ORDER BY h.id FOR UPDATE');
    $stmt->execute([$challengeId]);
    $pending = $stmt->fetchAll();
    if (!$pending) return;

    $post = $pdo->prepare("INSERT INTO announcements (title, content, category, author_id)
        VALUES ('New challenge hint', ?, 'Challenge Release', ?)");
    $mark = $pdo->prepare('UPDATE challenge_hints SET announcement_id = ? WHERE id = ?');
    foreach ($pending as $hint) {
        $post->execute(["A new hint is available for “{$hint['title']}”. Open the challenge and select Hints to view it.", $adminId]);
        $mark->execute([(int)$pdo->lastInsertId(), $hint['id']]);
    }
}

class HintRequestError extends RuntimeException {}

function challengeHints(PDO $pdo, array $user, string $action, array $input): array {
    $challengeId = (int)($input['challenge_id'] ?? 0);
    $hintId = (int)($input['hint_id'] ?? 0);
    $admin = $user['role'] === 'admin';
    $writing = !in_array($action, ['list', 'unlock'], true);
    $lock = $writing ? ' FOR UPDATE' : '';

    $stmt = $pdo->prepare("SELECT u.role FROM users u LEFT JOIN teams t ON t.id = u.team_id
        WHERE u.id = ? AND u.is_active = 1 AND (u.suspended_until IS NULL OR u.suspended_until <= NOW())
        AND (t.suspended_until IS NULL OR t.suspended_until <= NOW())" . $lock);
    $stmt->execute([$user['id']]);
    $account = $stmt->fetch();
    if (!$account || $account['role'] !== $user['role']) {
        throw new HintRequestError('Hints are unavailable for this account.', 403);
    }
    $stmt = $pdo->prepare('SELECT is_enabled FROM challenges WHERE id = ?' . $lock);
    $stmt->execute([$challengeId]);
    $enabled = $stmt->fetchColumn();
    if ($enabled === false || (!$admin && !$enabled)) {
        throw new HintRequestError('Challenge unavailable.', 404);
    }

    if ($action === 'list') {
        $fields = $admin ? 'id, content' : 'id';
        $stmt = $pdo->prepare("SELECT $fields FROM challenge_hints WHERE challenge_id = ? ORDER BY id");
        $stmt->execute([$challengeId]);
        return ['hints' => $stmt->fetchAll()];
    }

    if ($action !== 'unlock' && !$admin) {
        throw new HintRequestError('Administrator privileges required.', 403);
    }
    if ($action !== 'create') {
        $stmt = $pdo->prepare('SELECT content, announcement_id FROM challenge_hints WHERE id = ? AND challenge_id = ?' . $lock);
        $stmt->execute([$hintId, $challengeId]);
        $hint = $stmt->fetch();
        if (!$hint) throw new HintRequestError('Hint no longer available.', 404);
    }

    if ($action === 'unlock') {
        return ['content' => $hint['content']];
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([$hint['announcement_id']]);
        $pdo->prepare('DELETE FROM challenge_hints WHERE id = ?')->execute([$hintId]);
        return [];
    }

    $content = is_string($input['content'] ?? null) ? trim($input['content']) : '';
    if ($content === '' || strlen($content) > 16000) {
        throw new HintRequestError('Enter hint text up to 4,000 characters.', 400);
    }
    if ($action === 'create') {
        $pdo->prepare('INSERT INTO challenge_hints (challenge_id, content) VALUES (?, ?)')
            ->execute([$challengeId, $content]);
        $hintId = (int)$pdo->lastInsertId();
        announcePendingHints($pdo, $challengeId, $user['id']);
    } else {
        $pdo->prepare('UPDATE challenge_hints SET content = ? WHERE id = ?')
            ->execute([$content, $hintId]);
    }
    return ['id' => $hintId, 'published' => (bool)$enabled];
}
