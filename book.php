<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = getDB();
$bookId = (int) ($_GET['id'] ?? $_POST['book_id'] ?? 0);

if ($bookId <= 0) {
    setFlash('error', 'لم يتم تحديد الكتاب المطلوب.');
    header('Location: index.php');
    exit;
}
## update 2

$stmt = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
$stmt->execute([$bookId]);
$book = $stmt->fetch();

if (!$book) {
    setFlash('error', 'الكتاب المطلوب غير موجود.');
    header('Location: index.php');
    exit;
}

$user = currentUser();
$selectedType = ($_GET['type'] ?? $_POST['request_type'] ?? 'borrow') === 'reserve' ? 'reserve' : 'borrow';
if ((int) $book['available_copies'] <= 0) {
    $selectedType = 'reserve';
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = requireLogin();
    verifyCsrf();

    $requestType = ($_POST['request_type'] ?? 'borrow') === 'reserve' ? 'reserve' : 'borrow';
    $requestedDays = (int) ($_POST['requested_days'] ?? 14);
    $userNote = trim((string) ($_POST['user_note'] ?? ''));

    if (!in_array($requestedDays, [7, 14, 21, 30], true)) {
        $requestedDays = 14;
    }
    if (mb_strlen($userNote) > 500) {
        $errors[] = 'الملاحظة يجب أن لا تتجاوز 500 حرف.';
    }

    if ($requestType === 'borrow' && (int) $book['available_copies'] <= 0) {
        $errors[] = 'لا توجد نسخ متاحة للاستعارة الفورية حالياً، يمكنك اختيار "حجز (Reserve)" بدلاً من ذلك.';
    }

    // Prevent duplicate active requests for the same book by the same user
    $dupStmt = $pdo->prepare(
        "SELECT id, status FROM borrow_requests WHERE user_id = ? AND book_id = ? AND status IN ('pending', 'approved') LIMIT 1"
    );
    $dupStmt->execute([(int) $user['id'], $bookId]);
    if ($dupStmt->fetch()) {
        $errors[] = 'لديك طلب نشط أو قيد المراجعة بالفعل لهذا الكتاب.';
    }

    if (empty($errors)) {
        $insert = $pdo->prepare(
            'INSERT INTO borrow_requests (user_id, book_id, request_type, status, requested_days, user_note) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            (int) $user['id'],
            $bookId,
            $requestType,
            'pending',
            $requestedDays,
            $userNote !== '' ? $userNote : null,
        ]);

        setFlash('success', 'تم إرسال طلبك بنجاح! الطلب الآن قيد المراجعة لدى إدارة المكتبة.');
        header('Location: my_requests.php');
        exit;
    }
}

$existingActive = null;
if ($user) {
    $checkStmt = $pdo->prepare(
        "SELECT * FROM borrow_requests WHERE user_id = ? AND book_id = ? AND status IN ('pending', 'approved') LIMIT 1"
    );
    $checkStmt->execute([(int) $user['id'], $bookId]);
    $existingActive = $checkStmt->fetch();
}

$pageTitle = $book['title'] . ' — مكتبة المعرفة';
require_once __DIR__ . '/includes/header.php';
?>

<div style="margin-bottom: 1rem;">
  <a href="index.php" class="btn btn-outline btn-sm">&rarr; العودة إلى قائمة الكتب</a>
</div>

<div class="detail-grid">
  <div class="card">
    <div class="detail-cover" style="background: <?= e($book['cover_color']) ?>;">
      <span class="book-category-pill"><?= e($book['category']) ?></span>
      <h1><?= e($book['title']) ?></h1>
      <div>بقلم: <?= e($book['author']) ?></div>
    </div>

    <p><?= e($book['description'] ?: 'لا يوجد وصف إضافي لهذا الكتاب.') ?></p>

    <ul class="meta-list">
      <li>
        <span class="muted">التصنيف</span>
        <strong><?= e($book['category']) ?></strong>
      </li>
      <li>
        <span class="muted">المؤلف</span>
        <strong><?= e($book['author']) ?></strong>
      </li>
      <li>
        <span class="muted">الرقم المعياري (ISBN)</span>
        <strong><?= e($book['isbn'] ?: 'غير متوفر') ?></strong>
      </li>
      <li>
        <span class="muted">النسخ المتاحة</span>
        <strong><?= (int) $book['available_copies'] ?> من أصل <?= (int) $book['total_copies'] ?></strong>
      </li>
    </ul>
  </div>

  <div class="card">
    <h2>تقديم طلب استعارة / حجز</h2>
    <p class="muted">سيتم إرسال طلبك إلى مسؤول المكتبة للموافقة وتحديد موعد الإرجاع النهائي.</p>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-error" style="margin-bottom: 1rem;">
        <?php foreach ($errors as $err): ?>
          <div>&bull; <?= e($err) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!$user): ?>
      <div class="alert alert-info" style="margin-bottom: 1rem;">
        يرجى تسجيل الدخول أولاً لتتمكن من تقديم طلب استعارة أو حجز.
      </div>
      <div style="display: flex; gap: 0.65rem;">
        <a href="login.php" class="btn btn-primary">تسجيل الدخول</a>
        <a href="register.php" class="btn btn-outline">حساب جديد</a>
      </div>
    <?php elseif ($existingActive): ?>
      <?php $meta = statusMeta($existingActive['status']); ?>
      <div class="alert alert-info" style="margin-bottom: 1rem;">
        لديك حالياً طلب لهذا الكتاب بحالة: <strong><?= e($meta['label']) ?></strong>.
      </div>
      <a href="my_requests.php" class="btn btn-primary btn-block">متابعة حالة الطلب في "طلباتي"</a>
    <?php else: ?>
      <form method="post" action="book.php?id=<?= $bookId ?>" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="book_id" value="<?= $bookId ?>">

        <div class="field">
          <label for="request_type">نوع الطلب</label>
          <select id="request_type" name="request_type" class="select">
            <?php if ((int) $book['available_copies'] > 0): ?>
              <option value="borrow" <?= $selectedType === 'borrow' ? 'selected' : '' ?>>استعارة فورية (Borrow)</option>
            <?php endif; ?>
            <option value="reserve" <?= $selectedType === 'reserve' ? 'selected' : '' ?>>حجز مسبق (Reserve)</option>
          </select>
        </div>

        <div class="field">
          <label for="requested_days">مدة الاستعارة المطلوبة</label>
          <select id="requested_days" name="requested_days" class="select">
            <option value="7">7 أيام (أسبوع)</option>
            <option value="14" selected>14 يوماً (أسبوعان)</option>
            <option value="21">21 يوماً (3 أسابيع)</option>
            <option value="30">30 يوماً (شهر)</option>
          </select>
        </div>

        <div class="field">
          <label for="user_note">ملاحظة للإدارة (اختياري)</label>
          <textarea id="user_note" name="user_note" class="textarea" maxlength="500" placeholder="مثال: أحتاج الكتاب لمشروع البحث..."></textarea>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          إرسال الطلب للمراجعة
        </button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
