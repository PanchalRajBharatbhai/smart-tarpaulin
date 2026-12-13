<?php
declare(strict_types=1);

// The session, address and operation must all match the issuing browser.
function otp_key(string $email, string $purpose): string
{
    return hash('sha256', session_id() . '|' . strtolower(trim($email)) . '|' . $purpose);
}

function otp_issue(string $email, string $purpose, int $ttlMinutes = 10, int $maxPerWindow = 3, int $windowMinutes = 15): array
{
    $check = rate_limit_check('recipient:otp_send_' . $purpose, $maxPerWindow, $windowMinutes, $email, 45);
    if (!$check['allowed']) {
        return ['ok'=>false, 'message'=>$check['message'], 'retry_seconds'=>$check['retry_seconds']];
    }
    $code = (string)random_int(100000, 999999);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $expires = time() + 60 * $ttlMinutes;
    db()->exec('DELETE FROM smart_otps WHERE expires_at <= UNIX_TIMESTAMP() LIMIT 100');
    db()->prepare('INSERT INTO smart_otps (challenge,code_hash,expires_at) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE code_hash=?,attempts=0,expires_at=?')
        ->execute([otp_key($email, $purpose), $hash, $expires, $hash, $expires]);
    return ['ok'=>true, 'otp'=>$code];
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
    $issued = otp_issue($email, $purpose);
    if (!$issued['ok']) return $issued;
    $login = $purpose === 'admin_login';
    $title = $login ? 'Admin sign-in' : 'Confirm your enquiry';
    $html = mail_tpl_otp($title, 'EMAIL VERIFICATION',
        'Use this code to ' . ($login ? 'sign in to SMART Admin.' : 'submit your enquiry to SMART Tarpaulin.'),
        $issued['otp'], 10, '#095fe5');
    if (!BrevoMailer::sendSync($email, $login ? 'Administrator' : 'Customer', "SMART Tarpaulin — $title", $html, null, ['security-otp'], $data)) {
        otp_discard($email, $purpose);
        return ['ok'=>false, 'message'=>'Could not send the code. Please try again later.'];
    }
    return ['ok'=>true, 'message'=>'Enter the six-digit code sent to your email. It expires in 10 minutes.'];
}
