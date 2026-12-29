<?php

// Run before opening a transaction. MySQL DDL implicitly commits.
function ensureHintStorage(PDO $pdo): void {
    $count = $pdo->query("SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name IN ('challenge_hints', 'hint_unlocks')")->fetchColumn();
    if ((int)$count === 2) return;

    $pdo->exec("CREATE TABLE IF NOT EXISTS challenge_hints (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        challenge_id INT UNSIGNED NOT NULL,
        content TEXT NOT NULL,
        cost INT UNSIGNED NOT NULL DEFAULT 0,
        announcement_id INT UNSIGNED NULL,
        FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS hint_unlocks (
        team_id INT UNSIGNED NOT NULL,
        hint_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        cost INT UNSIGNED NOT NULL,
        unlocked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (team_id, hint_id),
        FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
        FOREIGN KEY (hint_id) REFERENCES challenge_hints(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function teamHintSpend(PDO $pdo, int $teamId): int {
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(cost), 0) FROM hint_unlocks WHERE team_id = ?');
    $stmt->execute([$teamId]);
    return (int)$stmt->fetchColumn();
}

function hintBalance(PDO $pdo, int $teamId): int {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(s.points), 0) FROM solves s
        JOIN users u ON u.id = s.user_id
        WHERE u.team_id = ? AND u.role = 'participant' AND u.is_active = 1");
    $stmt->execute([$teamId]);
    return (int)$stmt->fetchColumn() - teamHintSpend($pdo, $teamId);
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
    $writing = $action !== 'list';
    $lock = $writing ? ' FOR UPDATE' : '';

    // Serialize purchases on the team row before reading its balance. The unique
    // team/hint key also protects against retries from a second teammate.
    $stmt = $pdo->prepare("SELECT u.role, u.team_id FROM users u LEFT JOIN teams t ON t.id = u.team_id
        WHERE u.id = ? AND u.is_active = 1 AND (u.suspended_until IS NULL OR u.suspended_until <= NOW())
        AND (t.suspended_until IS NULL OR t.suspended_until <= NOW())" . $lock);
    $stmt->execute([$user['id']]);
    $account = $stmt->fetch();
    if (!$account || $account['role'] !== $user['role']) {
        throw new HintRequestError('Hints are unavailable for this account.', 403);
    }
    $teamId = (int)$account['team_id'];
    $stmt = $pdo->prepare('SELECT is_enabled FROM challenges WHERE id = ?' . $lock);
    $stmt->execute([$challengeId]);
    $enabled = $stmt->fetchColumn();
    if ($enabled === false || (!$admin && !$enabled)) {
        throw new HintRequestError('Challenge unavailable.', 404);
    }

    if ($action === 'list') {
        $stmt = $pdo->prepare('SELECT h.id, h.cost, u.cost AS paid,
            CASE WHEN ? = 1 OR u.hint_id IS NOT NULL THEN h.content END AS content
            FROM challenge_hints h LEFT JOIN hint_unlocks u ON u.hint_id = h.id AND u.team_id = ?
            WHERE h.challenge_id = ? ORDER BY h.id');
        $stmt->execute([(int)$admin, $teamId, $challengeId]);
        return ['hints' => $stmt->fetchAll(), 'balance' => $teamId ? hintBalance($pdo, $teamId) : null];
    }

    if ($action !== 'unlock' && !$admin) {
        throw new HintRequestError('Administrator privileges required.', 403);
    }
    if ($action !== 'create') {
        $stmt = $pdo->prepare('SELECT * FROM challenge_hints WHERE id = ? AND challenge_id = ? FOR UPDATE');
        $stmt->execute([$hintId, $challengeId]);
        $hint = $stmt->fetch();
        if (!$hint) throw new HintRequestError('Hint no longer available.', 404);
    }

    if ($action === 'unlock') {
        if ($admin) throw new HintRequestError('Use the admin preview to view hints.', 403);
        $cost = (int)$hint['cost'];
        $previous = $pdo->prepare('SELECT cost FROM hint_unlocks WHERE team_id = ? AND hint_id = ?');
        $previous->execute([$teamId, $hintId]);
        $paid = $previous->fetchColumn();
        if ($paid === false) {
            if (($input['expected_cost'] ?? null) !== $cost) {
                throw new HintRequestError('The price changed. Review the new cost before unlocking.', 409);
            }
            if ($cost > 0 && (!$teamId || ($input['confirmed'] ?? false) !== true)) {
                throw new HintRequestError('Team membership and confirmation are required.', 403);
            }
            if ($cost > 0 && hintBalance($pdo, $teamId) < $cost) {
                throw new HintRequestError('Your team does not have enough points.', 409);
            }
            if ($teamId) {
                $pdo->prepare('INSERT INTO hint_unlocks (team_id, hint_id, user_id, cost) VALUES (?, ?, ?, ?)')
                    ->execute([$teamId, $hintId, $user['id'], $cost]);
            }
            $paid = $cost;
        }
        return ['content' => $hint['content'], 'paid' => (int)$paid,
            'balance' => $teamId ? hintBalance($pdo, $teamId) : null];
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([$hint['announcement_id']]);
        $pdo->prepare('DELETE FROM challenge_hints WHERE id = ?')->execute([$hintId]);
        return [];
    }

    $content = is_string($input['content'] ?? null) ? trim($input['content']) : '';
    $cost = $input['cost'] ?? null;
    if ($content === '' || strlen($content) > 16000 || !is_int($cost) || $cost < 0 || $cost > 2147483647) {
        throw new HintRequestError('Enter hint text and a non-negative whole number of points.', 400);
    }
    if ($action === 'create') {
        $pdo->prepare('INSERT INTO challenge_hints (challenge_id, content, cost) VALUES (?, ?, ?)')
            ->execute([$challengeId, $content, $cost]);
        $hintId = (int)$pdo->lastInsertId();
        announcePendingHints($pdo, $challengeId, $user['id']);
    } else {
        $pdo->prepare('UPDATE challenge_hints SET content = ?, cost = ? WHERE id = ?')
            ->execute([$content, $cost, $hintId]);
    }
    return ['id' => $hintId, 'published' => (bool)$enabled];
}
