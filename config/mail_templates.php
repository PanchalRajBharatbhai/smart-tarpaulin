<?php
declare(strict_types=1);

function mail_esc($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mail_layout(string $title, string $badge, string $headline, string $subtitle, string $bodyHtml, string $accent = '#0a7b5c'): string
{
    $year = date('Y');
    $t = mail_esc($title);
    $b = mail_esc($badge);
    $h = mail_esc($headline);
    $s = mail_esc($subtitle);
    return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>{$t}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f7fa;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#243b53;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f7fa;">
  <tr>
    <td align="center" style="padding:28px 12px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#ffffff;border:1px solid #e3e9ef;border-radius:14px;overflow:hidden;">
        <tr>
          <td style="height:4px;background:{$accent};line-height:4px;font-size:0;">&nbsp;</td>
        </tr>
        <tr>
          <td style="padding:26px 28px 18px;border-bottom:1px solid #e9eff5;background:#fbfcfd;">
            <div style="font-size:11px;font-weight:700;letter-spacing:1.6px;text-transform:uppercase;color:{$accent};margin-bottom:6px;">{$b}</div>
            <h1 style="margin:0 0 6px;font-size:22px;line-height:1.3;color:#0f2942;font-weight:700;">{$h}</h1>
            <p style="margin:0;font-size:14px;line-height:1.5;color:#52667a;">{$s}</p>
          </td>
        </tr>
        <tr>
          <td style="padding:24px 28px;font-size:14.5px;line-height:1.65;color:#243b53;">
            {$bodyHtml}
          </td>
        </tr>
        <tr>
          <td style="padding:18px 28px;background:#f7f9fc;border-top:1px solid #e9eff5;font-size:12px;line-height:1.55;color:#64748b;">
            <strong style="color:#0f2942;">SMART Tarpaulin · Mamta Tarpaulin</strong><br>
            405–406, Gopalcharan Industrial Hub, Bakrol, Ahmedabad, Gujarat 382430, India<br>
            &copy; {$year} Mamta Tarpaulin. All rights reserved.
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;
}

function mail_tpl_admin_enquiry(array $row, string $adminUrl = ''): string
{
    $isProd = ($row['inquiry_type'] ?? '') === 'product' || trim((string)($row['product'] ?? '')) !== '';
    $typeLabel = $isProd ? 'Product Quotation Request' : 'General Contact Enquiry';
    $accent = $isProd ? '#0a7b5c' : '#0f2942';

    $loc = implode(', ', array_filter([
        trim((string)($row['city'] ?? '')),
        trim((string)($row['state'] ?? '')),
        trim((string)($row['country'] ?? '')),
    ]));

    $fields = [
        'Reference ID' => $row['id'] ?? '',
        'Customer Name' => $row['name'] ?? '',
        'Company' => !empty($row['company']) ? $row['company'] : '—',
        'Email' => $row['email'] ?? '',
        'Phone' => $row['phone'] ?? '',
        'Location' => $loc ?: '—',
        'Product' => !empty($row['product']) ? $row['product'] : 'General Enquiry',
        'GSM / Pack' => !empty($row['gsm']) ? $row['gsm'] : '—',
        'Size / Dimensions' => !empty($row['size']) ? $row['size'] : '—',
        'Quantity' => !empty($row['quantity']) ? $row['quantity'] : '—',
        'Submitted At' => date('d M Y, h:i A', strtotime((string)($row['date'] ?? 'now'))),
    ];

    $rowsHtml = '';
    foreach ($fields as $label => $val) {
        $l = mail_esc($label);
        $v = mail_esc($val);
        if ($label === 'Email' && $val !== '') {
            $v = '<a href="mailto:' . $v . '" style="color:#0a7b5c;text-decoration:none;font-weight:600;">' . $v . '</a>';
        } elseif ($label === 'Phone' && $val !== '') {
            $v = '<a href="tel:' . $v . '" style="color:#0f2942;text-decoration:none;font-weight:600;">' . $v . '</a>';
        }
        $rowsHtml .= '<tr>'
            . '<td style="padding:8px 10px;border-bottom:1px solid #edf2f7;color:#52667a;font-size:13px;width:155px;vertical-align:top;">' . $l . '</td>'
            . '<td style="padding:8px 10px;border-bottom:1px solid #edf2f7;color:#0f2942;font-size:13.5px;font-weight:600;">' . $v . '</td>'
            . '</tr>';
    }

    $msgHtml = nl2br(mail_esc($row['message'] ?? ''));
    $ctaHtml = $adminUrl !== ''
        ? '<p style="margin:22px 0 0;"><a href="' . mail_esc($adminUrl) . '" style="display:inline-block;background:#0a7b5c;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600;font-size:14px;">Open Admin Enquiries &rarr;</a></p>'
        : '';

    $body = <<<HTML
<p style="margin:0 0 14px;">A new customer submission has been received on the SMART Tarpaulin website.</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f8fafc;border:1px solid #e3e9ef;border-radius:10px;margin-bottom:18px;">
  {$rowsHtml}
</table>
<div style="background:#f8f4ed;border-left:3px solid {$accent};padding:14px 16px;border-radius:6px;">
  <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#52667a;margin-bottom:6px;">Customer Message</div>
  <div style="font-size:14px;color:#0f2942;line-height:1.6;">{$msgHtml}</div>
</div>
{$ctaHtml}
<p style="margin:18px 0 0;font-size:12.5px;color:#64748b;">Tip: You can reply directly to this email to respond to <strong>{$fields['Customer Name']}</strong>.</p>
HTML;

    return mail_layout($typeLabel, 'NEW LEAD · SMART TARPAULIN', $typeLabel, 'From ' . ($row['name'] ?? 'Customer'), $body, $accent);
}

function mail_tpl_customer_ack(array $row, array $settings): string
{
    $name = mail_esc($row['name'] ?? 'Valued Customer');
    $ref = mail_esc($row['id'] ?? '');
    $prod = mail_esc(!empty($row['product']) ? $row['product'] : 'Custom Tarpaulin Enquiry');
    $phone = mail_esc($settings['phone'] ?? '+91 8306419365');
    $hours = mail_esc($settings['hours'] ?? 'Mon–Sat, 10 AM–7 PM');

    $specs = [];
    if (!empty($row['gsm'])) $specs[] = '<li><strong>GSM / Pack:</strong> ' . mail_esc($row['gsm']) . '</li>';
    if (!empty($row['size'])) $specs[] = '<li><strong>Size:</strong> ' . mail_esc($row['size']) . '</li>';
    if (!empty($row['quantity'])) $specs[] = '<li><strong>Quantity:</strong> ' . mail_esc($row['quantity']) . '</li>';
    $specList = $specs ? '<ul style="margin:8px 0 0;padding-left:18px;color:#334155;">' . implode('', $specs) . '</ul>' : '';

    $body = <<<HTML
<p style="margin:0 0 14px;">Dear <strong>{$name}</strong>,</p>
<p style="margin:0 0 16px;">Thank you for contacting <strong>Mamta Tarpaulin (SMART Tarpaulin)</strong>. We have received your enquiry and our sales desk will get back to you within <strong>1 business day</strong> with availability and pricing.</p>
<div style="background:#f7f9fc;border:1px solid #e3e9ef;border-radius:10px;padding:16px 18px;margin-bottom:18px;">
  <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#0a7b5c;margin-bottom:6px;">Enquiry Summary</div>
  <div style="font-size:14px;color:#0f2942;"><strong>Reference ID:</strong> {$ref}</div>
  <div style="font-size:14px;color:#0f2942;margin-top:4px;"><strong>Topic / Product:</strong> {$prod}</div>
  {$specList}
</div>
<p style="margin:0 0 6px;font-size:13.5px;color:#475569;">Need urgent assistance? Call us at <a href="tel:{$phone}" style="color:#0a7b5c;font-weight:600;text-decoration:none;">{$phone}</a> ({$hours}).</p>
HTML;

    return mail_layout('Enquiry Received — SMART Tarpaulin', 'CONFIRMATION', 'We received your enquiry', 'Reference ID: ' . ($row['id'] ?? ''), $body, '#0a7b5c');
}

function mail_tpl_otp(string $title, string $badge, string $intro, string $otp, int $expiryMinutes = 10, string $accent = '#0a7b5c'): string
{
    $code = mail_esc($otp);
    $exp = (int)$expiryMinutes;
    $introEsc = mail_esc($intro);
    $body = <<<HTML
<p style="margin:0 0 14px;">Hello,</p>
<p style="margin:0 0 18px;">{$introEsc}</p>
<div style="background:#f8fafc;border:1.5px dashed {$accent};border-radius:12px;padding:22px;text-align:center;margin:0 0 18px;">
  <div style="font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#64748b;margin-bottom:8px;">One-Time Verification Code</div>
  <div style="font-size:32px;font-weight:800;letter-spacing:8px;color:#0f2942;font-family:'Courier New',monospace;">{$code}</div>
  <div style="font-size:12.5px;color:#64748b;margin-top:8px;">Valid for {$exp} minutes &middot; Do not share this code</div>
</div>
<p style="margin:0;font-size:13px;color:#64748b;">If you did not initiate this request, you can safely ignore this email and review your admin password.</p>
HTML;

    return mail_layout($title, $badge, $title, 'SMART Tarpaulin Admin Security', $body, $accent);
}

function mail_tpl_security_notice(string $headline, string $details): string
{
    $det = mail_esc($details);
    $time = date('d M Y, h:i A T');
    $body = <<<HTML
<p style="margin:0 0 14px;">Hello Administrator,</p>
<p style="margin:0 0 14px;">{$det}</p>
<div style="background:#fef3c7;border-left:3px solid #d97706;padding:12px 15px;border-radius:6px;font-size:13px;color:#78350f;">
  <strong>Time:</strong> {$time}<br>
  If you did not make this change, reset your admin password immediately.
</div>
HTML;
    return mail_layout($headline, 'SECURITY ALERT', $headline, 'SMART Tarpaulin Admin Account', $body, '#d97706');
}
