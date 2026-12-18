<?php
declare(strict_types=1);

require_once __DIR__ . '/_helpers.php';

requireMethod(['POST']);
$pdo = getDB();
$user = apiRequireAuth($pdo);

$token = extractBearerToken();
if ($token !== null) {
    $hash = hash('sha256', $token);
    $pdo->prepare('DELETE FROM api_tokens WHERE token_hash = ? AND user_id = ?')
        ->execute([$hash, (int) $user['id']]);
}

jsonResponse([
    'success' => true,
    'message' => 'Logged out and token revoked.',
]);
