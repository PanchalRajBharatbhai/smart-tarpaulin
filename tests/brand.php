<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/config/bootstrap.php';
require_once ROOT . '/config/mailer.php';
require_once ROOT . '/config/assistant.php';

function check(bool $pass, string $case): void
{
    if (!$pass) throw new RuntimeException($case);
}

// Fixtures only. These checks neither use the database nor send email.
$cfg = ['site_url'=>'https://smart.example/shop'];
$d = seed();
$d['admins'] = [['email'=>'sales@example.invalid'], ['email'=>'owner@example.invalid']];
$d['settings'] = [
    'email'=>'sales@example.invalid', 'admin_notify_email'=>'sales@example.invalid',
    'phone'=>'+91 00000 00000', 'hours'=>'Monday to Saturday', 'address'=>'Ahmedabad, India',
    'brevo_from_email'=>'sender@example.invalid', 'brevo_ack_enabled'=>'1',
];
$lead = [
    'name'=>'Asha & Co.', 'id'=>'QA-1004', 'email'=>'buyer@example.invalid',
    'phone'=>'+91 00000 00000', 'city'=>'Surat', 'country'=>'India', 'message'=>'<script>unsafe</script>',
];
foreach (['contact','quote','product'] as $kind) {
    $row = $lead + ['source'=>$kind, 'product'=>$kind === 'product' ? 'HDPE Tarpaulin' : ''];
    $messages = BrevoMailer::enquiryMessages($row, $d);
    check(count($messages) === 3, 'Deduplication');
    foreach ($messages as $i=>$m) {
        check($m['replyTo']['email'] === ($i === 2 ? $d['settings']['email'] : $lead['email']), 'Reply address');
        check(str_contains(strtolower($m['subject']), $kind === 'contact' ? 'contact' : 'quote'), 'Subject');
        check(!str_contains($m['html'], '<script>') && str_contains($m['html'], 'Asha &amp; Co.'), 'Escaped fields');
        check(str_contains($m['html'], 'https://smart.example/shop/admin/') === ($i !== 2), 'Dashboard URL visibility');
        check(str_contains(BrevoMailer::htmlToText($m['html']), $lead['id']), 'Plain text reference');
    }
}
$d['settings']['brevo_ack_enabled'] = '0';
check(count(BrevoMailer::enquiryMessages($lead, $d)) === 2, 'Acknowledgement opt-out');
$products = published($d);
$ask = fn($q,$id='')=>sales_reply($q,$products,$d['settings'],$id);
foreach ($products as $p) {
    $id = $p['id'];
    check(($ask($p['name'])['quote_product']['id'] ?? '') === $id, $p['name']);
    check(str_contains($ask('price?', $id)['message'], sales_price($p)), 'Price follow-up');
    $seo = seo_meta('product', $p, $products, $d['settings']);
    check($seo['canonical'] === 'https://smart.example/shop/?page=product&id=' . $id, 'Product canonical');
    check(!str_contains(json_encode($seo['schema']), 'AggregateRating'), 'No site-wide ratings');
}
foreach (['Namaste'=>'Welcome', 'raincoat'=>'Rain Poncho','truck ka rate'=>'Truck Tarpaulin',
    'HDPE vs PP'=>'HDPE Tarpaulin', 'क़ीमत नहीं, ट्रक तिरपाल'=>'Truck Tarpaulin',
    'show all products and prices'=>'90 INR/kg', 'Ahmedabad address'=>'Ahmedabad',
    'bulk order'=>'quantity', 'GSM and colors'=>'grams per square metre'] as $q=>$expected) {
    check(str_contains($ask($q)['message'], $expected), $q);
}
echo "Passed email routing, escaping, SEO and catalogue answers for " . count($products) . " products.\n";
