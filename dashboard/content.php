<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/bootstrap.php';
require_once __DIR__ . '/../database/content.php';

try {
    $config = madar_config();
    madar_require_admin($config);
    $method = $_SERVER['REQUEST_METHOD'];
    if ($method === 'GET') {
        $db = madar_database($config);
        madar_json(200, madar_transaction($db, static fn (PDO $db) => madar_snapshot(madar_read($db))));
        exit;
    }
    if ($method !== 'PUT') {
        header('Allow: GET, PUT');
        madar_json(405, ['message' => 'طريقة الطلب غير مدعومة.']);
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

    $saved = madar_save(madar_database($config), $data, $revision);
    if ($saved === null) {
        madar_json(409, ['message' => 'تغيّر المحتوى منذ فتح الصفحة. أعد التحميل قبل الحفظ.']);
        exit;
    }
    madar_json(200, $saved);
} catch (Throwable $error) {
    error_log($error->getMessage());
    madar_json(503, ['message' => 'خدمة المحتوى غير متاحة حاليًا.']);
}
