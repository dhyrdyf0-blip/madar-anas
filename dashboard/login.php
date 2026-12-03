<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/bootstrap.php';
require_once __DIR__ . '/../database/auth.php';

$error = '';
$ready = false;
$firstSetup = false;
try {
    madar_start_session();
    $db = madar_database(madar_config());
    if (madar_current_user($db) !== null) {
        header('Location: admin.php');
        exit;
    }
    $ready = $db->query("SELECT 1 FROM users WHERE role = 'admin' AND active = 1 LIMIT 1")->fetchColumn() !== false;
    $firstSetup = !$ready && madar_local_request() &&
        $db->query('SELECT 1 FROM users LIMIT 1')->fetchColumn() === false;
    if ($firstSetup && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $admin = $_POST['admin_password'] ?? null;
        $editor = $_POST['editor_password'] ?? null;
        if (!madar_valid_csrf($_POST['csrf'] ?? null)) {
            http_response_code(403);
            $error = 'أعد تحميل الصفحة قبل إنشاء الحسابات.';
        } elseif (!is_string($admin) || !is_string($editor) ||
            !madar_password_valid($admin) || !madar_password_valid($editor) || $admin === $editor) {
            http_response_code(400);
            $error = 'اختر كلمتي مرور مختلفتين، بطول من 8 إلى 72 بايت لكل واحدة.';
        } else {
            madar_initialize_accounts($db, $admin, $editor);
            header('Location: login.php', true, 303);
            exit;
        }
    } elseif (!$ready && !$firstSetup) {
        http_response_code(503);
        $error = 'لا يوجد حساب مدير نشط. استخدم إعداد الحسابات من الطرفية أو استعد حساب المدير الموجود.';
    } elseif ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = $_POST['username'] ?? null;
        $password = $_POST['password'] ?? null;
        if (madar_valid_csrf($_POST['csrf'] ?? null) && is_string($username) && is_string($password)
            && madar_login($db, trim($username), $password)) {
            header('Location: admin.php', true, 303);
            exit;
        }
        http_response_code(401);
        $error = 'تعذّر تسجيل الدخول. تحقّق من البيانات أو حاول بعد دقيقة.';
    }
} catch (Throwable $exception) {
    $firstSetup = false;
    $ready = false;
    error_log($exception->getMessage());
    http_response_code(503);
    $error = 'تعذّر تشغيل تسجيل الدخول. شغّل database/setup.php من طرفية المشروع لإكمال الإعداد أو تشخيص الاتصال.';
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>تسجيل الدخول | مدار تك</title>
  <script src="../theme.js"></script>
  <link rel="stylesheet" href="../brand.css">
  <link rel="stylesheet" href="admin.css">
</head>
<body class="login-page">
  <main class="panel login-card">
    <a class="brand" href="../index.html"><b class="brand-mark" aria-hidden="true">م</b>مدار تك</a>
    <h1>تسجيل الدخول</h1>
    <p>ادخل إلى لوحة إدارة الموقع.</p>
    <?php if ($error !== ''): ?><p class="login-error" role="alert"><?= madar_html($error) ?></p><?php endif; ?>
    <?php if ($firstSetup): ?>
      <p>التشغيل الأول. اختر كلمة مرور لكل حساب.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= madar_html(madar_csrf()) ?>">
        <label>كلمة مرور المدير <bdi>admin</bdi><input name="admin_password" type="password" autocomplete="new-password" dir="ltr" required minlength="8" maxlength="72"></label>
        <label>كلمة مرور المحرر <bdi>editor</bdi><input name="editor_password" type="password" autocomplete="new-password" dir="ltr" required minlength="8" maxlength="72"></label>
        <button class="button" type="submit">إنشاء الحسابين</button>
      </form>
    <?php elseif ($ready): ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= madar_html(madar_csrf()) ?>">
        <label>اسم المستخدم<input name="username" autocomplete="username" dir="ltr" required maxlength="32"></label>
        <label>كلمة المرور<input name="password" type="password" autocomplete="current-password" dir="ltr" required maxlength="72"></label>
        <button class="button" type="submit">دخول</button>
      </form>
    <?php endif; ?>
    <a class="text-button" href="../index.html">العودة إلى الموقع</a>
  </main>
</body>
</html>
