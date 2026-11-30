<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/bootstrap.php';
require_once __DIR__ . '/../database/content.php';
require_once __DIR__ . '/../database/auth.php';

try {
    $config = madar_config();
    madar_start_session();
    $db = madar_database($config);
    if (madar_current_user($db) === null) {
        madar_json(401, ['message' => 'انتهت جلسة الدخول. افتح صفحة تسجيل الدخول مجددًا.']);
        exit;
    }
    $method = $_SERVER['REQUEST_METHOD'];
    if ($method === 'GET') {
        madar_json(200, madar_transaction($db, static fn (PDO $db) => madar_snapshot(madar_read($db))));
        exit;
    }
    if ($method !== 'PUT') {
        header('Allow: GET, PUT');
        madar_json(405, ['message' => 'طريقة الطلب غير مدعومة.']);
        exit;
    }

    if (!madar_valid_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        madar_json(403, ['message' => 'أعد تحميل لوحة التحكم قبل الحفظ.']);
        exit;
    }

    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $expectedOrigin = $config['origin'] ?: $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '');
    if ($origin !== null && $origin !== $expectedOrigin) {
        madar_json(403, ['message' => 'الطلب صادر من موقع آخر.']);
        exit;
    }
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
        madar_json(415, ['message' => 'صيغة الطلب المطلوبة هي JSON.']);
        exit;
    }

    $limit = 20 * 1024 * 1024;
    $raw = file_get_contents('php://input', false, null, 0, $limit + 1);
    if ($raw === false || strlen($raw) > $limit) {
        madar_json(413, ['message' => 'ملف المحتوى كبير جدًا.']);
        exit;
    }
    $body = json_decode($raw, true);
    $data = $body['data'] ?? null;
    $revision = $body['revision'] ?? null;
    if (!madar_validate($data) || !is_string($revision) || preg_match('/\A[a-f0-9]{64}\z/', $revision) !== 1) {
        madar_json(400, ['message' => 'تعذّر قبول بيانات المحتوى.']);
        exit;
    }

    $saved = madar_save($db, $data, $revision);
    if ($saved === null) {
        madar_json(409, ['message' => 'تغيّر المحتوى منذ فتح الصفحة. أعد التحميل قبل الحفظ.']);
        exit;
    }
    madar_json(200, $saved);
} catch (DomainException $error) {
    madar_json(403, ['message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    madar_json(503, ['message' => 'خدمة المحتوى غير متاحة حاليًا.']);
}
