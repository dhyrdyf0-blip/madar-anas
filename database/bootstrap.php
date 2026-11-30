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
