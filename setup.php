<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/config/bootstrap.php';

$isReset = ($argv[1] ?? '') === '--reset';
$email = $isReset ? ($argv[2] ?? '') : ($argv[1] ?? '');
$password = $isReset ? ($argv[3] ?? '') : ($argv[2] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    exit("Usage:\n  php setup.php admin@example.com 'StrongPassword12+'\n  php setup.php --reset admin@example.com 'NewStrongPassword12+'\n");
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
