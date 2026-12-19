<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

#update 3

$pdo = getDB();
$user = currentUser();

$search = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$availability = trim((string) ($_GET['availability'] ?? 'all'));

// Fetch distinct categories for filter dropdown
$categories = $pdo->query('SELECT DISTINCT category FROM books ORDER BY category ASC')->fetchAll(PDO::FETCH_COLUMN);

// Library summary stats
$statsRow = $pdo->query(
    'SELECT COUNT(*) AS total_titles, COALESCE(SUM(available_copies), 0) AS available_total, COUNT(DISTINCT category) AS total_categories FROM books'
)->fetch();

// Build dynamic search/filter query safely with prepared statements
$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(title LIKE ? OR author LIKE ? OR category LIKE ? OR isbn LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

if ($category !== '') {
    $where[] = 'category = ?';
    $params[] = $category;
}

if ($availability === 'available') {
    $where[] = 'available_copies > 0';
}

$sql = 'SELECT * FROM books';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

// Map user's active (pending / approved) requests by book_id
$activeRequestsByBook = [];
if ($user) {
    $reqStmt = $pdo->prepare(
        "SELECT book_id, status, request_type, due_date FROM borrow_requests WHERE user_id = ? AND status IN ('pending', 'approved')"
    );
    $reqStmt->execute([(int) $user['id']]);
    foreach ($reqStmt->fetchAll() as $reqRow) {
        $activeRequestsByBook[(int) $reqRow['book_id']] = $reqRow;
    }
}

$pageTitle = 'قائمة الكتب — مكتبة المعرفة';
require_once __DIR__ . '/includes/header.php';
?>

<section class="hero-panel">
  <div>
    <h1>استكشف قائمة الكتب واستعر كتابك المفضل</h1>
    <p>ابحث باسم الكتاب أو المؤلف أو التصنيف، ثم قدّم طلب استعارة أو حجز وتابع موافقة الإدارة وموعد الإرجاع بسهولة.</p>
  </div>
  <div class="hero-stats">
    <div class="hero-stat">
      <strong><?= (int) ($statsRow['total_titles'] ?? 0) ?></strong>
      <span>عنوان كتاب</span>
    </div>
    <div class="hero-stat">
      <strong><?= (int) ($statsRow['available_total'] ?? 0) ?></strong>
      <span>نسخة متاحة</span>
    </div>
    <div class="hero-stat">
      <strong><?= (int) ($statsRow['total_categories'] ?? 0) ?></strong>
      <span>تصنيفات</span>
    </div>
  </div>
</section>

<section class="filter-card" aria-label="البحث وتصفية الكتب">
  <form method="get" action="index.php" class="filter-form">
    <div class="field">
      <label for="q">ابحث باسم الكتاب أو المؤلف</label>
      <input
        id="q"
        name="q"
        type="text"
        class="input"
        value="<?= e($search) ?>"
        placeholder="مثال: Clean Code، Atomic Habits، George Orwell..."
      >
    </div>

    <div class="field">
      <label for="category">التصنيف</label>
      <select id="category" name="category" class="select">
        <option value="">كل التصنيفات</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= e($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>>
            <?= e($cat) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="availability">حالة التوفر</label>
      <select id="availability" name="availability" class="select">
        <option value="all" <?= $availability === 'all' ? 'selected' : '' ?>>جميع الكتب</option>
        <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>المتاحة للاستعارة فقط</option>
      </select>
    </div>

    <div class="filter-actions">
      <button type="submit" class="btn btn-primary">بحث</button>
      <?php if ($search !== '' || $category !== '' || $availability !== 'all'): ?>
        <a href="index.php" class="btn btn-outline">إعادة ضبط</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<div class="section-head">
  <h2>قائمة الكتب المتوفرة</h2>
  <span class="muted">عدد النتائج: <?= count($books) ?> كتاب</span>
</div>

<?php if (empty($books)): ?>
  <div class="empty-state">
    <h3>لا توجد كتب مطابقة لبحثك</h3>
    <p>جرّب تغيير كلمات البحث أو اختيار تصنيف آخر.</p>
    <a href="index.php" class="btn btn-outline">عرض جميع الكتب</a>
  </div>
<?php else: ?>
  <div class="books-grid">
    <?php foreach ($books as $book): ?>
      <?php
        $bookId = (int) $book['id'];
        $avail = (int) $book['available_copies'];
        $total = (int) $book['total_copies'];
        $activeReq = $activeRequestsByBook[$bookId] ?? null;
      ?>
      <article class="book-card">
        <div class="book-spine" style="background: <?= e($book['cover_color']) ?>;">
          <span class="book-category-pill"><?= e($book['category']) ?></span>
          <h3 class="book-title"><?= e($book['title']) ?></h3>
        </div>

        <div class="book-body">
          <p class="book-author">المؤلف: <?= e($book['author']) ?></p>
          <p class="book-desc"><?= e($book['description'] ?: 'لا يوجد وصف إضافي لهذا الكتاب.') ?></p>

          <div class="book-meta-row">
            <span class="availability-pill <?= $avail > 0 ? 'avail-yes' : 'avail-no' ?>">
              <?= $avail > 0 ? "متاح ({$avail} من {$total})" : 'كل النسخ مستعارة حالياً' ?>
            </span>
            <?php if (!empty($book['isbn'])): ?>
              <span class="muted" style="font-size: 0.78rem;">ISBN: <?= e($book['isbn']) ?></span>
            <?php endif; ?>
          </div>

          <div class="book-actions">
            <?php if ($activeReq): ?>
              <?php $meta = statusMeta($activeReq['status']); ?>
              <a href="my_requests.php" class="btn btn-outline btn-sm single-span">
                <?= e($meta['label']) ?> &mdash; متابعة الطلب
              </a>
            <?php elseif ($user): ?>
              <?php if ($avail > 0): ?>
                <a href="book.php?id=<?= $bookId ?>&type=borrow" class="btn btn-primary btn-sm">
                  استعارة (Borrow)
                </a>
                <a href="book.php?id=<?= $bookId ?>&type=reserve" class="btn btn-accent btn-sm">
                  حجز (Reserve)
                </a>
              <?php else: ?>
                <a href="book.php?id=<?= $bookId ?>&type=reserve" class="btn btn-accent btn-sm single-span">
                  حجز عند التوفر (Reserve)
                </a>
              <?php endif; ?>
            <?php else: ?>
              <a href="login.php" class="btn btn-outline btn-sm single-span">
                سجّل الدخول للاستعارة أو الحجز
              </a>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
