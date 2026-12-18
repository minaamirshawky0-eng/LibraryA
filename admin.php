<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$admin = requireAdmin();
$pdo = getDB();

## update 1

// Handle POST actions: approve, reject, mark_returned, add_book
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $redirectStatus = (string) ($_POST['redirect_status'] ?? 'pending');

    if ($action === 'approve' || $action === 'reject') {
        $requestId = (int) ($_POST['request_id'] ?? 0);
        $adminNote = trim((string) ($_POST['admin_note'] ?? ''));
        $customDueDate = trim((string) ($_POST['due_date'] ?? ''));

        if (mb_strlen($adminNote) > 500) {
            setFlash('error', 'ملاحظة الإدارة يجب أن لا تتجاوز 500 حرف.');
            header('Location: admin.php?status=' . urlencode($redirectStatus));
            exit;
        }

        try {
            $pdo->beginTransaction();

            $reqStmt = $pdo->prepare('SELECT * FROM borrow_requests WHERE id = ? FOR UPDATE');
            $reqStmt->execute([$requestId]);
            $req = $reqStmt->fetch();

            if (!$req || $req['status'] !== 'pending') {
                $pdo->rollBack();
                setFlash('error', 'الطلب غير موجود أو تمت مراجعته مسبقاً.');
                header('Location: admin.php?status=' . urlencode($redirectStatus));
                exit;
            }

            if ($action === 'approve') {
                $bookStmt = $pdo->prepare('SELECT id, title, available_copies FROM books WHERE id = ? FOR UPDATE');
                $bookStmt->execute([(int) $req['book_id']]);
                $book = $bookStmt->fetch();

                if (!$book || (int) $book['available_copies'] <= 0) {
                    $pdo->rollBack();
                    setFlash('error', 'لا توجد نسخ متاحة حالياً من كتاب "' . ($book['title'] ?? '') . '" للموافقة على الاستعارة.');
                    header('Location: admin.php?status=' . urlencode($redirectStatus));
                    exit;
                }

                $dueDateObj = DateTimeImmutable::createFromFormat('Y-m-d', $customDueDate);
                $today = new DateTimeImmutable('today');
                if (!$dueDateObj || $dueDateObj < $today) {
                    $days = max(1, (int) $req['requested_days']);
                    $dueDateObj = $today->modify('+' . $days . ' days');
                }

                $approvalDefaultNote = 'تمت الموافقة على طلب الاستعارة، وعليك الذهاب لاستلام الكتاب.';
                $storedAdminNote = $adminNote !== '' ? $adminNote : $approvalDefaultNote;

                $pdo->prepare('UPDATE books SET available_copies = available_copies - 1 WHERE id = ?')
                    ->execute([(int) $book['id']]);

                $pdo->prepare(
                    "UPDATE borrow_requests SET status = 'approved', reviewed_at = NOW(), due_date = ?, admin_note = ? WHERE id = ?"
                )->execute([
                    $dueDateObj->format('Y-m-d'),
                    $storedAdminNote,
                    $requestId,
                ]);

                $notifTitle = 'تمت الموافقة على طلب الاستعارة — ' . $book['title'];
                $notifMessage = 'تمت الموافقة على طلب الاستعارة لكتاب "' . $book['title']
                    . '"، وعليك الذهاب لاستلام الكتاب من المكتبة. موعد الإرجاع المحدد: '
                    . $dueDateObj->format('Y-m-d')
                    . ($adminNote !== '' ? ' | ملاحظة الإدارة: ' . $adminNote : '');

                $pdo->prepare(
                    'INSERT INTO notifications (user_id, request_id, title, message) VALUES (?, ?, ?, ?)'
                )->execute([
                    (int) $req['user_id'],
                    $requestId,
                    $notifTitle,
                    $notifMessage,
                ]);

                $pdo->commit();
                setFlash('success', 'تمت الموافقة على الطلب وإرسال إشعار للمستخدم لاستلام الكتاب (موعد الإرجاع: ' . $dueDateObj->format('Y-m-d') . ').');
            } else {
                $bookTitleStmt = $pdo->prepare('SELECT title FROM books WHERE id = ? LIMIT 1');
                $bookTitleStmt->execute([(int) $req['book_id']]);
                $bookTitle = (string) ($bookTitleStmt->fetchColumn() ?: 'الكتاب المطلوب');

                $storedRejectNote = $adminNote !== '' ? $adminNote : 'تم رفض الطلب من قبل الإدارة.';

                $pdo->prepare(
                    "UPDATE borrow_requests SET status = 'rejected', reviewed_at = NOW(), admin_note = ? WHERE id = ?"
                )->execute([
                    $storedRejectNote,
                    $requestId,
                ]);

                $pdo->prepare(
                    'INSERT INTO notifications (user_id, request_id, title, message) VALUES (?, ?, ?, ?)'
                )->execute([
                    (int) $req['user_id'],
                    $requestId,
                    'تحديث بخصوص طلب الاستعارة — ' . $bookTitle,
                    'تم رفض طلب الاستعارة لكتاب "' . $bookTitle . '".' . ($adminNote !== '' ? ' السبب: ' . $adminNote : ''),
                ]);

                $pdo->commit();
                setFlash('info', 'تم رفض الطلب وإرسال إشعار للمستخدم.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'حدث خطأ أثناء معالجة الطلب.');
        }

        header('Location: admin.php?status=' . urlencode($redirectStatus));
        exit;
    }

    if ($action === 'mark_returned') {
        $requestId = (int) ($_POST['request_id'] ?? 0);

        try {
            $pdo->beginTransaction();

            $reqStmt = $pdo->prepare('SELECT * FROM borrow_requests WHERE id = ? FOR UPDATE');
            $reqStmt->execute([$requestId]);
            $req = $reqStmt->fetch();

            if (!$req || $req['status'] !== 'approved') {
                $pdo->rollBack();
                setFlash('error', 'لا يمكن تسجيل الإرجاع إلا للطلبات الموافق عليها.');
                header('Location: admin.php?status=' . urlencode($redirectStatus));
                exit;
            }

            $pdo->prepare('UPDATE books SET available_copies = LEAST(total_copies, available_copies + 1) WHERE id = ?')
                ->execute([(int) $req['book_id']]);

            $pdo->prepare("UPDATE borrow_requests SET status = 'returned', returned_at = NOW() WHERE id = ?")
                ->execute([$requestId]);

            $pdo->commit();
            setFlash('success', 'تم تسجيل إرجاع الكتاب وتحديث النسخ المتاحة بنجاح.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'تعذر تسجيل إرجاع الكتاب.');
        }

        header('Location: admin.php?status=' . urlencode($redirectStatus));
        exit;
    }

    if ($action === 'add_book') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $author = trim((string) ($_POST['author'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? ''));
        $isbn = trim((string) ($_POST['isbn'] ?? ''));
        $copies = max(1, (int) ($_POST['total_copies'] ?? 1));
        $description = trim((string) ($_POST['description'] ?? ''));
        $coverColor = trim((string) ($_POST['cover_color'] ?? '#1B4332'));

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $coverColor)) {
            $coverColor = '#1B4332';
        }

        if ($title === '' || $author === '' || $category === '') {
            setFlash('error', 'يرجى إدخال عنوان الكتاب واسم المؤلف والتصنيف.');
        } else {
            $insert = $pdo->prepare(
                'INSERT INTO books (title, author, category, isbn, description, total_copies, available_copies, cover_color) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $title,
                $author,
                $category,
                $isbn !== '' ? $isbn : null,
                $description !== '' ? $description : null,
                $copies,
                $copies,
                $coverColor,
            ]);
            setFlash('success', 'تمت إضافة الكتاب "' . $title . '" إلى المكتبة بنجاح.');
        }

        header('Location: admin.php?status=' . urlencode($redirectStatus));
        exit;
    }
}

$filterStatus = (string) ($_GET['status'] ?? 'pending');
$allowedFilters = ['pending', 'approved', 'rejected', 'returned', 'all'];
if (!in_array($filterStatus, $allowedFilters, true)) {
    $filterStatus = 'pending';
}

// Dashboard metrics
$countsRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM borrow_requests GROUP BY status')->fetchAll();
$counts = [];
foreach ($countsRows as $row) {
    $counts[$row['status']] = (int) $row['cnt'];
}
$totalAllRequests = array_sum($counts);
$overdueCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM borrow_requests WHERE status = 'approved' AND due_date < CURDATE()"
)->fetchColumn();
$totalBooks = (int) $pdo->query('SELECT COUNT(*) FROM books')->fetchColumn();

$sql = '
    SELECT
        r.*,
        u.name AS user_name,
        u.email AS user_email,
        b.title AS book_title,
        b.author AS book_author,
        b.category AS book_category,
        b.available_copies,
        b.total_copies
    FROM borrow_requests r
    INNER JOIN users u ON u.id = r.user_id
    INNER JOIN books b ON b.id = r.book_id
';
$params = [];
if ($filterStatus !== 'all') {
    $sql .= ' WHERE r.status = ?';
    $params[] = $filterStatus;
}
$sql .= " ORDER BY CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END, r.requested_at DESC, r.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll();

$pageTitle = 'لوحة الإدارة — مكتبة المعرفة';
require_once __DIR__ . '/includes/header.php';
?>

<div class="section-head">
  <div>
    <h1 style="margin: 0; color: var(--primary);">لوحة إدارة طلبات الاستعارة</h1>
    <p class="muted" style="margin: 0.25rem 0 0;">مرحباً <?= e($admin['name']) ?> — راجع طلبات الأعضاء ووافق أو ارفض وتابع مواعيد الإرجاع.</p>
  </div>
  <a href="index.php" class="btn btn-outline btn-sm">عرض واجهة المكتبة</a>
</div>

<div class="stats-grid">
  <div class="stat-card">
    <span>طلبات بانتظار القرار</span>
    <strong><?= $counts['pending'] ?? 0 ?></strong>
  </div>
  <div class="stat-card">
    <span>استعارات نشطة</span>
    <strong><?= $counts['approved'] ?? 0 ?></strong>
  </div>
  <div class="stat-card">
    <span>متأخرة عن الإرجاع</span>
    <strong style="color: <?= $overdueCount > 0 ? 'var(--danger)' : 'var(--primary)' ?>;"><?= $overdueCount ?></strong>
  </div>
  <div class="stat-card">
    <span>إجمالي الكتب</span>
    <strong><?= $totalBooks ?></strong>
  </div>
</div>

<div class="admin-split">
  <section>
    <div class="tabs-bar">
      <a href="admin.php?status=pending" class="tab-link <?= $filterStatus === 'pending' ? 'active' : '' ?>">قيد المراجعة (<?= $counts['pending'] ?? 0 ?>)</a>
      <a href="admin.php?status=approved" class="tab-link <?= $filterStatus === 'approved' ? 'active' : '' ?>">الموافق عليها (<?= $counts['approved'] ?? 0 ?>)</a>
      <a href="admin.php?status=rejected" class="tab-link <?= $filterStatus === 'rejected' ? 'active' : '' ?>">المرفوضة (<?= $counts['rejected'] ?? 0 ?>)</a>
      <a href="admin.php?status=returned" class="tab-link <?= $filterStatus === 'returned' ? 'active' : '' ?>">المُرجعة (<?= $counts['returned'] ?? 0 ?>)</a>
      <a href="admin.php?status=all" class="tab-link <?= $filterStatus === 'all' ? 'active' : '' ?>">جميع الطلبات (<?= $totalAllRequests ?>)</a>
    </div>

    <?php if (empty($requests)): ?>
      <div class="empty-state">
        <h3>لا توجد طلبات في هذا القسم حالياً</h3>
        <p>ستظهر هنا أي طلبات استعارة أو حجز يقدمها المستخدمون.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>#</th>
              <th>المستخدم</th>
              <th>الكتاب والتوفر</th>
              <th>الطلب والتاريخ</th>
              <th>الحالة وموعد الإرجاع</th>
              <th>قرار الإدارة</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($requests as $req): ?>
              <?php
                $meta = statusMeta($req['status']);
                $dueInfo = dueStatusInfo($req['due_date'], $req['status']);
                $defaultDue = date('Y-m-d', strtotime('+' . max(1, (int) $req['requested_days']) . ' days'));
              ?>
              <tr>
                <td>#<?= (int) $req['id'] ?></td>
                <td>
                  <strong><?= e($req['user_name']) ?></strong>
                  <div class="muted" style="font-size: 0.8rem;"><?= e($req['user_email']) ?></div>
                </td>
                <td>
                  <strong><?= e($req['book_title']) ?></strong>
                  <div class="muted" style="font-size: 0.8rem;"><?= e($req['book_author']) ?> &bull; <?= e($req['book_category']) ?></div>
                  <div style="margin-top: 0.25rem;">
                    <span class="availability-pill <?= (int) $req['available_copies'] > 0 ? 'avail-yes' : 'avail-no' ?>">
                      المتاح: <?= (int) $req['available_copies'] ?> / <?= (int) $req['total_copies'] ?>
                    </span>
                  </div>
                </td>
                <td>
                  <div><?= e(requestTypeLabel($req['request_type'])) ?></div>
                  <div class="muted" style="font-size: 0.8rem;">المدة: <?= (int) $req['requested_days'] ?> يوم</div>
                  <div class="muted" style="font-size: 0.8rem;">تاريخ الطلب: <?= e(date('Y-m-d', strtotime($req['requested_at']))) ?></div>
                  <?php if (!empty($req['user_note'])): ?>
                    <div style="margin-top: 0.25rem; font-size: 0.82rem;"><strong>ملاحظة العضو:</strong> <?= e($req['user_note']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span>
                  <?php if (!empty($req['due_date'])): ?>
                    <div style="margin-top: 0.35rem; font-size: 0.84rem;">
                      الإرجاع: <strong><?= e($req['due_date']) ?></strong>
                    </div>
                    <?php if ($dueInfo): ?>
                      <span class="due-tag <?= e($dueInfo['class']) ?>"><?= e($dueInfo['text']) ?></span>
                    <?php endif; ?>
                  <?php endif; ?>
                  <?php if (!empty($req['admin_note'])): ?>
                    <div class="muted" style="margin-top: 0.25rem; font-size: 0.8rem;">رد الإدارة: <?= e($req['admin_note']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($req['status'] === 'pending'): ?>
                    <form method="post" action="admin.php" class="admin-decision-box">
                      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                      <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                      <input type="hidden" name="redirect_status" value="<?= e($filterStatus) ?>">

                      <label style="font-size: 0.78rem; color: var(--text-muted); font-weight: 700;">
                        موعد الإرجاع عند الموافقة:
                        <input type="date" name="due_date" class="input" value="<?= e($defaultDue) ?>" min="<?= date('Y-m-d') ?>" style="padding: 0.35rem 0.5rem; margin-top: 0.2rem;">
                      </label>

                      <input type="text" name="admin_note" class="input" placeholder="ملاحظة للمستخدم (اختياري)" style="padding: 0.38rem 0.55rem;">

                      <div class="admin-decision-row">
                        <button type="submit" name="action" value="approve" class="btn btn-success btn-sm" <?= (int) $req['available_copies'] <= 0 ? 'title="لا توجد نسخ متاحة حالياً"' : '' ?>>
                          موافقة
                        </button>
                        <button type="submit" name="action" value="reject" class="btn btn-danger btn-sm">
                          رفض
                        </button>
                      </div>
                    </form>
                  <?php elseif ($req['status'] === 'approved'): ?>
                    <form method="post" action="admin.php">
                      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                      <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                      <input type="hidden" name="redirect_status" value="<?= e($filterStatus) ?>">
                      <input type="hidden" name="action" value="mark_returned">
                      <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('تأكيد استلام الكتاب وإعادته للمخزون؟');">
                        تسجيل الإرجاع
                      </button>
                    </form>
                  <?php else: ?>
                    <span class="muted">مكتمل</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>إضافة كتاب جديد إلى المكتبة</h2>
    <p class="muted">أضف كتباً جديدة ليتمكن المستخدمون من البحث عنها واستعارتها.</p>

    <form method="post" action="admin.php" class="form-stack">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
      <input type="hidden" name="action" value="add_book">
      <input type="hidden" name="redirect_status" value="<?= e($filterStatus) ?>">

      <div class="add-book-grid">
        <div class="field">
          <label for="book_title">اسم الكتاب *</label>
          <input id="book_title" name="title" type="text" class="input" required placeholder="مثال: The Clean Coder">
        </div>

        <div class="field">
          <label for="book_author">المؤلف *</label>
          <input id="book_author" name="author" type="text" class="input" required placeholder="مثال: Robert C. Martin">
        </div>

        <div class="field">
          <label for="book_category">التصنيف *</label>
          <input id="book_category" name="category" type="text" class="input" required placeholder="مثال: Programming & Tech, Science, Fiction">
        </div>

        <div class="field">
          <label for="book_isbn">الرقم المعياري ISBN (اختياري)</label>
          <input id="book_isbn" name="isbn" type="text" class="input" placeholder="978-...">
        </div>

        <div class="field">
          <label for="total_copies">عدد النسخ</label>
          <input id="total_copies" name="total_copies" type="number" class="input" min="1" max="100" value="3" required>
        </div>

        <div class="field">
          <label for="cover_color">لون الغلاف</label>
          <select id="cover_color" name="cover_color" class="select">
            <option value="#1B4332">أخضر زمردي داكن</option>
            <option value="#1D3557">أزرق كحلي</option>
            <option value="#7F4F24">بني كلاسيكي</option>
            <option value="#6D597A">بنفسجي هادئ</option>
            <option value="#003049">أزرق بترولي</option>
          </select>
        </div>
      </div>

      <div class="field">
        <label for="book_description">وصف مختصر (اختياري)</label>
        <textarea id="book_description" name="description" class="textarea" placeholder="Brief summary of the book..."></textarea>
      </div>

      <div>
        <button type="submit" class="btn btn-primary">إضافة الكتاب</button>
      </div>
    </form>
  </section>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
