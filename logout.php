<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    logoutUser();
    session_start();
    setFlash('info', 'تم تسجيل الخروج بنجاح.');
}

header('Location: index.php');
exit;
