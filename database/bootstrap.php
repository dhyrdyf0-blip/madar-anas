<?php

declare(strict_types=1);

require_once __DIR__ . '/schema.php';

function madar_config_path(): string
{
    return getenv('MADAR_CONFIG') ?: __DIR__ . '/config.local.php';
}

function madar_config(): array
{
    $file = madar_config_path();
    if (is_file($file)) {
        return require $file;
    }
    // The default XAMPP account is only used for direct, local browser requests.
    if (getenv('MADAR_CONFIG') === false && madar_local_request()) {
        return require __DIR__ . '/config.example.php';
    }
    throw new RuntimeException('Database configuration file is missing.');
}

function madar_local_request(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true) &&
        preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?\z/i', $_SERVER['HTTP_HOST'] ?? '') === 1 &&
        !isset($_SERVER['HTTP_FORWARDED']) && !isset($_SERVER['HTTP_X_FORWARDED_FOR']) &&
        !isset($_SERVER['HTTP_X_FORWARDED_HOST']) && !isset($_SERVER['HTTP_X_FORWARDED_PROTO']);
}

function madar_json(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function madar_pdo(array $config, bool $selectDatabase = true): PDO
{
    $host = $config['host'];
    $ca = $config['ssl_ca'];
    if ($ca === '' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        throw new RuntimeException('Configure TLS for a remote database.');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $config['port']);
    if ($selectDatabase) {
        $dsn .= ';dbname=' . $config['name'];
    }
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

function madar_database(array $config): PDO
{
    $database = madar_connect_or_create($config);
    madar_ensure_schema($database, $config['name']);
    return $database;
}
