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
    $config['name'] = trim(madar_setup_input("Database name [{$config['name']}]", $config['name']));
    $port = madar_setup_input('MySQL port [3306]', '3306');
    $config['port'] = filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($config['port'] === false) {
        throw new InvalidArgumentException('Enter a valid MySQL port.');
    }
    $config['user'] = trim(madar_setup_input('MySQL username [root]', 'root'));
    $config['password'] = madar_setup_input('MySQL password [leave blank if empty]');
    return $config;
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
    $db = madar_connect_or_create($config);
    $schemaChanged = madar_ensure_schema($db, $config['name']);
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
