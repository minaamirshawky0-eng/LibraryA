<?php
declare(strict_types=1);

require_once __DIR__ . '/_helpers.php';

requireMethod(['POST']);
$pdo = getDB();
$data = getRequestData();

$name = trim((string) ($data['name'] ?? ''));
$email = strtolower(trim((string) ($data['email'] ?? '')));
$password = (string) ($data['password'] ?? '');

if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
    jsonError('Name must be between 2 and 120 characters.', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonError('Valid email address is required.', 422);
}
if (strlen($password) < 6) {
    jsonError('Password must be at least 6 characters.', 422);
}

$check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$check->execute([$email]);
if ($check->fetch()) {
    jsonError('Email is already registered.', 409);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
$stmt->execute([$name, $email, $hash, 'user']);

$userId = (int) $pdo->lastInsertId();
$tokenInfo = issueApiToken($pdo, $userId);

jsonResponse([
    'success' => true,
    'message' => 'Account registered successfully.',
    'token' => $tokenInfo['token'],
    'token_type' => $tokenInfo['token_type'],
    'expires_at' => $tokenInfo['expires_at'],
    'user' => [
        'id' => $userId,
        'name' => $name,
        'email' => $email,
        'role' => 'user',
    ],
], 201);
