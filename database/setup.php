<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';

function madar_setup_input(string $prompt, string $default = ''): string
{
    fwrite(STDERR, "$prompt: ");
    $input = fgets(STDIN);
    if ($input === false) {
        throw new RuntimeException('Setup was interrupted.');
    }
    $value = rtrim($input, "\r\n");
    return $value === '' ? $default : $value;
}

function madar_setup_config(): array
{
    $config = require __DIR__ . '/config.example.php';
    $config['name'] = trim(madar_setup_input('Database name [madar]', 'madar'));
    $port = madar_setup_input('MySQL port [3306]', '3306');
    $config['port'] = filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($config['port'] === false) {
        throw new InvalidArgumentException('Enter a valid MySQL port.');
    }
    $config['user'] = trim(madar_setup_input('MySQL username [root]', 'root'));
    $config['password'] = madar_setup_input('MySQL password [leave blank if empty]');
    return $config;
}

function madar_setup_connect(array $config): PDO
{
    $name = $config['name'];
    if (!is_string($name) || preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $name) !== 1) {
        throw new InvalidArgumentException('Use only letters, numbers, or underscores in the database name.');
    }
    try {
        return madar_database($config);
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1049) {
            throw $error;
        }
        madar_database($config, false)->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
        return madar_database($config);
    }
}

function madar_setup_schema(PDO $db): bool
{
    $tables = $db->query("SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_TYPE = 'BASE TABLE'
        AND TABLE_NAME IN ('content', 'contact_settings', 'madar_schema', 'users')")->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('madar_schema', $tables, true)) {
        $version = $db->query('SELECT version FROM madar_schema WHERE id = 1')->fetchColumn();
        if ($version !== false && (int) $version > 1) {
            throw new RuntimeException('The database schema is newer than this copy of Madar.');
        }
        if ((int) $version === 1) {
            if (!in_array('content', $tables, true) || !in_array('contact_settings', $tables, true)) {
                throw new RuntimeException('An existing content table is missing. Restore it from a backup.');
            }
            if (in_array('users', $tables, true)) {
                return false;
            }
        }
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
}

function madar_setup_accounts(PDO $db): int
{
    $find = $db->prepare('SELECT 1 FROM users WHERE username = ?');
    $pending = [];
    foreach (['admin', 'editor'] as $name) {
        $find->execute([$name]);
        if ($find->fetchColumn() !== false) {
            continue;
        }
        $password = madar_setup_input("Password for $name (8 to 72 bytes)");
        if (!madar_password_valid($password)) {
            throw new InvalidArgumentException("Use 8 to 72 bytes for $name.");
        }
        $pending[$name] = password_hash($password, PASSWORD_DEFAULT);
    }
    if ($pending === []) {
        return 0;
    }

    $insert = $db->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)');
    $db->beginTransaction();
    foreach ($pending as $name => $hash) {
        // An administrator could create this username while the installer waits for input.
        try {
            $insert->execute([$name, $hash, $name]);
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                throw $error;
            }
            unset($pending[$name]);
        }
    }
    $db->commit();
    return count($pending);
}

function madar_setup_save_config(array $config, string $path): void
{
    $content = "<?php\n\nreturn " . var_export($config, true) . ";\n";
    $previousMask = umask(0077);
    try {
        $file = @fopen($path, 'xb');
    } finally {
        umask($previousMask);
    }
    if ($file === false) {
        throw new RuntimeException('Could not create the local configuration file. Existing files are preserved.');
    }
    $written = fwrite($file, $content);
    fclose($file);
    if ($written !== strlen($content)) {
        unlink($path);
        throw new RuntimeException('Could not save the local configuration file.');
    }
}

try {
    $path = madar_config_path();
    $newConfig = !is_file($path);
    $config = $newConfig ? madar_setup_config() : madar_config();
    $db = madar_setup_connect($config);
    $lock = $db->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([hash('sha256', 'madar-setup:' . strtolower($config['name']))]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another setup is in progress. Try again after it finishes.');
    }
    $schemaChanged = madar_setup_schema($db);
    $accountsCreated = madar_setup_accounts($db);
    if ($newConfig) {
        madar_setup_save_config($config, $path);
    }
    echo $schemaChanged || $accountsCreated || $newConfig
        ? "Setup complete. Existing content and accounts were preserved.\n"
        : "Already configured. No changes were made.\n";
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Setup failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
