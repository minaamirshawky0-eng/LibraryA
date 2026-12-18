<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireLogin();
$pdo = getDB();

// Handle user actions: cancel pending request, mark notifications as read
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'cancel') {
        $requestId = (int) ($_POST['request_id'] ?? 0);

        $stmt = $pdo->prepare(
            "UPDATE borrow_requests SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'pending'"
        );
        $stmt->execute([$requestId, (int) $user['id']]);

        if ($stmt->rowCount() > 0) {
            setFlash('info', 'تم إلغاء الطلب بنجاح.');
        } else {
            setFlash('error', 'تعذر إلغاء الطلب؛ ربما تمت مراجعته بالفعل.');
        }

        header('Location: my_requests.php');
        exit;
    }

    if ($action === 'mark_read') {
        $notifId = (int) ($_POST['notification_id'] ?? 0);
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')
            ->execute([$notifId, (int) $user['id']]);
        header('Location: my_requests.php');
        exit;
    }

    if ($action === 'mark_all_read') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')
            ->execute([(int) $user['id']]);
        setFlash('success', 'تم تحديد جميع الإشعارات كمقروءة.');
        header('Location: my_requests.php');
        exit;
    }
}

$filterStatus = (string) ($_GET['status'] ?? 'all');
$allowedFilters = ['all', 'pending', 'approved', 'rejected', 'returned', 'cancelled'];
if (!in_array($filterStatus, $allowedFilters, true)) {
    $filterStatus = 'all';
}

// Summary counts for this user
$countsStmt = $pdo->prepare(
    'SELECT status, COUNT(*) AS cnt FROM borrow_requests WHERE user_id = ? GROUP BY status'
);
$countsStmt->execute([(int) $user['id']]);
$statusCounts = [];
foreach ($countsStmt->fetchAll() as $row) {
    $statusCounts[$row['status']] = (int) $row['cnt'];
}
$totalMine = array_sum($statusCounts);

$sql = '
    SELECT
        r.*,
        b.title AS book_title,
        b.author AS book_author,
        b.category AS book_category,
        b.available_copies
    FROM borrow_requests r
    INNER JOIN books b ON b.id = r.book_id
    WHERE r.user_id = ?
';
$params = [(int) $user['id']];

if ($filterStatus !== 'all') {
    $sql .= ' AND r.status = ?';
    $params[] = $filterStatus;
}

$sql .= ' ORDER BY r.requested_at DESC, r.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll();

// Fetch notifications for this user
$notifListStmt = $pdo->prepare(
    'SELECT * FROM notifications WHERE user_id = ? ORDER BY is_read ASC, created_at DESC, id DESC LIMIT 10'
);
$notifListStmt->execute([(int) $user['id']]);
$notifications = $notifListStmt->fetchAll();
$hasUnread = false;
foreach ($notifications as $n) {
    if ((int) $n['is_read'] === 0) {
        $hasUnread = true;
        break;
    }
}

$pageTitle = 'طلباتي ومواعيد الإرجاع — مكتبة المعرفة';
require_once __DIR__ . '/includes/header.php';
?>

<div class="section-head">
  <div>
    <h1 style="margin: 0; color: var(--primary);">طلباتي ومواعيد الإرجاع</h1>
    <p class="muted" style="margin: 0.25rem 0 0;">تابع حالة طلبات الاستعارة والحجز ومواعيد إرجاع الكتب الخاصة بك.</p>
  </div>
  <a href="index.php" class="btn btn-primary btn-sm">تصفح المزيد من الكتب</a>
</div>

<div class="stats-grid">
  <div class="stat-card">
    <span>إجمالي الطلبات</span>
    <strong><?= $totalMine ?></strong>
  </div>
  <div class="stat-card">
    <span>قيد المراجعة</span>
    <strong><?= $statusCounts['pending'] ?? 0 ?></strong>
  </div>
  <div class="stat-card">
    <span>كتب مستعارة حالياً</span>
    <strong><?= $statusCounts['approved'] ?? 0 ?></strong>
  </div>
  <div class="stat-card">
    <span>كتب تم إرجاعها</span>
    <strong><?= $statusCounts['returned'] ?? 0 ?></strong>
  </div>
</div>

<?php if (!empty($notifications)): ?>
  <section class="card notif-panel" aria-label="رسائل وإشعارات إدارة المكتبة">
    <div class="section-head" style="margin-bottom: 0.75rem;">
      <h2 style="margin: 0; font-size: 1.1rem;">رسائل وإشعارات إدارة المكتبة</h2>
      <?php if ($hasUnread): ?>
        <form method="post" action="my_requests.php" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="action" value="mark_all_read">
          <button type="submit" class="btn btn-outline btn-sm">تحديد الكل كمقروء</button>
        </form>
      <?php endif; ?>
    </div>

    <div class="notif-list">
      <?php foreach ($notifications as $notif): ?>
        <?php $unread = (int) $notif['is_read'] === 0; ?>
        <div class="notif-item <?= $unread ? 'notif-unread' : '' ?>">
          <div class="notif-content">
            <div class="notif-title-row">
              <strong><?= e($notif['title']) ?></strong>
              <?php if ($unread): ?>
                <span class="badge badge-approved">جديد</span>
              <?php endif; ?>
            </div>
            <p class="notif-msg"><?= e($notif['message']) ?></p>
            <small class="muted"><?= e(date('Y-m-d H:i', strtotime($notif['created_at']))) ?></small>
          </div>
          <?php if ($unread): ?>
            <form method="post" action="my_requests.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
              <input type="hidden" name="action" value="mark_read">
              <input type="hidden" name="notification_id" value="<?= (int) $notif['id'] ?>">
              <button type="submit" class="btn btn-outline btn-sm">تمت القراءة</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<div class="tabs-bar">
  <a href="my_requests.php?status=all" class="tab-link <?= $filterStatus === 'all' ? 'active' : '' ?>">الكل (<?= $totalMine ?>)</a>
  <a href="my_requests.php?status=pending" class="tab-link <?= $filterStatus === 'pending' ? 'active' : '' ?>">قيد المراجعة (<?= $statusCounts['pending'] ?? 0 ?>)</a>
  <a href="my_requests.php?status=approved" class="tab-link <?= $filterStatus === 'approved' ? 'active' : '' ?>">تمت الموافقة (<?= $statusCounts['approved'] ?? 0 ?>)</a>
  <a href="my_requests.php?status=rejected" class="tab-link <?= $filterStatus === 'rejected' ? 'active' : '' ?>">مرفوض (<?= $statusCounts['rejected'] ?? 0 ?>)</a>
  <a href="my_requests.php?status=returned" class="tab-link <?= $filterStatus === 'returned' ? 'active' : '' ?>">تم الإرجاع (<?= $statusCounts['returned'] ?? 0 ?>)</a>
</div>

<?php if (empty($requests)): ?>
  <div class="empty-state">
    <h3>لا توجد طلبات في هذه القائمة حتى الآن</h3>
    <p>يمكنك استعراض قائمة الكتب واختيار أي كتاب للاستعارة أو الحجز.</p>
    <a href="index.php" class="btn btn-primary">الذهاب إلى قائمة الكتب</a>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>الكتاب</th>
          <th>نوع الطلب</th>
          <th>الحالة</th>
          <th>تاريخ الطلب</th>
          <th>موعد الإرجاع</th>
          <th>ملاحظات</th>
          <th>إجراء</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($requests as $req): ?>
          <?php
            $meta = statusMeta($req['status']);
            $dueInfo = dueStatusInfo($req['due_date'], $req['status']);
          ?>
          <tr>
            <td>
              <strong><a href="book.php?id=<?= (int) $req['book_id'] ?>"><?= e($req['book_title']) ?></a></strong>
              <div class="muted" style="font-size: 0.82rem;">
                <?= e($req['book_author']) ?> &bull; <?= e($req['book_category']) ?>
              </div>
            </td>
            <td>
              <?= e(requestTypeLabel($req['request_type'])) ?>
              <div class="muted" style="font-size: 0.8rem;">المدة المطلوبة: <?= (int) $req['requested_days'] ?> يوم</div>
            </td>
            <td>
              <span class="badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span>
            </td>
            <td>
              <?= e(date('Y-m-d', strtotime($req['requested_at']))) ?>
              <?php if (!empty($req['reviewed_at'])): ?>
                <div class="muted" style="font-size: 0.78rem;">تمت المراجعة: <?= e(date('Y-m-d', strtotime($req['reviewed_at']))) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($req['status'] === 'approved' && !empty($req['due_date'])): ?>
                <strong><?= e($req['due_date']) ?></strong>
                <?php if ($dueInfo): ?>
                  <div><span class="due-tag <?= e($dueInfo['class']) ?>"><?= e($dueInfo['text']) ?></span></div>
                <?php endif; ?>
              <?php elseif ($req['status'] === 'returned' && !empty($req['returned_at'])): ?>
                <span class="muted">أُرجع بتاريخ <?= e(date('Y-m-d', strtotime($req['returned_at']))) ?></span>
              <?php else: ?>
                <span class="muted">يتحدد بعد الموافقة</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!empty($req['admin_note'])): ?>
                <div><strong>رد الإدارة:</strong> <?= e($req['admin_note']) ?></div>
              <?php endif; ?>
              <?php if (!empty($req['user_note'])): ?>
                <div class="muted"><strong>ملاحظتك:</strong> <?= e($req['user_note']) ?></div>
              <?php endif; ?>
              <?php if (empty($req['admin_note']) && empty($req['user_note'])): ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($req['status'] === 'pending'): ?>
                <form method="post" action="my_requests.php" class="inline-form">
                  <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                  <input type="hidden" name="action" value="cancel">
                  <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                  <button type="submit" class="btn btn-outline btn-sm" onclick="return confirm('هل أنت متأكد من إلغاء هذا الطلب؟');">
                    إلغاء الطلب
                  </button>
                </form>
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
