<?php
declare(strict_types=1);

require_once __DIR__ . '/_helpers.php';

requireMethod(['GET']);
$pdo = getDB();
$user = apiRequireAuth($pdo);

$notifStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
$notifStmt->execute([(int) $user['id']]);
$unreadCount = (int) $notifStmt->fetchColumn();

jsonResponse([
    'success' => true,
    'user' => [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'created_at' => $user['created_at'],
        'unread_notifications' => $unreadCount,
    ],
]);
