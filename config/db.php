<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_PORT = '3306';
const DB_NAME = 'library_a';
const DB_USER = 'root';
const DB_PASS = '';

/**
 * Returns a shared PDO instance connected to the library_a database.
 * Automatically initializes schema and sample data if the database does not exist yet.
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

        // Verify schema exists; bootstrap if database was created empty.
        $tableCheck = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
        if (!$tableCheck) {
            bootstrapDatabase($pdo);
        } else {
            if (!$pdo->query("SHOW TABLES LIKE 'notifications'")->fetchColumn()) {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS `notifications` (
                      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                      `user_id` INT UNSIGNED NOT NULL,
                      `request_id` INT UNSIGNED DEFAULT NULL,
                      `title` VARCHAR(180) NOT NULL,
                      `message` TEXT NOT NULL,
                      `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                      `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                      PRIMARY KEY (`id`),
                      KEY `idx_notifications_user` (`user_id`, `is_read`),
                      CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                      CONSTRAINT `fk_notifications_request` FOREIGN KEY (`request_id`) REFERENCES `borrow_requests` (`id`) ON DELETE SET NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
            if (!$pdo->query("SHOW TABLES LIKE 'api_tokens'")->fetchColumn()) {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS `api_tokens` (
                      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                      `user_id` INT UNSIGNED NOT NULL,
                      `token_hash` CHAR(64) NOT NULL,
                      `expires_at` DATETIME NOT NULL,
                      `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                      PRIMARY KEY (`id`),
                      UNIQUE KEY `uniq_api_token_hash` (`token_hash`),
                      KEY `idx_api_tokens_user` (`user_id`),
                      CONSTRAINT `fk_api_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
        }

        return $pdo;
    } catch (PDOException $e) {
        // Error 1049 = Unknown database: create and seed automatically.
        if ((int) ($e->errorInfo[1] ?? 0) === 1049) {
            try {
                $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
                $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, $options);
                $serverPdo->exec(
                    'CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
                );

                $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                bootstrapDatabase($pdo);
                return $pdo;
            } catch (PDOException $inner) {
                renderDbError($inner->getMessage());
            }
        }

        renderDbError($e->getMessage());
    }
}

/**
 * Executes database.sql statements to create tables and seed initial data.
 */
function bootstrapDatabase(PDO $pdo): void
{
    $sqlPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database.sql';
    if (!is_readable($sqlPath)) {
        return;
    }

    $sql = file_get_contents($sqlPath);
    if ($sql === false) {
        return;
    }

    // Remove single-line SQL comments and split statements safely.
    $lines = preg_split('/\R/', $sql) ?: [];
    $cleanLines = array_filter($lines, static function (string $line): bool {
        $trimmed = ltrim($line);
        return $trimmed !== '' && strpos($trimmed, '--') !== 0;
    });

    $statements = explode(';', implode("\n", $cleanLines));
    foreach ($statements as $statement) {
        $stmt = trim($statement);
        if ($stmt === '') {
            continue;
        }
        if (stripos($stmt, 'CREATE DATABASE') === 0 || stripos($stmt, 'USE ') === 0) {
            continue;
        }
        $pdo->exec($stmt);
    }
}

/**
 * Displays a friendly Arabic error page when MySQL is unavailable.
 */
function renderDbError(string $detail): never
{
    http_response_code(503);
    $safeDetail = htmlspecialchars($detail, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>خطأ في الاتصال بقاعدة البيانات</title>
  <style>
    body { font-family: Tahoma, Arial, sans-serif; background: #f8f6f1; color: #1f2937; margin: 0; padding: 2rem; }
    .box { max-width: 620px; margin: 3rem auto; background: #fff; border: 1px solid #e5e0d5; border-radius: 14px; padding: 2rem; box-shadow: 0 10px 25px rgba(0,0,0,0.06); }
    h1 { color: #9b2226; margin-top: 0; font-size: 1.4rem; }
    code { display: block; background: #f3f4f6; padding: 0.75rem 1rem; border-radius: 8px; direction: ltr; text-align: left; overflow-x: auto; margin-top: 1rem; font-size: 0.85rem; }
  </style>
</head>
<body>
  <div class="box">
    <h1>تعذر الاتصال بخادم قاعدة البيانات MySQL</h1>
    <p>يرجى التأكد من تشغيل خدمة <strong>MySQL</strong> من لوحة تحكم XAMPP، ثم إعادة تحميل الصفحة.</p>
    <p>إعدادات الاتصال الحالية في <code>config/db.php</code>: المستخدم <strong>root</strong> بدون كلمة مرور، وقاعدة البيانات <strong>library_a</strong>.</p>
    <code>{$safeDetail}</code>
  </div>
</body>
</html>
HTML;
    exit;
}
