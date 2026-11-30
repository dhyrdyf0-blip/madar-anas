<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/bootstrap.php';
require_once __DIR__ . '/../database/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
madar_start_session();
if (!madar_valid_csrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit;
}
$_SESSION = [];
$cookie = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires' => time() - 3600,
    'path' => $cookie['path'],
    'secure' => $cookie['secure'],
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_destroy();
header('Location: login.php', true, 303);
