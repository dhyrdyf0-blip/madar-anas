<?php

declare(strict_types=1);

function madar_start_session(): void
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('madar_dashboard');
    session_set_cookie_params([
        'path' => rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || str_starts_with(madar_config()['origin'] ?? '', 'https://'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
}

function madar_csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function madar_valid_csrf(mixed $token): bool
{
    return is_string($token) && hash_equals(madar_csrf(), $token);
}

function madar_username_valid(string $name): bool
{
    return preg_match('/\A[a-zA-Z0-9_.-]{3,32}\z/', $name) === 1;
}

function madar_password_valid(string $password): bool
{
    return strlen($password) >= 8 && strlen($password) <= 72 && !str_contains($password, "\0");
}

function madar_login(PDO $db, string $username, string $password): bool
{
    // A dummy hash keeps the work comparable for unknown usernames.
    $dummy = '$2y$12$8ehm/N453Jf1Q4oyOwJK2.1j3B2qX63kw9unG36ZUREq4nSn8dYTm';
    if (!madar_username_valid($username) || !madar_password_valid($password)) {
        return false;
    }
    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT * FROM users WHERE username = ? FOR UPDATE');
        $query->execute([$username]);
        $user = $query->fetch();
        $now = time();
        $verified = password_verify($password, $user['password_hash'] ?? $dummy);
        $allowed = $user && $user['active'] && $user['locked_until'] <= $now;
        if ($allowed) {
            $attempts = $verified || $user['failed_attempts'] >= 5 ? 0 : (int) $user['failed_attempts'];
            $attempts += (int) !$verified;
            $lockedUntil = $attempts >= 5 ? $now + 60 : 0;
            $update = $db->prepare('UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?');
            $update->execute([$attempts, $lockedUntil, $user['id']]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    if (!$allowed || !$verified) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION = ['user_id' => $user['id'], 'version' => $user['auth_version'], 'last_seen' => $now];
    return true;
}

function madar_current_user(PDO $db): ?array
{
    if (!isset($_SESSION['user_id']) || time() - ($_SESSION['last_seen'] ?? 0) > 7200) {
        unset($_SESSION['user_id']);
        return null;
    }
    $query = $db->prepare('SELECT id, username, role, active, auth_version FROM users WHERE id = ?');
    $query->execute([$_SESSION['user_id']]);
    $user = $query->fetch();
    if (!$user || !$user['active'] || (int) $user['auth_version'] !== (int) $_SESSION['version']) {
        unset($_SESSION['user_id']);
        return null;
    }
    $_SESSION['last_seen'] = time();
    return $user;
}

function madar_html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


function madar_initialize_accounts(PDO $db, string $adminPassword, string $editorPassword): bool
{
    $hashes = [
        'admin' => password_hash($adminPassword, PASSWORD_DEFAULT),
        'editor' => password_hash($editorPassword, PASSWORD_DEFAULT),
    ];
    $db->beginTransaction();
    try {
        $db->query('SELECT version FROM madar_schema WHERE id = 1 FOR UPDATE')->fetchColumn();
        if ($db->query('SELECT 1 FROM users LIMIT 1')->fetchColumn() !== false) {
            $db->rollBack();
            return false;
        }
        $insert = $db->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)');
        foreach ($hashes as $role => $hash) {
            $insert->execute([$role, $hash, $role]);
        }
        $db->commit();
        return true;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
