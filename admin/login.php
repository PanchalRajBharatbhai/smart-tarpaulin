<?php
require '../config/bootstrap.php';

if (current_admin()) {
    redirect('index.php');
}

$d = data();
$needsSetup = empty($d['admins']);
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();
    rate('login', 2);

    $lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);
    if ($lockUntil > time()) {
        $wait = $lockUntil - time();
        $error = "Too many failed attempts. Please wait {$wait} seconds and try again.";
    } else {
        $email = val('email', 160);
        $password = (string)($_POST['password'] ?? '');

        if ($needsSetup) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            } elseif (strlen($password) < 12) {
                $error = 'Password must be at least 12 characters.';
            } else {
                $newId = uid();
                store(function (&$state) use ($newId, $email, $password) {
                    if (!empty($state['admins'])) {
                        throw new RuntimeException('Admin already exists.');
                    }
                    $state['admins'][] = [
                        'id' => $newId,
                        'email' => $email,
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                    ];
                }, true);
                session_regenerate_id(true);
                $_SESSION['admin'] = $newId;
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $_SESSION['flash'] = 'Admin account created. Welcome to SMART Admin.';
                redirect('index.php');
            }
        } else {
            $matched = null;
            foreach ($d['admins'] as $a) {
                if (strtolower($a['email']) === strtolower($email) && password_verify(substr($password, 0, 500), $a['password'])) {
                    $matched = $a;
                    break;
                }
            }
            if ($matched) {
                unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
                session_regenerate_id(true);
                $_SESSION['admin'] = $matched['id'];
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                redirect('index.php');
            }
            $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
            $_SESSION['login_attempts'] = $attempts;
            if ($attempts >= 5) {
                $_SESSION['login_lock_until'] = time() + 60;
                $_SESSION['login_attempts'] = 0;
                $error = 'Too many failed attempts. Login locked for 60 seconds.';
            } else {
                $error = 'Invalid email or password.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= $needsSetup ? 'Initial Admin Setup' : 'Admin Sign In' ?> | SMART Tarpaulin</title>
    <link rel="icon" type="image/webp" href="../assets/images/opt/logo.webp">
    <link rel="stylesheet" href="../assets/css/site.css">
</head>
<body>
<div class="auth-wrap">
    <?php include __DIR__ . '/bg.php'; ?>
    <div class="auth-card">
        <a class="brand-logo" href="../index.php" style="display:inline-block;margin-bottom:18px"><img src="../assets/images/opt/logo-landscape.webp" width="166" height="48" alt="SMART Tarpaulin"></a>
        <?php if ($needsSetup): ?>
            <small>FIRST-TIME SETUP</small>
            <h1 style="font-size:28px;margin:6px 0 8px">Create Admin Account</h1>
            <p style="color:var(--muted);font-size:14px;margin-bottom:18px">No admin account is configured yet. Create your initial administrator login (minimum 12-character password).</p>
        <?php else: ?>
            <small>WELCOME BACK</small>
            <h1 style="font-size:28px;margin:6px 0 8px">Sign in to Admin</h1>
            <p style="color:var(--muted);font-size:14px;margin-bottom:18px">Manage products, gallery applications, customer enquiries and settings.</p>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="admin-alert err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <label style="font-size:13px;font-weight:600">Email Address
                <input type="email" name="email" required placeholder="admin@mamtatarpaulin.com" value="<?= e($_POST['email'] ?? '') ?>">
            </label>
            <label style="font-size:13px;font-weight:600">Password
                <input type="password" name="password" required minlength="<?= $needsSetup ? '12' : '1' ?>" placeholder="<?= $needsSetup ? 'At least 12 characters' : 'Enter your password' ?>">
            </label>
            <button class="btn" style="width:100%;margin-top:12px"><?= $needsSetup ? 'Create Account & Enter Dashboard →' : 'Sign In →' ?></button>
        </form>

        <p style="margin:20px 0 0;text-align:center;font-size:14px">
            <a href="../index.php">← Back to public website</a>
        </p>
    </div>
</div>
</body>
</html>
