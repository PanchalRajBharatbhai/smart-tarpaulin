<?php
declare(strict_types=1);

const COLLECTIONS = ['products', 'gallery', 'reviews', 'enquiries'];

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        if (!str_starts_with((string)config('dsn'), 'mysql:')) {
            throw new RuntimeException('Configure the MySQL DSN before starting the website.');
        }
        $pdo = new PDO(config('dsn'), config('db_user'), config('db_password'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
    }
    return $pdo;
}

function transaction(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function add_visit(PDO $pdo, array $visit): void
{
    $pdo->prepare('INSERT INTO smart_visits (day,visitor,page) VALUES (?,?,?)')
        ->execute([$visit['day'], $visit['visitor'], $visit['page']]);
}

// Collection names come only from COLLECTIONS. Keep product-specific fields in
// JSON so existing galleries, GSM options and custom colours round-trip intact.
function persist_changes(PDO $pdo, array $before, array $after): void
{
    foreach (COLLECTIONS as $table) {
        if (($before[$table] ?? []) === $after[$table]) continue;
        $old = array_column($before[$table] ?? [], null, 'id');
        $new = array_column($after[$table], null, 'id');
        if (count($new) !== count($after[$table])) throw new RuntimeException("Duplicate or missing ID in $table");
        foreach (array_diff_key($old, $new) as $id => $_) {
            $pdo->prepare("DELETE FROM smart_$table WHERE id=?")->execute([$id]);
        }
        foreach ($new as $id => $item) {
            if (($old[$id] ?? null) === $item) continue;
            unset($item['id']);
            $json = json_encode($item, JSON_THROW_ON_ERROR);
            $pdo->prepare("INSERT INTO smart_$table (id,details) VALUES (?,?) ON DUPLICATE KEY UPDATE details=?")
                ->execute([$id, $json, $json]);
        }
    }
    foreach ($after['settings'] as $name => $value) {
        if (array_key_exists($name, $before['settings'] ?? []) && $before['settings'][$name] === $value) continue;
        $json = json_encode($value, JSON_THROW_ON_ERROR);
        $pdo->prepare('INSERT INTO smart_settings (name,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=?')
            ->execute([$name, $json, $json]);
    }
    $oldAdmins = array_column($before['admins'] ?? [], null, 'id');
    foreach ($after['admins'] as $admin) {
        $old = $oldAdmins[$admin['id']] ?? null;
        if ($old === $admin) continue;
        $sql = $old ? 'UPDATE smart_admins SET email=?,password=? WHERE id=?'
                    : 'INSERT INTO smart_admins (email,password,id) VALUES (?,?,?)';
        $pdo->prepare($sql)->execute([$admin['email'], $admin['password'], $admin['id']]);
    }
}

function install_database(): void
{
    foreach (explode(';', file_get_contents(ROOT . '/database/database.sql')) as $sql) {
        if (trim($sql) !== '') db()->exec($sql);
    }
    transaction(function (PDO $pdo) {
        if ($pdo->query('SELECT initialized FROM smart_meta WHERE id=1 FOR UPDATE')->fetchColumn()) return;
        $legacy = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='app_state'")->fetchColumn();
        $json = $legacy ? $pdo->query('SELECT payload FROM app_state WHERE id=1')->fetchColumn() : null;
        if ($json === false || $json === null) {
            $path = ROOT . '/storage/state.json';
            $json = is_file($path) ? file_get_contents($path) : null;
        }
        if ($json === false) throw new RuntimeException('Cannot read legacy storage.');
        $state = $json === null ? seed() : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        foreach (array_merge(COLLECTIONS, ['settings', 'admins']) as $key) {
            if (!is_array($state[$key] ?? null)) throw new RuntimeException("Missing collection: $key");
        }
        persist_changes($pdo, [], $state);
        foreach (array_slice($state['visits'] ?? [], -20000) as $visit) add_visit($pdo, $visit);
        $pdo->exec('UPDATE smart_meta SET initialized=1 WHERE id=1');
    });
}

function store(callable $fn, bool $write = false)
{
    return transaction(function (PDO $pdo) use ($fn, $write) {
        $lock = $write ? ' FOR UPDATE' : '';
        if (!$pdo->query("SELECT initialized FROM smart_meta WHERE id=1$lock")->fetchColumn()) {
            throw new RuntimeException('Run php setup.php --install first.');
        }
        $adminPage = defined('SMART_DASHBOARD');
        $state = ['settings'=>[], 'enquiries'=>[], 'visits'=>[]];
        foreach (COLLECTIONS as $table) {
            if ($table === 'enquiries' && !$adminPage) continue;
            $state[$table] = [];
            foreach ($pdo->query("SELECT id,details FROM smart_$table ORDER BY seq") as $row) {
                $state[$table][] = ['id'=>$row['id']] + json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
            }
        }
        foreach ($pdo->query('SELECT name,value_json FROM smart_settings') as $row) {
            $state['settings'][$row['name']] = json_decode($row['value_json'], true, 512, JSON_THROW_ON_ERROR);
        }
        $state['admins'] = $pdo->query('SELECT id,email,password FROM smart_admins ORDER BY id')->fetchAll();
        if ($adminPage && !$write) {
            $state['visits'] = $pdo->query('SELECT day,visitor,page FROM smart_visits ORDER BY seq DESC LIMIT 20000')->fetchAll();
        }
        $before = $state;
        $result = $fn($state);
        if ($write) persist_changes($pdo, $before, $state);
        return $result;
    });
}
