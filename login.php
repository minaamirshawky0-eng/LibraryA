<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'يرجى إدخال البريد الإلكتروني وكلمة المرور.';
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $account = $stmt->fetch();

        if ($account && password_verify($password, $account['password_hash'])) {
            loginUser((int) $account['id']);
            setFlash('success', 'أهلاً بك، ' . $account['name'] . '!');
            $target = $account['role'] === 'admin' ? 'admin.php' : 'index.php';
            header('Location: ' . $target);
            exit;
        }

        $error = 'البريد الإلكتروني أو كلمة المرور غير صحيحة.';
    }
}

$pageTitle = 'تسجيل الدخول — مكتبة المعرفة';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
  <div class="card">
    <h1>تسجيل الدخول</h1>
    <p class="muted">ادخل إلى حسابك لاستعارة الكتب أو متابعة حالة طلباتك.</p>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error" style="margin-bottom: 1rem;">
        <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="post" action="login.php" class="form-stack">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

      <div class="field">
        <label for="email">البريد الإلكتروني</label>
        <input id="email" name="email" type="email" class="input" value="<?= e($email) ?>" required placeholder="name@example.com">
      </div>

      <div class="field">
        <label for="password">كلمة المرور</label>
        <input id="password" name="password" type="password" class="input" required placeholder="••••••••">
      </div>

      <button type="submit" class="btn btn-primary btn-block">دخول</button>
    </form>

    <p class="muted" style="margin-top: 1.1rem; text-align: center;">
      ليس لديك حساب؟ <a href="register.php">أنشئ حساباً جديداً</a>
    </p>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
