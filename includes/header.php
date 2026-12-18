<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$user = currentUser();
$flashes = consumeFlashes();

$pendingAdminCount = 0;
$unreadNotifCount = 0;
if ($user) {
    $notifStmt = getDB()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $notifStmt->execute([(int) $user['id']]);
    $unreadNotifCount = (int) $notifStmt->fetchColumn();

    if ($user['role'] === 'admin') {
        $pendingAdminCount = (int) getDB()
            ->query("SELECT COUNT(*) FROM borrow_requests WHERE status = 'pending'")
            ->fetchColumn();
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'مكتبة المعرفة — نظام استعارة الكتب') ?></title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a href="index.php" class="brand">
        <span class="brand-mark" aria-hidden="true">📚</span>
        <span class="brand-text">
          <strong>مكتبة المعرفة</strong>
          <small>نظام استعارة وحجز الكتب</small>
        </span>
      </a>

      <nav class="main-nav" aria-label="التنقل الرئيسي">
        <a href="index.php" class="nav-link <?= $currentPage === 'index.php' || $currentPage === 'book.php' ? 'active' : '' ?>">
          قائمة الكتب
        </a>
        <?php if ($user): ?>
          <a href="my_requests.php" class="nav-link <?= $currentPage === 'my_requests.php' ? 'active' : '' ?>">
            طلباتي ومواعيد الإرجاع
            <?php if ($unreadNotifCount > 0): ?>
              <span class="nav-pill nav-pill-info" title="رسائل غير مقروءة"><?= $unreadNotifCount ?></span>
            <?php endif; ?>
          </a>
          <?php if ($user['role'] === 'admin'): ?>
            <a href="admin.php" class="nav-link <?= $currentPage === 'admin.php' ? 'active' : '' ?>">
              لوحة الإدارة
              <?php if ($pendingAdminCount > 0): ?>
                <span class="nav-pill"><?= $pendingAdminCount ?></span>
              <?php endif; ?>
            </a>
          <?php endif; ?>
        <?php endif; ?>
      </nav>

      <div class="auth-actions">
        <?php if ($user): ?>
          <div class="user-chip">
            <span class="user-name"><?= e($user['name']) ?></span>
            <span class="role-tag <?= $user['role'] === 'admin' ? 'role-admin' : '' ?>">
              <?= $user['role'] === 'admin' ? 'مدير' : 'عضو' ?>
            </span>
          </div>
          <form action="logout.php" method="post" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="btn btn-outline btn-sm">تسجيل الخروج</button>
          </form>
        <?php else: ?>
          <a href="login.php" class="btn btn-outline btn-sm <?= $currentPage === 'login.php' ? 'active' : '' ?>">تسجيل الدخول</a>
          <a href="register.php" class="btn btn-primary btn-sm <?= $currentPage === 'register.php' ? 'active' : '' ?>">حساب جديد</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="container page-main">
    <?php if ($user && $unreadNotifCount > 0 && $currentPage !== 'my_requests.php'): ?>
      <div class="alert alert-success notif-banner" role="status">
        <span>لديك <strong><?= $unreadNotifCount ?></strong> رسالة جديدة من إدارة المكتبة بخصوص طلبات الاستعارة.</span>
        <a href="my_requests.php" class="btn btn-success btn-sm">عرض الرسائل</a>
      </div>
    <?php endif; ?>
    <?php if (!empty($flashes)): ?>
      <div class="flash-stack" role="status" aria-live="polite">
        <?php foreach ($flashes as $flash): ?>
          <div class="alert alert-<?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
