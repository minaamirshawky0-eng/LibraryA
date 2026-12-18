<?php
declare(strict_types=1);

require_once __DIR__ . '/_helpers.php';

$method = requireMethod(['GET', 'POST', 'PATCH']);
$pdo = getDB();
$user = apiRequireAuth($pdo);

if ($method === 'GET') {
    $unreadOnly = ($_GET['unread_only'] ?? '') === '1';

    $sql = 'SELECT id, user_id, request_id, title, message, is_read, created_at FROM notifications WHERE user_id = ?';
    if ($unreadOnly) {
        $sql .= ' AND is_read = 0';
    }
    $sql .= ' ORDER BY is_read ASC, created_at DESC, id DESC LIMIT 50';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([(int) $user['id']]);
    $rows = $stmt->fetchAll();

    $unreadCountStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $unreadCountStmt->execute([(int) $user['id']]);
    $unreadCount = (int) $unreadCountStmt->fetchColumn();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['request_id'] = $row['request_id'] !== null ? (int) $row['request_id'] : null;
        $row['is_read'] = (bool) $row['is_read'];
    }
    unset($row);

    jsonResponse([
        'success' => true,
        'unread_count' => $unreadCount,
        'count' => count($rows),
        'data' => $rows,
    ]);
}

// POST / PATCH: mark one or all notifications as read
$data = getRequestData();
$markAll = !empty($data['mark_all']);
$notifId = (int) ($data['notification_id'] ?? $data['id'] ?? 0);

if ($markAll) {
    $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
    $stmt->execute([(int) $user['id']]);
    jsonResponse([
        'success' => true,
        'message' => 'All notifications marked as read.',
        'updated' => $stmt->rowCount(),
    ]);
}

if ($notifId <= 0) {
    jsonError('Provide notification_id or mark_all: true.', 422);
}

$stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
$stmt->execute([$notifId, (int) $user['id']]);

if ($stmt->rowCount() === 0) {
    jsonError('Notification not found.', 404);
}

jsonResponse([
    'success' => true,
    'message' => 'Notification marked as read.',
]);
