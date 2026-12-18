<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $errors[] = 'يرجى إدخال الاسم الكامل (من حرفين إلى 120 حرفاً).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'يرجى إدخال بريد إلكتروني صحيح.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'كلمة المرور يجب أن لا تقل عن 6 أحرف.';
    }
    if ($password !== $confirm) {
        $errors[] = 'كلمتا المرور غير متطابقتين.';
    }

    if (empty($errors)) {
        $pdo = getDB();
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$email]);

        if ($check->fetch()) {
            $errors[] = 'هذا البريد الإلكتروني مسجل بالفعل.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $insert->execute([$name, $email, $hash, 'user']);

            $newUserId = (int) $pdo->lastInsertId();
            loginUser($newUserId);
            setFlash('success', 'تم إنشاء حسابك بنجاح! مرحباً بك في مكتبة المعرفة.');
            header('Location: index.php');
            exit;
        }
    }
}

$pageTitle = 'إنشاء حساب جديد — مكتبة المعرفة';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
  <div class="card">
    <h1>إنشاء حساب جديد</h1>
    <p class="muted">سجّل الآن لتتمكن من استعارة وحجز الكتب ومتابعة مواعيد الإرجاع.</p>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-error" style="margin-bottom: 1rem;">
        <?php foreach ($errors as $err): ?>
          <div>&bull; <?= e($err) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form method="post" action="register.php" class="form-stack">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

      <div class="field">
        <label for="name">الاسم الكامل</label>
        <input id="name" name="name" type="text" class="input" value="<?= e($name) ?>" required placeholder="مثال: سارة أحمد">
      </div>

      <div class="field">
        <label for="email">البريد الإلكتروني</label>
        <input id="email" name="email" type="email" class="input" value="<?= e($email) ?>" required placeholder="name@example.com">
      </div>

      <div class="field">
        <label for="password">كلمة المرور</label>
        <input id="password" name="password" type="password" class="input" required minlength="6" placeholder="6 أحرف على الأقل">
      </div>

      <div class="field">
        <label for="confirm_password">تأكيد كلمة المرور</label>
        <input id="confirm_password" name="confirm_password" type="password" class="input" required minlength="6" placeholder="أعد كتابة كلمة المرور">
      </div>

      <button type="submit" class="btn btn-primary btn-block">إنشاء الحساب</button>
    </form>

    <p class="muted" style="margin-top: 1.1rem; text-align: center;">
      لديك حساب بالفعل؟ <a href="login.php">سجّل الدخول من هنا</a>
    </p>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
