<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/bootstrap.php';
require_once __DIR__ . '/../database/auth.php';

$error = '';
$ready = false;
try {
    madar_start_session();
    $db = madar_database(madar_config());
    if (madar_current_user($db) !== null) {
        header('Location: admin.php');
        exit;
    }
    $ready = $db->query("SELECT 1 FROM users WHERE role = 'admin' AND active = 1 LIMIT 1")->fetchColumn() !== false;
    if (!$ready) {
        http_response_code(503);
        $error = 'القاعدة جاهزة. شغّل database/setup.php مرة واحدة لإنشاء حسابَي الدخول.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    <?php if ($ready): ?>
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
