<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';

try {
    $db = madar_database(madar_config());
    $accounts = ['admin' => 'admin', 'editor' => 'editor'];
    $find = $db->prepare('SELECT id FROM users WHERE username = ?');
    $create = $db->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)');
    $db->beginTransaction();
    foreach ($accounts as $name => $role) {
        $find->execute([$name]);
        $exists = $find->fetchColumn() !== false;
        fwrite(STDERR, "Password for $name (existing accounts are preserved): ");
        $password = rtrim((string) fgets(STDIN), "\r\n");
        if ($exists) continue;
        if (!madar_password_valid($password)) {
            throw new InvalidArgumentException("Use 8 to 72 bytes for $name.");
        }
        $create->execute([$name, password_hash($password, PASSWORD_DEFAULT), $role]);
    }
    $db->commit();
    echo "Accounts are ready. Existing accounts were preserved.\n";
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
