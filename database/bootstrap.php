<?php

declare(strict_types=1);

function madar_config(): array
{
    $file = getenv('MADAR_CONFIG') ?: __DIR__ . '/config.local.php';
    if (!is_file($file)) {
        throw new RuntimeException('Database configuration file is missing.');
    }
    return require $file;
}

function madar_json(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function madar_require_admin(array $config): void
{
    $password = $config['admin_password'];
    $username = $config['admin_user'];
    if (strlen($password) < 16 || $username === '' || str_contains($username, ':')) {
        throw new RuntimeException('Configure the administrator credentials.');
    }
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    if (hash_equals($username, $_SERVER['PHP_AUTH_USER'] ?? '') &&
        hash_equals($password, $_SERVER['PHP_AUTH_PW'] ?? '')) {
        return;
    }
    header('WWW-Authenticate: Basic realm="Madar administration", charset="UTF-8"');
    madar_json(401, ['message' => 'سجّل الدخول إلى لوحة التحكم.']);
    exit;
}

function madar_database(array $config): PDO
{
    $host = $config['host'];
    $ca = $config['ssl_ca'];
    if ($ca === '' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        throw new RuntimeException('Configure TLS for a remote database.');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $config['port'], $config['name']);
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if ($ca !== '') {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    return new PDO($dsn, $config['user'], $config['password'], $options);
}
