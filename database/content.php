<?php

declare(strict_types=1);

const MADAR_KINDS = ['programs', 'services'];
const MADAR_SETTINGS = ['email', 'instagram', 'address', 'whatsapp'];

function madar_read(PDO $db, bool $publishedOnly = false, bool $lock = false): array
{
    $condition = $publishedOnly ? ' WHERE published = 1' : '';
    $locking = $lock ? ' FOR UPDATE' : '';
    $rows = $db->query(
        'SELECT kind, id, title, category, description, published FROM content' .
        $condition . ' ORDER BY kind, position, id_hash' . $locking
    );
    $settings = $db->query(
        'SELECT email, instagram, address, whatsapp FROM contact_settings WHERE id = 1' . $locking
    )->fetch();
    if ($settings === false) {
        throw new RuntimeException('Import database/schema.sql before starting the application.');
    }
    $data = ['programs' => [], 'services' => [], 'settings' => $settings];
    foreach ($rows as $row) {
        $kind = $row['kind'];
        unset($row['kind']);
        $row['published'] = (bool) $row['published'];
        $data[$kind][] = $row;
    }
    return $data;
}

function madar_transaction(PDO $db, callable $operation): mixed
{
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->beginTransaction();
    try {
        $result = $operation($db);
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function madar_snapshot(array $data): array
{
    return ['data' => $data, 'revision' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR))];
}

function madar_text(mixed $value, int $limit): bool
{
    return is_string($value) && preg_match('/\A.{0,' . $limit . '}\z/us', $value) === 1;
}

function madar_validate(mixed $data): bool
{
    if (!is_array($data) || !is_array($data['settings'] ?? null)) {
        return false;
    }
    $settings = $data['settings'];
    foreach (MADAR_SETTINGS as $name) {
        if (!madar_text($settings[$name] ?? null, 500)) {
            return false;
        }
    }
    if (preg_match('/\A[^\s@]+@[^\s@]+\.[^\s@]+\z/u', $settings['email']) !== 1 ||
        preg_match('/\A[a-zA-Z0-9._]{1,30}\z/', $settings['instagram']) !== 1 ||
        preg_match('/\A(?:[1-9][0-9]{6,14})?\z/', $settings['whatsapp']) !== 1) {
        return false;
    }
    foreach (MADAR_KINDS as $kind) {
        $items = $data[$kind] ?? null;
        if (!is_array($items) || !array_is_list($items) || count($items) > 200) {
            return false;
        }
        $ids = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_bool($item['published'] ?? null)) {
                return false;
            }
            foreach (['id', 'title', 'category', 'description'] as $field) {
                if (!madar_text($item[$field] ?? null, 2000)) {
                    return false;
                }
            }
            $id = $item['id'];
            if ($id === '' || isset($ids[$id]) ||
                preg_match('/\S/u', $item['title']) !== 1 ||
                preg_match('/\S/u', $item['description']) !== 1) {
                return false;
            }
            $ids[$id] = true;
        }
    }
    return true;
}

function madar_save(PDO $db, array $data, string $revision): ?array
{
    return madar_transaction($db, static function (PDO $db) use ($data, $revision): ?array {
        $db->query('SELECT version FROM madar_schema WHERE id = 1 FOR UPDATE')->fetchColumn();
        $user = madar_current_user($db);
        if ($user === null) {
            throw new DomainException('انتهت جلسة الدخول.');
        }
        $current = madar_read($db, false, true);
        if (madar_snapshot($current)['revision'] !== $revision) {
            return null;
        }
        if ($user['role'] !== 'admin') {
            foreach (MADAR_KINDS as $kind) {
                if (array_diff(array_column($current[$kind], 'id'), array_column($data[$kind], 'id'))) {
                    throw new DomainException('حذف المحتوى متاح لمدير الموقع فقط.');
                }
            }
        }
        $db->exec('DELETE FROM content');
        $insert = $db->prepare(
            'INSERT INTO content (kind, id, title, category, description, published, position) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach (MADAR_KINDS as $kind) {
            foreach ($data[$kind] as $position => $item) {
                $insert->execute([
                    $kind, $item['id'], $item['title'], $item['category'],
                    $item['description'], (int) $item['published'], $position,
                ]);
            }
        }
        $update = $db->prepare('UPDATE contact_settings SET email = ?, instagram = ?, address = ?, whatsapp = ? WHERE id = 1');
        $update->execute(array_map(static fn ($name) => $data['settings'][$name], MADAR_SETTINGS));
        return madar_snapshot(madar_read($db));
    });
}
