<?php
declare(strict_types=1);

// The session, address and operation must all match the issuing browser.
function otp_key(string $email, string $purpose): string
{
    return hash('sha256', session_id() . '|' . strtolower(trim($email)) . '|' . $purpose);
}

// Count initial sends and resends together, across browsers and IP addresses.
function otp_send_budget(string $email, string $purpose): array
{
    $key = rate_bucket_key('recipient:otp_send_' . $purpose, $email);
    $result = rate_limit_store_mutate($key, function (&$records, $now) use ($key) {
        $previous = $records[$key] ?? [];
        $times = $previous['sends'] ?? [];
        // Preserve the old fixed-window budget on upgrade.
        if (!$times && ($previous['reset_at'] ?? 0) > $now) {
            $times = array_fill(0, min(3, $previous['attempts'] ?? 0), $previous['last_at'] ?? 0);
        }
        $times = array_values(array_filter($times, fn($t) => $t > $now - 900));
        $wait = max(0, ($times ? end($times) + 45 : 0) - $now,
            count($times) >= 3 ? $times[0] + 900 - $now : 0);
        if ($wait > 0) {
            return ['ok'=>false, 'retry_seconds'=>$wait, 'message'=>sprintf('Please wait %d:%02d before requesting another OTP.', intdiv($wait, 60), $wait % 60)];
        }
        $times[] = $now;
        $records[$key] = ['sends'=>$times, 'reset_at'=>$now + 900, 'locked_until'=>0];
        return ['ok'=>true, 'retry_seconds'=>count($times) === 3 ? max(45, $times[0] + 900 - $now) : 45];
    });
    $_SESSION['otp_next'][$purpose] = time() + $result['retry_seconds'];
    return $result;
}

function otp_resend_button(string $purpose): void
{
    $seconds = max(0, ($_SESSION['otp_next'][$purpose] ?? 0) - time());
    ?>
    <button type="submit" class="resend-code" data-wait="<?= $seconds ?>">Resend OTP</button>
    <?php
}

// Only replace the current code after the provider accepts the new message.
function otp_issue(string $email, string $purpose, callable $deliver): array
{
    $budget = otp_send_budget($email, $purpose);
    if (!$budget['ok']) return $budget;
    $code = (string)random_int(100000, 999999);
    if (!$deliver($code)) {
        return ['ok'=>false, 'delivery_failed'=>true, 'retry_seconds'=>$budget['retry_seconds'],
            'message'=>'Could not send the OTP. Please try again later.'];
    }
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $expires = time() + 600;
    db()->exec('DELETE FROM smart_otps WHERE expires_at <= UNIX_TIMESTAMP() LIMIT 100');
    db()->prepare('INSERT INTO smart_otps (challenge,code_hash,expires_at) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE code_hash=?,attempts=0,expires_at=?')
        ->execute([otp_key($email, $purpose), $hash, $expires, $hash, $expires]);
    return ['ok'=>true, 'resend_after'=>$budget['retry_seconds'],
        'message'=>'Enter the latest six-digit code sent to your email. It expires in 10 minutes.'];
}

function otp_discard(string $email, string $purpose): void
{
    db()->prepare('DELETE FROM smart_otps WHERE challenge=?')->execute([otp_key($email, $purpose)]);
}

function otp_verify(string $email, string $purpose, string $code, int $maxAttempts = 5, int $lockMinutes = 15): array
{
    $check = rate_limit_check('otp_verify_' . $purpose, $maxAttempts, $lockMinutes, $email);
    if (!$check['allowed']) return ['ok'=>false, 'message'=>$check['message'], 'retry_seconds'=>$check['retry_seconds']];
    $key = otp_key($email, $purpose);
    $result = transaction(function (PDO $pdo) use ($key, $code, $maxAttempts) {
        $stmt = $pdo->prepare('SELECT * FROM smart_otps WHERE challenge=? FOR UPDATE');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        $active = $row && $row['expires_at'] > time();
        $valid = $active && preg_match('/^[0-9]{6}$/D', $code) && password_verify($code, $row['code_hash']);
        if ($active && !$valid && $row['attempts'] + 1 < $maxAttempts) {
            $pdo->prepare('UPDATE smart_otps SET attempts=attempts+1 WHERE challenge=?')->execute([$key]);
            return ['ok'=>false, 'message'=>'Incorrect verification code. Please try again.'];
        }
        $pdo->prepare('DELETE FROM smart_otps WHERE challenge=?')->execute([$key]);
        return $valid ? ['ok'=>true] : ['ok'=>false, 'message'=>'Code expired or unavailable. Request another code.'];
    });
    if ($result['ok']) rate_limit_reset('otp_verify_' . $purpose, $email);
    return $result;
}

function email_challenge(string $email, string $purpose, array $data): array
{
    if (!BrevoMailer::isConfigured($data)) {
        return ['ok'=>false, 'message'=>'Email verification is unavailable. Please contact the site owner.'];
    }
    return otp_issue($email, $purpose, function ($code) use ($email, $purpose, $data) {
        $login = $purpose === 'admin_login';
        $title = $login ? 'Admin sign-in' : 'Confirm your enquiry';
        $html = mail_tpl_otp($title, 'EMAIL VERIFICATION',
            'Use this code to ' . ($login ? 'sign in to SMART Admin.' : 'submit your enquiry to SMART Tarpaulin.'),
            $code, 10, '#095fe5');
        return BrevoMailer::sendSync($email, $login ? 'Administrator' : 'Customer',
            "SMART Tarpaulin — $title", $html, null, ['security-otp'], $data);
    });
}
