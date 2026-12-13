<?php
require '../config/bootstrap.php';
require_once ROOT . '/config/mailer.php';

if (current_admin()) redirect('index.php');

$d = data();
$setupBlocked = empty($d['admins']);
if ($setupBlocked) http_response_code(503);
$error = '';
$notice = isset($_GET['reset']) ? 'Your password has been reset. Sign in with your new password.' : '';
$pending = $_SESSION['login_challenge'] ?? null;
if ($pending && $pending['until'] <= time()) {
    unset($_SESSION['login_challenge']);
    $pending = null;
}
if (!$setupBlocked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = val('action', 20);
    if ($action === 'cancel') {
        unset($_SESSION['login_challenge']);
        redirect('login.php');
    }
    rate('admin_ip', 0, 30, 15);
    if ($action === 'verify' && $pending) {
        $admin = array_column($d['admins'], null, 'id')[$pending['id']] ?? null;
        if (!$admin || !hash_equals($pending['version'], admin_version($admin))) {
            unset($_SESSION['login_challenge']);
            redirect('login.php');
        }
        $result = otp_verify($admin['email'], 'admin_login', val('otp', 12));
        if ($result['ok']) {
            session_regenerate_id(true);
            $_SESSION = [
                'admin' => $admin['id'],
                'admin_version' => admin_version($admin),
                'admin_last_active' => time(),
                'csrf' => bin2hex(random_bytes(32)),
            ];
            redirect('index.php');
        }
        $error = $result['message'];
        if (isset($result['retry_seconds'])) {
            http_response_code(429);
            header('Retry-After: ' . $result['retry_seconds']);
        }
    } elseif (!$pending) {
        $email = safe_email((string)($_POST['email'] ?? ''), 160);
        $password = (string)($_POST['password'] ?? '');
        rate('admin_login', 1, 5, 15, $email);
        rate('recipient:login', 0, 15, 15, $email);
        $admin = null;
        foreach ($d['admins'] as $candidate) {
            if (strcasecmp($candidate['email'], $email) === 0) $admin = $candidate;
        }
        $valid = password_verify($password, ($admin ?? $d['admins'][0])['password']);
        if (!$valid || !$admin) {
            $error = 'Invalid email or password.';
        } else {
            rate_limit_reset('admin_login', $email);
            rate_limit_reset('recipient:login', $email);
            session_regenerate_id(true);
            $result = email_challenge($admin['email'], 'admin_login', $d);
            if ($result['ok']) {
                $pending = $_SESSION['login_challenge'] = [
                    'id'=>$admin['id'], 'version'=>admin_version($admin), 'until'=>time()+600,
                ];
                $notice = $result['message'];
            } else {
                $error = $result['message'];
                if (isset($result['retry_seconds'])) {
                    http_response_code(429);
                    header('Retry-After: ' . $result['retry_seconds']);
                }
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
    <title>Admin Sign In | SMART Tarpaulin</title>
    <link rel="icon" type="image/webp" href="../assets/images/opt/logo.webp">
    <link rel="stylesheet" href="../<?= e(asset_v('assets/css/site.css')) ?>">
</head>
<body>
<div class="auth-wrap">
    <?php include __DIR__ . '/bg.php'; ?>
    <div class="auth-card">
        <a class="brand-logo" href="../index.php" style="display:inline-block;margin-bottom:18px"><img src="../assets/images/opt/logo-landscape.webp" width="166" height="48" alt="SMART Tarpaulin"></a>
        <?php if ($setupBlocked): ?>
            <h1>Admin setup pending</h1>
            <p>The site owner must complete setup on the hosting server before sign-in is available.</p>
        <?php else: ?>
        <?php if ($pending): ?>
            <small>SECURE SIGN-IN</small>
            <h1>Verify your email</h1>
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
            <?php if ($pending): ?>
                <label>Email verification code
                    <input class="otp-input" type="text" name="otp" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" inputmode="numeric" required autofocus>
                </label>
                <button class="btn btn-full" name="action" value="verify">Verify and sign in</button>
                <button class="btn outline btn-full" name="action" value="cancel" formnovalidate>Start over</button>
            <?php else: ?>
            <label style="font-size:13px;font-weight:600">Email Address
                <input type="email" name="email" required maxlength="160" autocomplete="email" inputmode="email" placeholder="admin@mamtatarpaulin.com" value="<?= e($_POST['email'] ?? '') ?>">
            </label>
            <label style="font-size:13px;font-weight:600">Password
                <div class="pw-field">
                    <input type="password" name="password" required minlength="1" maxlength="128" autocomplete="current-password" placeholder="Enter your password">
                    <button type="button" class="pw-toggle" aria-label="Show password">Show</button>
                </div>
            </label>

                <div style="display:flex;justify-content:flex-end;margin:4px 0 6px">
                    <a href="forgot.php" style="font-size:13px;font-weight:600">Forgot password?</a>
                </div>
            <button class="btn btn-full">Sign in with email code</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>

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
