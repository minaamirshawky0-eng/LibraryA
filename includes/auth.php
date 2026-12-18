<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.php';

/**
 * Escapes HTML special characters safely.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Returns the currently logged-in user array or null.
 */
function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $cached = false;
    static $user = null;

    if ($cached) {
        return $user;
    }

    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT id, name, email, role, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();

    $cached = true;
    if (!$row) {
        unset($_SESSION['user_id']);
        $user = null;
        return null;
    }

    $user = $row;
    return $user;
}

function isLoggedIn(): bool
{
    return currentUser() !== null;
}

function isAdmin(): bool
{
    $user = currentUser();
    return $user !== null && $user['role'] === 'admin';
}

function requireLogin(): array
{
    $user = currentUser();
    if ($user === null) {
        setFlash('error', 'يرجى تسجيل الدخول أولاً للمتابعة.');
        header('Location: login.php');
        exit;
    }
    return $user;
}

function requireAdmin(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'admin') {
        setFlash('error', 'غير مصرح لك بالوصول إلى لوحة الإدارة.');
        header('Location: index.php');
        exit;
    }
    return $user;
}

function loginUser(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}

function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        setFlash('error', 'انتهت صلاحية الجلسة الأمنية، يرجى إعادة المحاولة.');
        $back = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        header('Location: ' . $back);
        exit;
    }
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

function consumeFlashes(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return is_array($messages) ? $messages : [];
}

/**
 * Returns Arabic label and CSS badge class for a request status.
 */
function statusMeta(string $status): array
{
    $map = [
        'pending' => ['label' => 'قيد المراجعة', 'class' => 'badge-pending'],
        'approved' => ['label' => 'تمت الموافقة', 'class' => 'badge-approved'],
        'rejected' => ['label' => 'مرفوض', 'class' => 'badge-rejected'],
        'returned' => ['label' => 'تم الإرجاع', 'class' => 'badge-returned'],
        'cancelled' => ['label' => 'ملغي', 'class' => 'badge-cancelled'],
    ];

    return $map[$status] ?? ['label' => $status, 'class' => 'badge-cancelled'];
}

function requestTypeLabel(string $type): string
{
    return $type === 'reserve' ? 'حجز (Reserve)' : 'استعارة (Borrow)';
}

/**
 * Formats remaining or overdue days relative to today for an approved due date.
 */
function dueStatusInfo(?string $dueDate, string $status): ?array
{
    if ($status !== 'approved' || empty($dueDate)) {
        return null;
    }

    $today = new DateTimeImmutable('today');
    $due = DateTimeImmutable::createFromFormat('Y-m-d', $dueDate);
    if (!$due) {
        return null;
    }

    $diffDays = (int) $today->diff($due)->format('%r%a');
    if ($diffDays < 0) {
        return [
            'text' => 'متأخر بمقدار ' . abs($diffDays) . ' يوم',
            'class' => 'due-overdue',
        ];
    }
    if ($diffDays === 0) {
        return [
            'text' => 'مستحق الإرجاع اليوم',
            'class' => 'due-soon',
        ];
    }
    if ($diffDays <= 3) {
        return [
            'text' => 'متبقي ' . $diffDays . ' أيام',
            'class' => 'due-soon',
        ];
    }

    return [
        'text' => 'متبقي ' . $diffDays . ' يوم',
        'class' => 'due-ok',
    ];
}
