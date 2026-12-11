<?php
declare(strict_types=1);

require_once __DIR__ . '/mail_templates.php';

class BrevoMailer
{
    public static string $lastError = '';

    public static function settings(array $d = []): array
    {
        if (!$d && function_exists('data')) {
            try {
                $d = data();
            } catch (Throwable) {
                $d = [];
            }
        }
        $s = $d['settings'] ?? [];
        $apiKey = trim((string)($s['brevo_api_key'] ?? ''));
        if ($apiKey === '') {
            $apiKey = trim((string)(config('brevo_api_key') ?: getenv('BREVO_API_KEY') ?: ''));
        }
        $fromEmail = trim((string)($s['brevo_from_email'] ?? ''));
        if ($fromEmail === '') {
            $fromEmail = trim((string)(config('brevo_from_email') ?: getenv('BREVO_FROM_EMAIL') ?: ''));
        }
        $fromName = trim((string)($s['brevo_from_name'] ?? ''));
        if ($fromName === '') {
            $fromName = trim((string)(config('brevo_from_name') ?: getenv('BREVO_FROM_NAME') ?: 'SMART Tarpaulin'));
        }
        $notifyEmail = trim((string)($s['admin_notify_email'] ?? ''));
        if ($notifyEmail === '') {
            $notifyEmail = trim((string)(config('admin_notify_email') ?: getenv('ADMIN_NOTIFY_EMAIL') ?: ''));
        }

        return [
            'api_key' => $apiKey,
            'from_email' => $fromEmail,
            'from_name' => $fromName ?: 'SMART Tarpaulin',
            'notify_email' => $notifyEmail,
            'ack_enabled' => ($s['brevo_ack_enabled'] ?? '1') !== '0',
        ];
    }

    public static function isConfigured(array $d = []): bool
    {
        $cfg = self::settings($d);
        return $cfg['api_key'] !== ''
            && filter_var($cfg['from_email'], FILTER_VALIDATE_EMAIL) !== false
            && function_exists('curl_init');
    }

    public static function adminRecipients(array $d): array
    {
        $cfg = self::settings($d);
        $list = [];
        if ($cfg['notify_email'] !== '' && filter_var($cfg['notify_email'], FILTER_VALIDATE_EMAIL)) {
            $list[strtolower($cfg['notify_email'])] = ['email' => $cfg['notify_email'], 'name' => 'SMART Tarpaulin Admin'];
        }
        $publicEmail = trim((string)($d['settings']['email'] ?? ''));
        if ($publicEmail !== '' && filter_var($publicEmail, FILTER_VALIDATE_EMAIL)) {
            $list[strtolower($publicEmail)] = ['email' => $publicEmail, 'name' => 'Mamta Tarpaulin Sales'];
        }
        foreach (($d['admins'] ?? []) as $adm) {
            $ae = trim((string)($adm['email'] ?? ''));
            if ($ae !== '' && filter_var($ae, FILTER_VALIDATE_EMAIL) && !str_ends_with(strtolower($ae), '@example.com')) {
                $list[strtolower($ae)] = ['email' => $ae, 'name' => 'SMART Tarpaulin Admin'];
            }
        }
        return array_values($list);
    }

    public static function htmlToText(string $html): string
    {
        $text = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $html);
        $text = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', (string)$text);
        $text = preg_replace('/<br\s*\/?>/i', "\n", (string)$text);
        $text = preg_replace('/<\/(p|h[1-6]|tr|div|li)>/i', "\n", (string)$text);
        $text = strip_tags((string)$text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n{3,}/", "\n\n", (string)$text);
        return trim((string)$text);
    }

    private static function logError(string $message): void
    {
        self::$lastError = $message;
        $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
        @file_put_contents(ROOT . '/storage/mail.log', $line, FILE_APPEND | LOCK_EX);
    }

    private static function buildPayload(
        array $cfg,
        string $toEmail,
        string $toName,
        string $subject,
        string $html,
        ?array $replyTo = null,
        array $tags = ['transactional']
    ): array {
        $payload = [
            'sender' => [
                'email' => $cfg['from_email'],
                'name' => $cfg['from_name'],
            ],
            'to' => [
                ['email' => $toEmail, 'name' => $toName !== '' ? $toName : $toEmail],
            ],
            'subject' => $subject,
            'htmlContent' => $html,
            'textContent' => self::htmlToText($html),
            'headers' => [
                'X-Entity-Ref-ID' => bin2hex(random_bytes(8)),
                'X-Auto-Response-Suppress' => 'OOF, AutoReply',
            ],
            'tags' => $tags,
        ];
        if ($replyTo && !empty($replyTo['email']) && filter_var($replyTo['email'], FILTER_VALIDATE_EMAIL)) {
            $payload['replyTo'] = [
                'email' => $replyTo['email'],
                'name' => $replyTo['name'] ?? $replyTo['email'],
            ];
        } else {
            $payload['replyTo'] = [
                'email' => $cfg['from_email'],
                'name' => $cfg['from_name'],
            ];
        }
        return $payload;
    }

    public static function sendSync(
        string $toEmail,
        string $toName,
        string $subject,
        string $html,
        ?array $replyTo = null,
        array $tags = ['transactional'],
        array $d = []
    ): bool {
        self::$lastError = '';
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            self::logError("Invalid recipient email: {$toEmail}");
            return false;
        }
        $cfg = self::settings($d);
        if ($cfg['api_key'] === '' || !filter_var($cfg['from_email'], FILTER_VALIDATE_EMAIL)) {
            self::logError('Brevo API key or sender email is not configured.');
            return false;
        }
        if (!function_exists('curl_init')) {
            self::logError('PHP cURL extension is not enabled.');
            return false;
        }

        $payload = self::buildPayload($cfg, $toEmail, $toName, $subject, $html, $replyTo, $tags);
        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => [
                'accept: application/json',
                'api-key: ' . $cfg['api_key'],
                'content-type: application/json',
            ],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Retry without strict CA verification only if host lacks CA bundle (common on Windows local/shared hosts)
        if ($response === false && $curlErr !== '' && stripos($curlErr, 'SSL') !== false) {
            $ch2 = curl_init('https://api.brevo.com/v3/smtp/email');
            curl_setopt_array($ch2, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER => [
                    'accept: application/json',
                    'api-key: ' . $cfg['api_key'],
                    'content-type: application/json',
                ],
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
            ]);
            $response = curl_exec($ch2);
            $curlErr = curl_error($ch2);
            $code = (int)curl_getinfo($ch2, CURLINFO_HTTP_CODE);
            curl_close($ch2);
        }

        if ($code >= 200 && $code < 300) {
            return true;
        }
        self::logError("Brevo send failed [HTTP {$code}]: " . ($curlErr ?: (string)$response));
        return false;
    }

    public static function sendBatchAsync(array $messages, array $d = []): void
    {
        if (empty($messages)) {
            return;
        }
        $cfg = self::settings($d);
        if ($cfg['api_key'] === '' || !filter_var($cfg['from_email'], FILTER_VALIDATE_EMAIL) || !function_exists('curl_multi_init')) {
            return;
        }

        register_shutdown_function(function () use ($messages, $cfg): void {
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            $mh = curl_multi_init();
            $handles = [];

            foreach ($messages as $m) {
                $to = (string)($m['toEmail'] ?? '');
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $payload = self::buildPayload(
                    $cfg,
                    $to,
                    (string)($m['toName'] ?? $to),
                    (string)($m['subject'] ?? 'SMART Tarpaulin Notification'),
                    (string)($m['html'] ?? ''),
                    $m['replyTo'] ?? null,
                    $m['tags'] ?? ['enquiry']
                );
                $ch = curl_init('https://api.brevo.com/v3/smtp/email');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    CURLOPT_HTTPHEADER => [
                        'accept: application/json',
                        'api-key: ' . $cfg['api_key'],
                        'content-type: application/json',
                    ],
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_TIMEOUT => 8,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[] = $ch;
            }

            if (!$handles) {
                curl_multi_close($mh);
                return;
            }

            $active = null;
            do {
                $status = curl_multi_exec($mh, $active);
                if ($active) {
                    curl_multi_select($mh, 0.5);
                }
            } while ($active && $status === CURLM_OK);

            foreach ($handles as $ch) {
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($code < 200 || $code >= 300) {
                    $resp = (string)curl_multi_getcontent($ch);
                    self::logError("Brevo async send failed [HTTP {$code}]: " . $resp);
                }
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            curl_multi_close($mh);
        });
    }

    public static function sendEnquiryEmails(array $row, array $d): void
    {
        if (!self::isConfigured($d)) {
            return;
        }
        $cfg = self::settings($d);
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $adminUrl = $host !== '' ? "{$scheme}://{$host}/admin/index.php?tab=enquiries" : '';

        $batch = [];
        $adminHtml = mail_tpl_admin_enquiry($row, $adminUrl);
        $isProd = ($row['inquiry_type'] ?? '') === 'product' || trim((string)($row['product'] ?? '')) !== '';
        $typeLabel = $isProd ? 'Product Quote' : 'Contact Enquiry';

        foreach (self::adminRecipients($d) as $rec) {
            $batch[] = [
                'toEmail' => $rec['email'],
                'toName' => $rec['name'],
                'subject' => "[SMART Tarpaulin] New {$typeLabel} from {$row['name']} ({$row['id']})",
                'html' => $adminHtml,
                'replyTo' => ['email' => $row['email'], 'name' => $row['name']],
                'tags' => ['lead-admin', $isProd ? 'product-quote' : 'contact'],
            ];
        }

        if ($cfg['ack_enabled'] && !empty($row['email'])) {
            $userHtml = mail_tpl_customer_ack($row, $d['settings'] ?? []);
            $batch[] = [
                'toEmail' => $row['email'],
                'toName' => $row['name'],
                'subject' => "Enquiry Received (Ref: {$row['id']}) — SMART Tarpaulin",
                'html' => $userHtml,
                'replyTo' => ['email' => $cfg['from_email'], 'name' => $cfg['from_name']],
                'tags' => ['lead-customer-ack'],
            ];
        }

        self::sendBatchAsync($batch, $d);
    }

    public static function sendForgotPasswordOtp(string $email, string $otp, array $d = []): bool
    {
        $html = mail_tpl_otp(
            'Reset Admin Password',
            'PASSWORD RESET OTP',
            'Use the 6-digit verification code below to reset your SMART Tarpaulin Admin password.',
            $otp,
            10,
            '#0f2942'
        );
        return self::sendSync($email, 'SMART Admin', 'Your Admin Password Reset Code — SMART Tarpaulin', $html, null, ['security-otp'], $d);
    }

    public static function sendEmailChangeOtp(string $newEmail, string $otp, array $d = []): bool
    {
        $html = mail_tpl_otp(
            'Confirm New Admin Email',
            'EMAIL VERIFICATION OTP',
            'Enter the 6-digit code below inside Settings & Security to confirm changing your Admin Login ID to this email address.',
            $otp,
            10,
            '#0a7b5c'
        );
        return self::sendSync($newEmail, 'SMART Admin', 'Confirm Your New Admin Email — SMART Tarpaulin', $html, null, ['email-change-otp'], $d);
    }

    public static function sendSecurityNotice(string $email, string $headline, string $details, array $d = []): void
    {
        if (!self::isConfigured($d) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $html = mail_tpl_security_notice($headline, $details);
        self::sendBatchAsync([[
            'toEmail' => $email,
            'toName' => 'SMART Admin',
            'subject' => "[Security Alert] {$headline} — SMART Tarpaulin",
            'html' => $html,
            'tags' => ['security-alert'],
        ]], $d);
    }
}
