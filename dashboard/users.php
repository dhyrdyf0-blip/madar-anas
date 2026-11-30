<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/bootstrap.php';
require_once __DIR__ . '/../database/auth.php';

$notice = '';
$error = '';
try {
    madar_start_session();
    $db = madar_database(madar_config());
    $current = madar_current_user($db);
    if ($current === null) {
        header('Location: login.php');
        exit;
    }
    if ($current['role'] !== 'admin') {
        http_response_code(403);
        exit('هذا القسم متاح لمدير الموقع.');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!madar_valid_csrf($_POST['csrf'] ?? null)) {
            http_response_code(403);
            exit('أعد تحميل الصفحة قبل تنفيذ التغيير.');
        }

        try {
            $db->beginTransaction();
            $db->query('SELECT version FROM madar_schema WHERE id = 1 FOR UPDATE')->fetchColumn();
            $actor = madar_current_user($db);
            if ($actor === null || $actor['role'] !== 'admin') {
                $db->rollBack();
                http_response_code(403);
                exit('انتهت صلاحية إدارة الحسابات.');
            }
            $role = $_POST['role'] ?? '';
            $password = $_POST['password'] ?? '';
            if (!is_string($password) || ($password !== '' && !madar_password_valid($password))
                || !in_array($role, ['admin', 'editor'], true)) {
                throw new DomainException('اختر صلاحية صحيحة وكلمة مرور بطول مناسب.');
            }
            $action = $_POST['action'] ?? '';
            if ($action === 'create') {
                $username = $_POST['username'] ?? '';
                if (!is_string($username) || !madar_username_valid($username) || $password === '') {
                    throw new DomainException('أدخل اسم مستخدم صالحًا وكلمة مرور.');
                }
                $statement = $db->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)');
                $statement->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role]);
            } elseif ($action === 'update') {
                $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    throw new DomainException('معرّف الحساب غير صالح.');
                }
                $select = $db->prepare('SELECT id, role, active FROM users WHERE id = ? FOR UPDATE');
                $select->execute([$id]);
                $target = $select->fetch();
                if (!$target) {
                    throw new DomainException('الحساب المطلوب غير موجود.');
                }
                $active = (int) (($_POST['active'] ?? '') === '1');
                if ($id === (int) $actor['id'] && ($role !== 'admin' || !$active)) {
                    throw new DomainException('يجب أن يبقى حسابك الحالي مديرًا ونشطًا.');
                }
                if ($role !== $target['role'] || $active !== (int) $target['active'] || $password !== '') {
                    $hash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
                    $statement = $db->prepare('UPDATE users SET role = ?, active = ?, password_hash = COALESCE(?, password_hash), auth_version = auth_version + 1, failed_attempts = 0, locked_until = 0 WHERE id = ?');
                    $statement->execute([$role, $active, $hash, $id]);
                    if ($id === (int) $actor['id']) {
                        $_SESSION['version'] = (int) $actor['auth_version'] + 1;
                    }
                }
            } else {
                throw new DomainException('الإجراء غير صالح.');
            }
            $db->commit();
            $_SESSION['users_notice'] = 'تم حفظ الحساب.';
            header('Location: users.php', true, 303);
            exit;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) $db->rollBack();
            if ($exception instanceof DomainException) {
                $error = $exception->getMessage();
            } elseif ($exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                $error = 'اسم المستخدم مستخدم بالفعل.';
            } else {
                throw $exception;
            }
        }
    }
    $notice = $_SESSION['users_notice'] ?? '';
    unset($_SESSION['users_notice']);
    $users = $db->query('SELECT id, username, role, active FROM users ORDER BY username')->fetchAll();
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    exit('تعذّر تحميل إدارة المستخدمين.');
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>المستخدمون والصلاحيات | مدار تك</title>
  <script src="../theme.js"></script>
  <link rel="stylesheet" href="../brand.css">
  <link rel="stylesheet" href="admin.css">
</head>
<body>
  <header class="topbar">
    <a class="button secondary" href="admin.php">العودة إلى اللوحة</a>
    <form method="post" action="logout.php">
      <input type="hidden" name="csrf" value="<?= madar_html(madar_csrf()) ?>">
      <button class="button secondary" type="submit">تسجيل الخروج</button>
    </form>
  </header>
  <main class="content view">
    <h1>المستخدمون والصلاحيات</h1>
    <?php if ($notice !== ''): ?><p role="status"><?= madar_html($notice) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="login-error" role="alert"><?= madar_html($error) ?></p><?php endif; ?>
    <section class="panel">
      <h2>إضافة مستخدم</h2>
      <form class="accounts-form" method="post">
        <input type="hidden" name="csrf" value="<?= madar_html(madar_csrf()) ?>">
        <input type="hidden" name="action" value="create">
        <label>اسم المستخدم<input name="username" autocomplete="off" dir="ltr" required pattern="[a-zA-Z0-9_.\-]{3,32}" maxlength="32"></label>
        <label>كلمة المرور<input type="password" name="password" autocomplete="new-password" dir="ltr" required minlength="8" maxlength="72"></label>
        <label>الصلاحية<select name="role"><option value="editor">محرر</option><option value="admin">مدير</option></select></label>
        <button class="button" type="submit">إضافة الحساب</button>
      </form>
    </section>
    <section class="panel">
      <h2>الحسابات الحالية</h2>
      <?php foreach ($users as $user): ?>
        <form class="accounts-form account-row" method="post">
          <input type="hidden" name="csrf" value="<?= madar_html(madar_csrf()) ?>">
          <input type="hidden" name="action" value="update">
          <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
          <strong><bdi><?= madar_html($user['username']) ?></bdi></strong>
          <label>الصلاحية<select name="role">
            <option value="editor" <?= $user['role'] === 'editor' ? 'selected' : '' ?>>محرر</option>
            <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>مدير</option>
          </select></label>
          <label>الحالة<select name="active">
            <option value="1" <?= $user['active'] ? 'selected' : '' ?>>نشط</option>
            <option value="0" <?= !$user['active'] ? 'selected' : '' ?>>معطّل</option>
          </select></label>
          <label>كلمة مرور جديدة<input type="password" name="password" autocomplete="new-password" dir="ltr" minlength="8" maxlength="72"></label>
          <button class="button secondary" type="submit">حفظ</button>
        </form>
      <?php endforeach; ?>
    </section>
  </main>
</body>
</html>
