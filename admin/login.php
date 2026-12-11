<?php
require '../config/bootstrap.php';

if (current_admin()) {
    redirect('index.php');
}

$d = data();
$needsSetup = empty($d['admins']);
$error = '';
$notice = isset($_GET['reset']) ? 'Your password has been reset successfully. Please sign in with your new credentials.' : '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();

    $email = safe_email((string)($_POST['email'] ?? ''), 160);
    $password = mb_substr((string)($_POST['password'] ?? ''), 0, 128, 'UTF-8');

    if ($needsSetup) {
        rate('admin_setup', 2, 10, 15);
        if ($email === '') {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 12 || strlen($password) > 128) {
            $error = 'Password must be between 12 and 128 characters.';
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
            $_SESSION['admin_last_active'] = time();
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $_SESSION['flash'] = 'Admin account created. Welcome to SMART Admin.';
            redirect('index.php');
        }
    } else {
        $rl = rate_limit_check('admin_login', 5, 15, $email !== '' ? $email : 'anon', 1, false);
        if (!$rl['allowed']) {
            $error = $rl['message'];
        } elseif ($email === '' || $password === '') {
            $error = 'Please enter your email address and password.';
        } else {
            $matched = null;
            foreach ($d['admins'] as $a) {
                if (strtolower((string)$a['email']) === strtolower($email) && password_verify(substr($password, 0, 128), (string)$a['password'])) {
                    $matched = $a;
                    break;
                }
            }
            if ($matched) {
                rate_limit_reset('admin_login', $email);
                session_regenerate_id(true);
                $_SESSION['admin'] = $matched['id'];
                $_SESSION['admin_last_active'] = time();
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                redirect('index.php');
            }
            $failCheck = rate_limit_check('admin_login', 5, 15, $email, 1, true);
            if (!$failCheck['allowed']) {
                $error = $failCheck['message'];
            } else {
                $left = (int)$failCheck['remaining'];
                $error = $left > 0
                    ? "Invalid email or password. {$left} attempt(s) remaining before a 15-minute lockout."
                    : 'Too many failed attempts. Please wait 15 minute(s) before trying again.';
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
    <link rel="stylesheet" href="../<?= e(asset_v('assets/css/site.css')) ?>">
</head>
<body>
<div class="auth-wrap">
    <?php include __DIR__ . '/bg.php'; ?>
    <div class="auth-card">
        <a class="brand-logo" href="../index.php" style="display:inline-block;margin-bottom:18px"><img src="../assets/images/opt/logo-landscape.webp" width="166" height="48" alt="SMART Tarpaulin"></a>
        <?php if ($needsSetup): ?>
            <small>FIRST-TIME SETUP</small>
            <h1 style="font-size:28px;margin:6px 0 8px">Create Admin Account</h1>
            <p style="color:var(--muted);font-size:14px;margin-bottom:18px">No admin account is configured yet. Create your initial administrator login (12–128 character password).</p>
        <?php else: ?>
            <small>WELCOME BACK</small>
            <h1 style="font-size:28px;margin:6px 0 8px">Sign in to Admin</h1>
            <p style="color:var(--muted);font-size:14px;margin-bottom:18px">Manage products, gallery applications, customer enquiries and Brevo email settings.</p>
        <?php endif; ?>

        <?php if ($notice): ?>
            <div class="admin-alert"><?= e($notice) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="admin-alert err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <label style="font-size:13px;font-weight:600">Email Address
                <input type="email" name="email" required maxlength="160" autocomplete="email" inputmode="email" placeholder="admin@mamtatarpaulin.com" value="<?= e($_POST['email'] ?? '') ?>">
            </label>
            <label style="font-size:13px;font-weight:600">Password
                <div class="pw-field">
                    <input type="password" name="password" required minlength="<?= $needsSetup ? '12' : '1' ?>" maxlength="128" autocomplete="<?= $needsSetup ? 'new-password' : 'current-password' ?>" placeholder="<?= $needsSetup ? 'At least 12 characters' : 'Enter your password' ?>">
                    <button type="button" class="pw-toggle" aria-label="Show password">Show</button>
                </div>
            </label>
            <?php if (!$needsSetup): ?>
                <div style="display:flex;justify-content:flex-end;margin:4px 0 6px">
                    <a href="forgot.php" style="font-size:13px;font-weight:600">Forgot password?</a>
                </div>
            <?php endif; ?>
            <button class="btn" style="width:100%;margin-top:10px"><?= $needsSetup ? 'Create Account &amp; Enter Dashboard →' : 'Sign In →' ?></button>
        </form>

        <p style="margin:20px 0 0;text-align:center;font-size:14px">
            <a href="../index.php">← Back to public website</a>
        </p>
    </div>
</div>
<script>
document.querySelectorAll('.pw-toggle').forEach((btn) => {
  btn.addEventListener('click', () => {
    const inp = btn.previousElementSibling;
    if (!inp) return;
    const isPw = inp.type === 'password';
    inp.type = isPw ? 'text' : 'password';
    btn.textContent = isPw ? 'Hide' : 'Show';
  });
});
</script>
</body>
</html>
