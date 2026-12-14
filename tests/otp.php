<?php
// Offline clock and store for deterministic resend-window checks.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/config/verification.php';

$clock = 100000;
$records = [];
function rate_bucket_key(string $action, string $email): string
{
    return $action . ':' . strtolower($email);
}

function rate_limit_store_mutate(string $key, callable $fn): array
{
    global $clock, $records;
    return $fn($records, $clock);
}

function expect_budget(bool $allowed, int $seconds, string $purpose = 'admin_login'): void
{
    $result = otp_send_budget('qa@example.invalid', $purpose);
    if ($result['ok'] !== $allowed || $result['retry_seconds'] !== $seconds) {
        throw new RuntimeException('Unexpected OTP budget for ' . $purpose);
    }
}

expect_budget(true, 45);
expect_budget(false, 45);
$clock += 44;
expect_budget(false, 1);
$clock++;
expect_budget(true, 45);
$clock += 45;
expect_budget(true, 810);
$_SESSION = [];
expect_budget(false, 810);
expect_budget(true, 45, 'forgot_password');
$clock += 809;
expect_budget(false, 1);
$clock++;
expect_budget(true, 45);
expect_budget(false, 45);
$clock += 45;
expect_budget(true, 45);
echo "Passed OTP cooldown, rolling cap, session reset and purpose separation.\n";
