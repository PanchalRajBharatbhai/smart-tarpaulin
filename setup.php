<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/config/bootstrap.php';

install_database();
if (($argv[1] ?? '') === '--install') {
    echo "MySQL schema ready.\n";
    exit;
}

$isReset = ($argv[1] ?? '') === '--reset';
$email = $isReset ? ($argv[2] ?? '') : ($argv[1] ?? '');
$password = $isReset ? ($argv[3] ?? '') : ($argv[2] ?? '');

if ($password === '--stdin') {
    $password = rtrim((string)fgets(STDIN), "\r\n");
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160 || strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "Use php setup.php [--reset] email --stdin with a 12–72 byte password on standard input.\n");
    exit(1);
}

store(function (&$d) use ($email, $password, $isReset) {
    if ($isReset) {
        if (empty($d['admins'])) {
            $d['admins'][] = [
                'id' => uid(),
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
            ];
            return;
        }
        $d['admins'][0]['email'] = $email;
        $d['admins'][0]['password'] = password_hash($password, PASSWORD_DEFAULT);
        return;
    }
    if (!empty($d['admins'])) {
        throw new RuntimeException('Admin already exists. Use --reset to update credentials.');
    }
    $d['admins'][] = [
        'id' => uid(),
        'email' => $email,
        'password' => password_hash($password, PASSWORD_DEFAULT),
    ];
}, true);

echo $isReset ? "Admin credentials reset for {$email}.\n" : "Admin created for {$email}.\n";
