<?php

declare(strict_types=1);

require_once __DIR__ . '/database/bootstrap.php';
require_once __DIR__ . '/database/content.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    madar_json(405, ['message' => 'طريقة الطلب غير مدعومة.']);
    exit;
}

try {
    $db = madar_database(madar_config());
    madar_json(200, madar_transaction($db, static fn (PDO $db) => madar_read($db, true)));
} catch (Throwable $error) {
    error_log($error->getMessage());
    madar_json(503, ['message' => 'تعذّر تحميل المحتوى من قاعدة البيانات.']);
}
