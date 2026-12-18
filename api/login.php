<?php
declare(strict_types=1);

require_once __DIR__ . '/_helpers.php';

requireMethod(['POST']);
$pdo = getDB();
$data = getRequestData();

$email = strtolower(trim((string) ($data['email'] ?? '')));
$password = (string) ($data['password'] ?? '');

if ($email === '' || $password === '') {
    jsonError('Email and password are required.', 422);
}

$stmt = $pdo->prepare('SELECT id, name, email, password_hash, role, created_at FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$account = $stmt->fetch();

if (!$account || !password_verify($password, $account['password_hash'])) {
    jsonError('Invalid email or password.', 401);
}

$tokenInfo = issueApiToken($pdo, (int) $account['id']);

jsonResponse([
    'success' => true,
    'message' => 'Logged in successfully.',
    'token' => $tokenInfo['token'],
    'token_type' => $tokenInfo['token_type'],
    'expires_at' => $tokenInfo['expires_at'],
    'user' => [
        'id' => (int) $account['id'],
        'name' => $account['name'],
        'email' => $account['email'],
        'role' => $account['role'],
    ],
]);
