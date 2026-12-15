<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';

if (!function_exists('load_env_file')) {
    function load_env_file(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }
            $eq = strpos($line, '=');
            if ($eq === false) {
                continue;
            }
            $key = trim(substr($line, 0, $eq));
            if ($key === '' || preg_match('/^[A-Z0-9_]+$/i', $key) !== 1) {
                continue;
            }
            $val = trim(substr($line, $eq + 1));
            $len = strlen($val);
            if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {
                $val = substr($val, 1, -1);
            } elseif (($hash = strpos($val, ' #')) !== false) {
                $val = rtrim(substr($val, 0, $hash));
            }
            if (getenv($key) === false) {
                putenv("$key=$val");
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
            }
        }
    }
}

load_env_file(ROOT . '/.env');
$envVal = static fn(string $k, string $d = ''): string => ($v = getenv($k)) === false ? $d : (string)$v;
$dbHost = $envVal('DB_HOST');
$dbPort = $envVal('DB_PORT', '3306');
$dbName = $envVal('DB_NAME');
$dbCharset = $envVal('DB_CHARSET', 'utf8mb4');
$builtDsn = ($dbHost !== '' && $dbName !== '')
    ? "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}"
    : '';
$envCfg = array_filter([
    'app_env' => $envVal('APP_ENV'),
    'site_url' => $envVal('APP_URL') ?: ($envVal('SITE_URL') ?: $envVal('SMART_SITE_URL')),
    'dsn' => $envVal('DB_DSN') ?: $builtDsn,
    'db_user' => $envVal('DB_USER'),
    'brevo_api_key' => $envVal('BREVO_API_KEY'),
    'brevo_from_email' => $envVal('BREVO_FROM_EMAIL'),
    'brevo_from_name' => $envVal('BREVO_FROM_NAME'),
    'admin_notify_email' => $envVal('ADMIN_NOTIFY_EMAIL') ?: $envVal('ADMIN_EMAIL'),
], static fn($v) => $v !== '');
if (getenv('DB_PASS') !== false) {
    $envCfg['db_password'] = (string)getenv('DB_PASS');
} elseif (getenv('DB_PASSWORD') !== false) {
    $envCfg['db_password'] = (string)getenv('DB_PASSWORD');
}
$localCfg = is_file(__DIR__ . '/local.php') ? require __DIR__ . '/local.php' : [];
$cfg = array_merge($localCfg, $envCfg);

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    set_exception_handler(function (Throwable $error) {
        error_log(get_class($error) . ' in ' . basename($error->getFile()) . ':' . $error->getLine());
        http_response_code(503);
        if (is_api_request()) {
            header('Content-Type: application/json');
            echo json_encode(['ok'=>false, 'message'=>'Service temporarily unavailable. Please try again later.']);
        } else {
            echo 'Service temporarily unavailable. Please try again later.';
        }
    });
    ini_set('log_errors', '1');
    ini_set('error_log', ROOT . '/storage/php_errors.log');
    if (!headers_sent()) {
        if (preg_match('~/(admin|api)/~', $_SERVER['SCRIPT_NAME'] ?? '')) {
            header('X-Robots-Tag: noindex, nofollow');
        }
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('X-XSS-Protection: 0');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; media-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self' 'unsafe-inline'; frame-src 'self' https://www.google.com https://maps.google.com; form-action 'self'; base-uri 'self'; frame-ancestors 'self'");
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    if (!session_start()) throw new RuntimeException('Session storage unavailable');
}

function e($x): string
{
    return htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function asset_v(string $rel, string $prefix = ''): string
{
    $abs = ROOT . '/' . ltrim($rel, '/');
    $ver = is_file($abs) ? (string)filemtime($abs) : '1';
    return $prefix . ltrim($rel, '/') . '?v=' . $ver;
}

function csv_cell($v): string
{
    $s = str_replace(["\r\n", "\r", "\n"], ' ', (string)$v);
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true)) {
        $s = "'" . $s;
    }
    return $s;
}

function config($k, $default = '')
{
    global $cfg;
    return $cfg[$k] ?? $default;
}

function seed(): array
{
    return json_decode(file_get_contents(ROOT . '/storage/seed.json'), true, 512, JSON_THROW_ON_ERROR);
}

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/verification.php';

function data(): array
{
    return store(fn($d) => $d);
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function is_api_request(): bool
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    return str_contains($uri, '/api/') || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch');
}

function check_csrf(): void
{
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        if (is_api_request()) {
            header('Content-Type: application/json');
            exit(json_encode(['message' => 'Session token expired. Please reload the page.']));
        }
        exit('Invalid request token. Reload the page.');
    }
}

function val($k, $max = 200): string
{
    $raw = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)($_POST[$k] ?? ''));
    return mb_substr(trim($raw), 0, $max, 'UTF-8');
}

function img($name, $prefix = ''): string
{
    return $prefix . (str_starts_with($name, 'uploads/') ? $name : 'assets/images/' . basename($name));
}

function img_opt($name, string $variant = 'card', string $prefix = ''): string
{
    $base = basename($name);
    if (str_starts_with($name, 'uploads/')) {
        $src = ROOT . '/' . $name;
        $stem = pathinfo($base, PATHINFO_FILENAME);
        $optRel = 'uploads/opt/' . $variant . '-' . $stem . '.webp';
        $optAbs = ROOT . '/' . $optRel;
        if (is_file($optAbs)) {
            return $prefix . $optRel;
        }
        if (is_file($src) && function_exists('imagewebp')) {
            $raw = @file_get_contents($src);
            $im = $raw ? @imagecreatefromstring($raw) : false;
            if ($im) {
                if (function_exists('imagepalettetotruecolor') && !imageistruecolor($im)) {
                    @imagepalettetotruecolor($im);
                }
                $w = imagesx($im);
                $h = imagesy($im);
                if (!is_dir(ROOT . '/uploads/opt')) {
                    @mkdir(ROOT . '/uploads/opt', 0755, true);
                }
                if ($variant === 'thumb') {
                    $sq = min($w, $h);
                    $dst = imagecreatetruecolor(180, 180);
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                    imagecopyresampled($dst, $im, 0, 0, (int)(($w - $sq) / 2), (int)(($h - $sq) / 2), 180, 180, $sq, $sq);
                    @imagewebp($dst, $optAbs, 78);
                } else {
                    $targetW = $variant === 'split' ? 960 : 640;
                    $newW = min($w, $targetW);
                    $newH = max(1, (int)round($h * $newW / max(1, $w)));
                    $dst = imagecreatetruecolor($newW, $newH);
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                    imagecopyresampled($dst, $im, 0, 0, 0, 0, $newW, $newH, $w, $h);
                    @imagewebp($dst, $optAbs, 80);
                }
                if (is_file($optAbs)) {
                    return $prefix . $optRel;
                }
            }
        }
        return $prefix . $name;
    }
    $rel = 'assets/images/opt/' . $variant . '-' . $base;
    if (is_file(ROOT . '/' . $rel)) {
        return $prefix . $rel;
    }
    return img($name, $prefix);
}

function color_palette(): array
{
    return [
        'Royal Blue' => '#0f5cc0',
        'Forest Green' => '#0c7c4a',
        'Safety Orange' => '#f97316',
        'Sun Yellow' => '#eab308',
        'Crimson Red' => '#dc2626',
        'Jet Black' => '#1f2937',
        'Silver Grey' => '#94a3b8',
        'Milky White' => '#f1f5f9',
        'Sky Blue' => '#0ea5e9',
    ];
}

function parse_product_colors($raw, string $category = ''): array
{
    $palette = color_palette();
    $lowerMap = [];
    foreach ($palette as $cname => $chex) {
        $lowerMap[strtolower($cname)] = ['name' => $cname, 'hex' => $chex];
    }

    $items = is_array($raw) ? $raw : array_filter(array_map('trim', explode(',', (string)$raw)), fn($v) => $v !== '');
    if (!$items) {
        $items = $category === 'Rainwear'
            ? ['Royal Blue', 'Sun Yellow', 'Safety Orange', 'Crimson Red']
            : ['Royal Blue', 'Forest Green', 'Safety Orange', 'Sun Yellow', 'Jet Black'];
    }

    $out = [];
    $seen = [];
    foreach ($items as $item) {
        if (is_array($item)) {
            $name = trim((string)($item['name'] ?? ''));
            $hex = trim((string)($item['hex'] ?? ''));
        } elseif (str_contains((string)$item, ':')) {
            [$name, $hex] = array_map('trim', explode(':', (string)$item, 2));
        } else {
            $name = trim((string)$item);
            $hex = '';
        }
        if ($name === '') {
            continue;
        }
        if (!preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex)) {
            $hex = $lowerMap[strtolower($name)]['hex'] ?? '#0f5cc0';
        }
        $key = strtolower($name);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = ['name' => $name, 'hex' => $hex];
    }
    return $out ?: [['name' => 'Royal Blue', 'hex' => '#0f5cc0']];
}

function parse_gsm_options($raw, string $gsmLabel = '', string $category = ''): array
{
    $items = is_array($raw) ? $raw : array_filter(array_map('trim', explode(',', (string)$raw)), fn($v) => $v !== '');
    if ($items) {
        return array_values(array_unique($items));
    }
    if ($category === 'Rainwear') {
        return ['Single Retail Pouch', 'Bulk Pack (25 pcs)', 'Wholesale (100+ pcs)', 'Custom Branding'];
    }
    if ($gsmLabel !== '') {
        return [str_contains(strtolower($gsmLabel), 'gsm') ? $gsmLabel : $gsmLabel . ' GSM', 'Custom GSM'];
    }
    return ['90 GSM', '120 GSM', '200 GSM', '300+ GSM'];
}

function uid(): string
{
    return bin2hex(random_bytes(8));
}

function redirect($url): void
{
    header('Location: ' . $url);
    exit;
}

function track($page): void
{
    if (PHP_SAPI === 'cli' || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch')) {
        return;
    }
    $day = date('Y-m-d');
    $visitor = $_SESSION['visitor'] ??= uid();
    add_visit(db(), compact('day', 'visitor', 'page'));
    if (random_int(1, 100) === 1) {
        db()->exec('DELETE FROM smart_visits WHERE seq < (SELECT cutoff FROM
            (SELECT seq AS cutoff FROM smart_visits ORDER BY seq DESC LIMIT 19999,1) AS recent)');
    }
}

function published($d): array
{
    return array_values(array_filter($d['products'], fn($p) => !empty($p['published'])));
}

function product($id, $d)
{
    foreach (published($d) as $p) {
        if ($p['id'] === $id) {
            return $p;
        }
    }
    return null;
}

function product_gallery_list(array $item): array
{
    $primary = trim((string)($item['image'] ?? ''));
    if ($primary === '') {
        $primary = 'waterproof.webp';
    }
    if (!empty($item['images']) && is_array($item['images'])) {
        $merged = array_merge([$primary], $item['images']);
        return array_values(array_unique(array_filter($merged, fn($x) => is_string($x) && trim($x) !== '')));
    }
    $pool = [
        $primary,
        'detail.webp',
        'rolls.webp',
        'showcase.webp',
        'waterproof.webp',
    ];
    $cat = (string)($item['category'] ?? '');
    if ($cat === 'Transport') {
        $pool[3] = 'truck.webp';
    } elseif ($cat === 'HDPE' || $cat === 'Plastic') {
        $pool[3] = 'hay-cover.webp';
    }
    return array_values(array_unique($pool));
}

function admin_version(array $admin): string
{
    return hash('sha256', $admin['email'] . '|' . $admin['password']);
}

function current_admin(): ?array
{
    $id = $_SESSION['admin'] ?? '';
    if (!$id) {
        return null;
    }
    $lastActive = (int)($_SESSION['admin_last_active'] ?? 0);
    if ($lastActive > 0 && (time() - $lastActive) > 7200) {
        unset($_SESSION['admin'], $_SESSION['admin_last_active']);
        return null;
    }
    foreach (data()['admins'] as $a) {
        if ($a['id'] === $id && hash_equals(admin_version($a), $_SESSION['admin_version'] ?? '')) {
            if (empty($_SERVER['HTTP_X_ADMIN_POLL'])) $_SESSION['admin_last_active'] = time();
            return $a;
        }
    }
    return null;
}

function admin_only(): void
{
    if (!current_admin()) {
        unset($_SESSION['admin']);
        redirect('login.php');
    }
}

function rate_bucket_key(string $action, string $identifier = ''): string
{
    // Forwarded headers must be resolved by a trusted reverse proxy at the server.
    $ip = str_starts_with($action, 'recipient:') ? '' : ($_SERVER['REMOTE_ADDR'] ?? 'local');
    return hash('sha256', $action . '|' . $ip . '|' . strtolower(trim($identifier)));
}

function rate_limit_store_mutate(string $key, callable $fn): array
{
    if (random_int(1, 100) === 1) db()->exec('DELETE FROM smart_limits WHERE expires_at < UNIX_TIMESTAMP() LIMIT 500');
    return transaction(function (PDO $pdo) use ($key, $fn) {
        $pdo->prepare("INSERT INTO smart_limits (bucket,counters,expires_at) VALUES (?,'{}',0) ON DUPLICATE KEY UPDATE bucket=bucket")->execute([$key]);
        $stmt = $pdo->prepare('SELECT counters FROM smart_limits WHERE bucket=? FOR UPDATE');
        $stmt->execute([$key]);
        $records = [$key => json_decode($stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR)];
        $result = $fn($records, time());
        if (empty($records[$key])) {
            $pdo->prepare('DELETE FROM smart_limits WHERE bucket=?')->execute([$key]);
        } else {
            $row = $records[$key];
            $pdo->prepare('UPDATE smart_limits SET counters=?,expires_at=? WHERE bucket=?')
                ->execute([json_encode($row, JSON_THROW_ON_ERROR), max($row['reset_at'], $row['locked_until']), $key]);
        }
        return $result;
    });
}

function rate_limit_check(string $action, int $maxAttempts, int $windowMinutes, string $identifier = '', int $cooldownSeconds = 0, bool $increment = true): array
{
    $windowSeconds = max(60, $windowMinutes * 60);
    $key = rate_bucket_key($action, $identifier);

    return rate_limit_store_mutate($key, function (array &$records, int $now) use ($key, $maxAttempts, $windowSeconds, $windowMinutes, $cooldownSeconds, $increment): array {
        $rec = $records[$key] ?? null;

        if ($rec && !empty($rec['locked_until']) && (int)$rec['locked_until'] > $now) {
            $sec = (int)$rec['locked_until'] - $now;
            $mins = max(1, (int)ceil($sec / 60));
            return [
                'allowed' => false,
                'remaining' => 0,
                'retry_seconds' => $sec,
                'retry_minutes' => $mins,
                'message' => "Too many requests. Please wait {$mins} minute(s) before trying again.",
            ];
        }

        if (!$rec || (int)($rec['reset_at'] ?? 0) <= $now) {
            $rec = [
                'attempts' => 0,
                'first_at' => $now,
                'last_at' => 0,
                'reset_at' => $now + $windowSeconds,
                'locked_until' => 0,
            ];
        }

        if ($cooldownSeconds > 0 && !empty($rec['last_at']) && ($now - (int)$rec['last_at']) < $cooldownSeconds) {
            $sec = $cooldownSeconds - ($now - (int)$rec['last_at']);
            return [
                'allowed' => false,
                'remaining' => max(0, $maxAttempts - (int)$rec['attempts']),
                'retry_seconds' => $sec,
                'retry_minutes' => max(1, (int)ceil($sec / 60)),
                'message' => "Please wait {$sec} second(s) before submitting again.",
            ];
        }

        if ((int)$rec['attempts'] >= $maxAttempts) {
            $rec['locked_until'] = $rec['reset_at'];
            $records[$key] = $rec;
            $sec = max(1, (int)$rec['locked_until'] - $now);
            $mins = max(1, (int)ceil($sec / 60));
            return [
                'allowed' => false,
                'remaining' => 0,
                'retry_seconds' => $sec,
                'retry_minutes' => $mins,
                'message' => "Rate limit reached ({$maxAttempts} per {$windowMinutes} min). Please try again in {$mins} minute(s).",
            ];
        }

        if ($increment) {
            $rec['attempts'] = (int)$rec['attempts'] + 1;
            $rec['last_at'] = $now;
            $records[$key] = $rec;
        }

        return [
            'allowed' => true,
            'remaining' => max(0, $maxAttempts - (int)$rec['attempts']),
            'retry_seconds' => 0,
            'retry_minutes' => 0,
            'message' => '',
        ];
    });
}

function rate_limit_reset(string $action, string $identifier = ''): void
{
    $key = rate_bucket_key($action, $identifier);
    rate_limit_store_mutate($key, function (array &$records) use ($key): array {
        unset($records[$key]);
        return ['allowed' => true];
    });
}

function rate($key, $seconds = 5, int $maxAttempts = 0, int $windowMinutes = 0, string $identifier = ''): void
{
    if ($maxAttempts > 0 && $windowMinutes > 0) {
        $check = rate_limit_check((string)$key, $maxAttempts, $windowMinutes, $identifier, (int)$seconds, true);
        if (!$check['allowed']) {
            http_response_code(429);
            header('Retry-After: ' . max(1, (int)$check['retry_seconds']));
            if (is_api_request()) {
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode([
                    'ok' => false,
                    'rate_limited' => true,
                    'retry_after' => (int)$check['retry_seconds'],
                    'retry_minutes' => (int)$check['retry_minutes'],
                    'message' => $check['message'],
                ]));
            }
            exit($check['message']);
        }
        return;
    }

    if (time() - ($_SESSION[$key] ?? 0) < $seconds) {
        $wait = max(1, $seconds - (time() - ($_SESSION[$key] ?? 0)));
        http_response_code(429);
        header('Retry-After: ' . $wait);
        if (is_api_request()) {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => false, 'message' => "Please wait {$wait} second(s) before trying again."]));
        }
        exit("Please wait {$wait} second(s) and try again.");
    }
    $_SESSION[$key] = time();
}

function safe_email(string $raw, int $max = 160): string
{
    $clean = preg_replace('/[\x00-\x1F\x7F\r\n]/u', '', trim($raw));
    $clean = mb_substr($clean, 0, $max, 'UTF-8');
    return filter_var($clean, FILTER_VALIDATE_EMAIL) ? strtolower($clean) : '';
}

function valid_phone(string $phone): bool
{
    $digits = preg_replace('/\D+/', '', $phone);
    return strlen($digits) >= 7 && strlen($digits) <= 15 && preg_match('/^[\d\s+\-().]{7,24}$/', trim($phone)) === 1;
}
