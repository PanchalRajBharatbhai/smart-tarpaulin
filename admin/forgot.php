<?php
require '../config/bootstrap.php';
require_once ROOT . '/config/mailer.php';

if (current_admin()) {
    redirect('index.php');
}

$d = data();
$brevoReady = BrevoMailer::isConfigured($d);
$step = $_SESSION['forgot_step'] ?? 'request';
$pendingEmail = $_SESSION['forgot_email'] ?? '';
$error = '';
$notice = '';

if (isset($_GET['restart'])) {
    unset($_SESSION['forgot_step'], $_SESSION['forgot_email']);
    redirect('forgot.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();
    $action = val('action', 40);

    if ($action === 'send_otp' || $action === 'resend_otp') {
        $emailInput = $action === 'resend_otp' && $pendingEmail !== ''
            ? $pendingEmail
            : safe_email((string)($_POST['email'] ?? ''), 160);

        if ($emailInput === '') {
            $error = 'Please enter a valid administrator email address.';
        } elseif (!$brevoReady) {
            $error = 'Transactional email (Brevo) is not configured yet. Configure Brevo in Admin Settings, or reset via server CLI: php setup.php --reset your@email.com "NewStrongPassword12"';
        } else {
            $matchedAdmin = null;
            foreach ($d['admins'] as $adm) {
                if (strtolower((string)$adm['email']) === strtolower($emailInput)) {
                    $matchedAdmin = $adm;
                    break;
                }
            }

            if (!$matchedAdmin) {
                // Still consume rate-limit slot to prevent email enumeration abuse
                $rl = rate_limit_check('otp_send_forgot_password', 3, 15, $emailInput, 45, true);
                if (!$rl['allowed']) {
                    $error = $rl['message'];
                } else {
                    $_SESSION['forgot_step'] = 'verify';
                    $_SESSION['forgot_email'] = $emailInput;
                    $step = 'verify';
                    $pendingEmail = $emailInput;
                    $notice = 'If an administrator account matches that email, a 6-digit verification code has been sent (valid for 10 minutes).';
                }
            } else {
                $issued = otp_issue($matchedAdmin['email'], 'forgot_password', 10, 3, 15);
                if (!$issued['ok']) {
                    $error = $issued['message'];
                } else {
                    $sent = BrevoMailer::sendForgotPasswordOtp($matchedAdmin['email'], (string)$issued['otp'], $d);
                    if (!$sent) {
                        $error = 'Unable to send OTP via Brevo right now. Please verify your Brevo sender & API key or try again shortly.';
                    } else {
                        $_SESSION['forgot_step'] = 'verify';
                        $_SESSION['forgot_email'] = $matchedAdmin['email'];
                        $step = 'verify';
                        $pendingEmail = $matchedAdmin['email'];
                        $notice = 'A 6-digit verification code has been sent to ' . $matchedAdmin['email'] . ' (valid for 10 minutes).';
                    }
                }
            }
        }
    } elseif ($action === 'reset_password') {
        $emailInput = $pendingEmail !== '' ? $pendingEmail : safe_email((string)($_POST['email'] ?? ''), 160);
        $otp = preg_replace('/\D+/', '', val('otp', 10));
        $newPassword = (string)($_POST['password'] ?? '');
        $confirmPassword = (string)($_POST['password_confirm'] ?? '');

        if ($emailInput === '') {
            $error = 'Session expired. Please enter your email again.';
            $step = 'request';
        } elseif (strlen($otp) !== 6) {
            $error = 'Please enter the 6-digit verification code.';
            $step = 'verify';
        } elseif (strlen($newPassword) < 12 || strlen($newPassword) > 128) {
            $error = 'New password must be between 12 and 128 characters.';
            $step = 'verify';
        } elseif (!hash_equals($newPassword, $confirmPassword)) {
            $error = 'Password and confirmation do not match.';
            $step = 'verify';
        } else {
            $verify = otp_verify($emailInput, 'forgot_password', $otp, 5, 15);
            if (!$verify['ok']) {
                $error = $verify['message'];
                $step = 'verify';
            } else {
                $updated = store(function (&$state) use ($emailInput, $newPassword): bool {
                    foreach ($state['admins'] as &$adm) {
                        if (strtolower((string)$adm['email']) === strtolower($emailInput)) {
                            $adm['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
                            return true;
                        }
                    }
                    return false;
                }, true);

                if (!$updated) {
                    $error = 'No matching administrator account found for this code.';
                    $step = 'request';
                    unset($_SESSION['forgot_step'], $_SESSION['forgot_email']);
                } else {
                    rate_limit_reset('admin_login', $emailInput);
                    rate_limit_reset('otp_send_forgot_password', $emailInput);
                    unset($_SESSION['forgot_step'], $_SESSION['forgot_email']);
                    BrevoMailer::sendSecurityNotice(
                        $emailInput,
                        'Admin Password Reset Completed',
                        'Your SMART Tarpaulin Admin password was reset via email OTP verification.',
                        $d
                    );
                    redirect('login.php?reset=1');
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
    <title>Forgot Password | SMART Tarpaulin Admin</title>
    <link rel="icon" type="image/webp" href="../assets/images/opt/logo.webp">
    <link rel="stylesheet" href="../<?= e(asset_v('assets/css/site.css')) ?>">
</head>
<body>
<div class="auth-wrap">
    <?php include __DIR__ . '/bg.php'; ?>
    <div class="auth-card">
        <a class="brand-logo" href="../index.php" style="display:inline-block;margin-bottom:18px"><img src="../assets/images/opt/logo-landscape.webp" width="166" height="48" alt="SMART Tarpaulin"></a>
        <small>ACCOUNT RECOVERY</small>
        <h1 style="font-size:26px;margin:6px 0 8px"><?= $step === 'verify' ? 'Verify OTP &amp; Reset' : 'Forgot Admin Password' ?></h1>
        <p style="color:var(--muted);font-size:14px;margin-bottom:18px">
            <?= $step === 'verify'
                ? 'Enter the 6-digit verification code sent to your email and set a strong new password (minimum 12 characters).'
                : 'Enter your registered admin email address to receive a 6-digit verification code via Brevo.' ?>
        </p>

        <?php if (!$brevoReady && $step === 'request'): ?>
            <div class="admin-alert err" style="font-size:13px">
                <strong>Brevo Email Not Configured:</strong> OTP email delivery requires a Brevo API key &amp; sender email in Admin Settings. If locked out locally, run:<br>
                <code style="display:inline-block;margin-top:6px;word-break:break-all">php setup.php --reset admin@example.com "NewStrongPass12+"</code>
            </div>
        <?php endif; ?>

        <?php if ($notice): ?>
            <div class="admin-alert"><?= e($notice) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="admin-alert err"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($step === 'verify'): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="email" value="<?= e($pendingEmail) ?>">

                <label style="font-size:13px;font-weight:600">Admin Email
                    <input type="email" value="<?= e($pendingEmail) ?>" disabled style="background:var(--surface);color:var(--muted)">
                </label>

                <label style="font-size:13px;font-weight:600">6-Digit OTP Code
                    <input class="otp-input" type="text" name="otp" required minlength="6" maxlength="6" pattern="\d{6}" inputmode="numeric" autocomplete="one-time-code" placeholder="000000">
                </label>

                <label style="font-size:13px;font-weight:600">New Password (12–128 characters)
                    <div class="pw-field">
                        <input type="password" name="password" required minlength="12" maxlength="128" autocomplete="new-password" placeholder="At least 12 characters">
                        <button type="button" class="pw-toggle" aria-label="Show password">Show</button>
                    </div>
                </label>

                <label style="font-size:13px;font-weight:600">Confirm New Password
                    <div class="pw-field">
                        <input type="password" name="password_confirm" required minlength="12" maxlength="128" autocomplete="new-password" placeholder="Repeat new password">
                        <button type="button" class="pw-toggle" aria-label="Show password">Show</button>
                    </div>
                </label>

                <button class="btn" style="width:100%;margin-top:12px">Verify &amp; Reset Password →</button>
            </form>

            <div class="auth-actions-row">
                <form method="post" style="display:inline">
                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                    <input type="hidden" name="action" value="resend_otp">
                    <button type="submit" class="link" style="font-size:13px">Resend OTP</button>
                </form>
                <a href="forgot.php?restart=1" style="font-size:13px">Use different email</a>
            </div>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="action" value="send_otp">
                <label style="font-size:13px;font-weight:600">Registered Admin Email
                    <input type="email" name="email" required maxlength="160" autocomplete="email" inputmode="email" placeholder="admin@mamtatarpaulin.com" value="<?= e($_POST['email'] ?? '') ?>">
                </label>
                <button class="btn" style="width:100%;margin-top:12px">Send 6-Digit Reset OTP →</button>
            </form>
        <?php endif; ?>

        <p style="margin:20px 0 0;text-align:center;font-size:14px">
            <a href="login.php">← Back to Admin Sign In</a>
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
