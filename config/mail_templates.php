<?php
declare(strict_types=1);

function mail_esc($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mail_layout(string $title, string $badge, string $headline, string $subtitle, string $body, string $accent = '#095fe5'): string
{
    [$title, $badge, $headline, $subtitle] = array_map('mail_esc', [$title, $badge, $headline, $subtitle]);
    $year = date('Y');
    return <<<HTML
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title}</title>
<style>
@media only screen and (max-width:480px){
 .outer{padding:12px 6px!important}.pad{padding:24px 18px!important}
 .field{display:block!important;width:auto!important;padding:6px 12px!important;border:0!important}
 .field-name{padding-bottom:0!important}.field-value{padding-top:2px!important;padding-bottom:10px!important}
 h1{font-size:24px!important}
}
</style></head>
<body style="margin:0;background:#edf3fa;font-family:Arial,Helvetica,sans-serif;color:#203858">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#edf3fa"><tr><td class="outer" align="center" style="padding:32px 12px">
<!--[if mso]><table width="600" role="presentation"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:600px;border-radius:16px;overflow:hidden;border-collapse:separate;table-layout:fixed;text-align:left">
<tr><td class="pad" bgcolor="#081f40" style="padding:30px 36px;color:#ffffff;border-top:5px solid {$accent}">
<div style="font-weight:bold;font-size:19px;letter-spacing:1px">SMART <span style="color:#73d7ff">TARPAULIN</span></div>
<div style="font-size:11px;font-weight:bold;letter-spacing:2px;margin:32px 0 10px;color:#91dfff">{$badge}</div>
<h1 style="margin:0 0 8px;font-size:29px;line-height:1.2;color:#ffffff">{$headline}</h1>
<div style="font-size:14px;line-height:1.5;color:#cfdef5;overflow-wrap:anywhere">{$subtitle}</div></td></tr>
<tr><td class="pad" style="padding:30px 36px;font-size:15px;line-height:1.6;overflow-wrap:anywhere">{$body}</td></tr>
<tr><td style="border-top:1px solid #dfebf7;padding:20px;text-align:center;color:#516580;font-size:12px;line-height:1.7">
<strong>Mamta Tarpaulin</strong> &nbsp; · &nbsp; Ahmedabad, Gujarat, India<br>© {$year} SMART Tarpaulin</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table></body></html>
HTML;
}

function mail_fields(array $fields): string
{
    $rows = '';
    foreach ($fields as $label => $value) {
        if (trim((string)$value) === '') continue;
        $text = mail_esc($value);
        if ($label === 'Email' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $text = '<a style="color:#064fc2" href="mailto:' . $text . '">' . $text . '</a>';
        } elseif ($label === 'Phone') {
            $text = '<a style="color:#064fc2" href="tel:' . preg_replace('/[^+0-9]/', '', $value) . '">' . $text . '</a>';
        }
        $rows .= '<tr><td class="field field-name" width="35%" valign="top" style="padding:10px 14px;color:#526783;font-size:13px;border-bottom:1px solid #dee9f6">' . mail_esc($label)
            . '</td><td class="field field-value" style="padding:10px 14px;color:#112c51;font-size:14px;font-weight:bold;border-bottom:1px solid #dee9f6;overflow-wrap:anywhere">' . $text . '</td></tr>';
    }
    return '<table role="presentation" width="100%" bgcolor="#f3f7fd" cellspacing="0" cellpadding="0" style="table-layout:fixed;border-radius:10px;margin:18px 0">' . $rows . '</table>';
}

function mail_specs(array $row): array
{
    return [
        'Product' => $row['product'] ?? '',
        'Grade / pack' => $row['gsm'] ?? '',
        'Size' => $row['size'] ?? '',
        'Quantity' => $row['quantity'] ?? '',
        'Location' => implode(', ', array_filter([$row['city'] ?? '', $row['state'] ?? '', $row['country'] ?? ''])),
    ];
}

function mail_is_quote(array $row): bool
{
    return ($row['source'] ?? '') === 'quote' || ($row['inquiry_type'] ?? '') === 'product' || !empty($row['product']);
}

function mail_tpl_admin_enquiry(array $row, string $adminUrl = ''): string
{
    $title = mail_is_quote($row) ? 'New quote request' : 'New contact enquiry';
    $body = '<strong>Customer details</strong>' . mail_fields([
        'Name'=>$row['name'], 'Company'=>$row['company'] ?? '', 'Email'=>$row['email'], 'Phone'=>$row['phone'],
    ] + mail_specs($row));
    $body .= '<strong>Customer message</strong><p style="border-left:3px solid #095fe5;padding-left:14px">' . nl2br(mail_esc($row['message'])) . '</p>';
    if ($adminUrl !== '') {
        $body .= '<a style="background:#095fe5;color:#ffffff;display:inline-block;padding:12px 20px;text-decoration:none;font-weight:bold;border-radius:8px" href="' . mail_esc($adminUrl) . '">View enquiries &rarr;</a>';
    }
    $body .= '<p style="color:#526783;font-size:13px">Reply to this email to reach the customer directly.</p>';
    return mail_layout($title, 'SALES DESK', $title, 'Reference ' . $row['id'] . ' · ' . ($row['date'] ?? ''), $body);
}

function mail_tpl_customer_ack(array $row, array $settings): string
{
    $quote = mail_is_quote($row);
    $title = $quote ? 'Quote request received' : 'Thank you for your enquiry';
    $body = '<p style="margin-top:0">Hello ' . mail_esc($row['name']) . ',</p><p>'
        . ($quote ? 'Our sales team will review your requirements and contact you to confirm specifications, availability and pricing.'
                  : 'Our Ahmedabad team has received your message and will get back to you during business hours.') . '</p>';
    $body .= mail_fields(mail_specs($row)) . '<strong>Your message</strong><p>' . nl2br(mail_esc($row['message'])) . '</p>';
    $body .= '<p>Need to change anything? Reply with your reference number above.</p>'
        . mail_fields(['Phone'=>$settings['phone'] ?? '', 'Hours'=>$settings['hours'] ?? '']);
    return mail_layout($title, 'CONFIRMATION', $title, 'Reference ' . $row['id'], $body);
}

function mail_tpl_otp(string $title, string $badge, string $intro, string $otp, int $expiryMinutes = 10, string $accent = '#095fe5'): string
{
    $body = '<p style="margin-top:0">' . mail_esc($intro) . '</p>'
        . '<div style="background:#edf5ff;color:#073e9d;border-radius:12px;text-align:center;padding:20px 0;font:bold 32px monospace;letter-spacing:6px">' . mail_esc($otp) . '</div>'
        . '<p>Valid for <strong>' . $expiryMinutes . ' minutes</strong>. Use it only on the page where you requested it.</p>'
        . '<p style="font-size:13px;color:#526783">Never share this code, even with our team. If you did not request it, ignore this email.</p>';
    return mail_layout($title, $badge, $title, 'One-time email verification', $body, $accent);
}

function mail_tpl_security_notice(string $headline, string $details, string $accent = '#dd7900'): string
{
    $body = '<p>' . nl2br(mail_esc($details)) . '</p><p>If you did not make this change, contact the site owner immediately.</p>';
    return mail_layout($headline, 'ACCOUNT SECURITY', $headline, gmdate('d M Y · H:i') . ' UTC', $body, $accent);
}
