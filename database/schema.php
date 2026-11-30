<?php

declare(strict_types=1);

function madar_connect_or_create(array $config): PDO
{
    $name = $config['name'];
    if (!is_string($name) || preg_match('/\A[a-zA-Z0-9_][a-zA-Z0-9_-]{0,63}\z/', $name) !== 1) {
        throw new InvalidArgumentException('Use only letters, numbers, underscores, or hyphens in the database name.');
    }
    try {
        return madar_pdo($config);
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1049) {
            throw $error;
        }
        madar_pdo($config, false)->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
        return madar_pdo($config);
    }
}

function madar_schema_ready(PDO $db): bool
{
    $tables = $db->query("SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_TYPE = 'BASE TABLE'
        AND TABLE_NAME IN ('content', 'contact_settings', 'madar_schema', 'users')")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('madar_schema', $tables, true)) {
        return false;
    }
    $version = $db->query('SELECT version FROM madar_schema WHERE id = 1')->fetchColumn();
    if ((int) $version > 1) {
        throw new RuntimeException('The database schema is newer than this copy of Madar.');
    }
    if ((int) $version !== 1) {
        return false;
    }
    if (!in_array('content', $tables, true) || !in_array('contact_settings', $tables, true)) {
        throw new RuntimeException('An existing content table is missing. Restore it from a backup.');
    }
    return in_array('users', $tables, true);
}

function madar_ensure_schema(PDO $db, string $name): bool
{
    if (madar_schema_ready($db)) {
        return false;
    }

    $lockName = hash('sha256', 'madar-setup:' . strtolower($name));
    $lock = $db->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another setup is in progress. Try again after it finishes.');
    }
    try {
        if (madar_schema_ready($db)) {
            return false;
        }
        $sql = file_get_contents(__DIR__ . '/schema.sql');
        if ($sql === false) {
            throw new RuntimeException('Could not read database/schema.sql.');
        }
        // The bundled SQL file places each statement terminator at the end of a line.
        foreach (preg_split('/;[ \t]*(?:\r?\n|$)/', $sql) as $statement) {
            if (trim($statement) !== '') {
                $db->exec($statement);
            }
        }
        return true;
    } finally {
        // The seed script starts its own transaction, which may still be open on error.
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $release = $db->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }
}
