<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Token');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * Outputs a JSON response and terminates execution.
 */
function jsonResponse(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function jsonError(string $message, int $statusCode = 400, array $extra = []): never
{
    jsonResponse(array_merge([
        'success' => false,
        'error' => $message,
    ], $extra), $statusCode);
}

/**
 * Reads request body from JSON or standard form POST/PUT parameters.
 */
function getRequestData(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    if (!empty($_POST)) {
        return $_POST;
    }

    return [];
}

function requireMethod(array $allowedMethods): string
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, $allowedMethods, true)) {
        jsonError('Method not allowed. Allowed: ' . implode(', ', $allowedMethods), 405);
    }
    return $method;
}

/**
 * Extracts Bearer token from Authorization header, X-API-Token header, or query fallback.
 */
function extractBearerToken(): ?string
{
    $candidates = [
        $_SERVER['HTTP_AUTHORIZATION'] ?? '',
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '',
        $_SERVER['HTTP_X_API_TOKEN'] ?? '',
    ];

    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $value) {
            $lower = strtolower((string) $key);
            if ($lower === 'authorization' || $lower === 'x-api-token') {
                $candidates[] = (string) $value;
            }
        }
    }

    foreach ($candidates as $header) {
        $header = trim((string) $header);
        if ($header === '') {
            continue;
        }
        if (stripos($header, 'Bearer ') === 0) {
            $token = trim(substr($header, 7));
            if ($token !== '') {
                return $token;
            }
        }
        if (preg_match('/^[a-f0-9]{64}$/i', $header)) {
            return $header;
        }
    }

    return null;
}

/**
 * Issues a new 7-day API token for a user.
 */
function issueApiToken(PDO $pdo, int $userId): array
{
    $plainToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $plainToken);
    $expiresAt = (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare('INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
    $stmt->execute([$userId, $tokenHash, $expiresAt]);

    return [
        'token' => $plainToken,
        'token_type' => 'Bearer',
        'expires_at' => $expiresAt,
    ];
}

/**
 * Returns the authenticated user via Bearer token (or active PHP session if present).
 */
function apiCurrentUser(PDO $pdo): ?array
{
    $token = extractBearerToken();
    if ($token !== null) {
        $hash = hash('sha256', $token);
        $stmt = $pdo->prepare('
            SELECT u.id, u.name, u.email, u.role, u.created_at
            FROM api_tokens t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.token_hash = ? AND t.expires_at > NOW()
            LIMIT 1
        ');
        $stmt->execute([$hash]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
        session_start();
    }
    if (!empty($_SESSION['user_id'])) {
        $stmt = $pdo->prepare('SELECT id, name, email, role, created_at FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    return null;
}

function apiRequireAuth(PDO $pdo): array
{
    $user = apiCurrentUser($pdo);
    if (!$user) {
        jsonError('Unauthorized. Please provide a valid Bearer token in Authorization header.', 401);
    }
    return $user;
}

function apiRequireAdmin(PDO $pdo): array
{
    $user = apiRequireAuth($pdo);
    if ($user['role'] !== 'admin') {
        jsonError('Forbidden. Admin privileges are required.', 403);
    }
    return $user;
}
