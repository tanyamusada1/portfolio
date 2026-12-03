<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$userId = requireApiUserId();
$body = readJsonBody();
$id = (int)($body['id'] ?? 0);
$title = trim((string)($body['title'] ?? ''));

if ($id <= 0 || $title === '' || mb_strlen($title) > 120) {
    jsonResponse(['error' => 'Please provide a valid task and title (1-120 characters).'], 400);
}

try {
    $stmt = getDb()->prepare('UPDATE tasks SET title = ? WHERE id = ? AND user_id = ?');
    $stmt->execute([$title, $id, $userId]);

    if ($stmt->rowCount() === 0) {
        $check = getDb()->prepare('SELECT id FROM tasks WHERE id = ? AND user_id = ?');
        $check->execute([$id, $userId]);
        if (!$check->fetch()) {
            jsonResponse(['error' => 'Task not found.'], 404);
        }
    }

    jsonResponse(['updated' => true]);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Could not update task.'], 500);
}