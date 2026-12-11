<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';
$cfg = is_file(__DIR__ . '/local.php') ? require __DIR__ . '/local.php' : [];

if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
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
    session_start();
}

function e($x): string
{
    return htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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

function store(callable $fn, bool $write = false)
{
    if (config('dsn')) {
        $pdo = new PDO(config('dsn'), config('db_user'), config('db_password'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_state (id TINYINT PRIMARY KEY,payload LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $s = $pdo->prepare('INSERT IGNORE INTO app_state(id,payload) VALUES(1,?)');
        $s->execute([json_encode(seed(), JSON_UNESCAPED_UNICODE)]);
        $pdo->beginTransaction();
        try {
            $data = json_decode($pdo->query('SELECT payload FROM app_state WHERE id=1 FOR UPDATE')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
            $result = $fn($data);
            if ($write) {
                $s = $pdo->prepare('UPDATE app_state SET payload=? WHERE id=1');
                $s->execute([json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
            $pdo->commit();
            return $result;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    $lock = fopen(ROOT . '/storage/state.lock', 'c');
    if (!$lock) {
        throw new RuntimeException('Storage unavailable');
    }
    flock($lock, LOCK_EX);
    try {
        $path = ROOT . '/storage/state.json';
        $data = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : seed();
        $result = $fn($data);
        if ($write) {
            $tmp = tempnam(ROOT . '/storage', 'state-');
            if (file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false || !rename($tmp, $path)) {
                throw new RuntimeException('Unable to save');
            }
        }
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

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
    store(function (&$d) use ($day, $visitor, $page) {
        $d['visits'][] = ['day' => $day, 'visitor' => $visitor, 'page' => $page];
        $d['visits'] = array_slice($d['visits'], -20000);
    }, true);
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

function current_admin(): ?array
{
    $id = $_SESSION['admin'] ?? '';
    if (!$id) {
        return null;
    }
    foreach (data()['admins'] as $a) {
        if ($a['id'] === $id) {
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

function rate($key, $seconds = 5): void
{
    if (time() - ($_SESSION[$key] ?? 0) < $seconds) {
        http_response_code(429);
        if (is_api_request()) {
            header('Content-Type: application/json');
            exit(json_encode(['message' => 'Please wait a few seconds before trying again.']));
        }
        exit('Please try again shortly.');
    }
    $_SESSION[$key] = time();
}
