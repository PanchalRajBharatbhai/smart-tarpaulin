<?php
require '../config/bootstrap.php';
require_once ROOT . '/config/mailer.php';
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'message' => 'Method not allowed.']));
}

check_csrf();

if (val('website') !== '') {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'message' => 'Submission rejected.']));
}

$type = val('type', 20);
if ($type === 'review') {
    rate('review_submit', 10, 3, 15);
} elseif ($type === 'enquiry') {
    rate('enquiry_requests', 0, 30, 15);
} else {
    http_response_code(400);
    exit(json_encode(['ok' => false, 'message' => 'Invalid request type.']));
}

$name = val('name', 100);
$id = uid();

if (mb_strlen($name, 'UTF-8') < 2) {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'message' => 'Please enter your full name (2–100 characters).']));
}

$d = data();

if ($type === 'review') {
    $message = val('message', 1200);
    if (mb_strlen($message, 'UTF-8') < 5) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please write a review message (5–1200 characters).']));
    }
    $rating = (int)val('rating', 4);
    if ($rating < 1 || $rating > 5) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please choose a star rating between 1 and 5.']));
    }
    $row = compact('id', 'name', 'message', 'rating') + [
        'company' => val('company', 120),
        'product' => val('product', 120),
        'approved' => false,
        'date' => date('c'),
    ];
    $key = 'reviews';
} else {
    $message = val('message', 2000);
    if (mb_strlen($message, 'UTF-8') < 5) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please enter your requirements or message (5–2000 characters).']));
    }
    $email = safe_email((string)($_POST['email'] ?? ''), 160);
    $phone = val('phone', 20);
    $city = val('city', 80);
    $state = val('state', 80);
    $country = val('country', 80);

    if ($email === '') {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please enter a valid email address.']));
    }
    if (!valid_phone($phone)) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please enter a valid phone number (7–15 digits).']));
    }
    if (mb_strlen($city, 'UTF-8') < 2 || mb_strlen($state, 'UTF-8') < 2 || mb_strlen($country, 'UTF-8') < 2) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please enter your city, state and country (at least 2 characters each).']));
    }

    $productName = val('product', 120);
    $productId = val('product_id', 40);
    $productImage = '';
    foreach (published($d) as $prod) {
        if (($productId !== '' && $prod['id'] === $productId) || ($productName !== '' && strcasecmp($prod['name'], $productName) === 0)) {
            $productId = $prod['id'];
            $productName = $prod['name'];
            $productImage = $prod['image'];
            break;
        }
    }
    if ($productName !== '' && $productImage === '') {
        foreach (published($d) as $prod) {
            if (stripos($prod['name'], $productName) !== false || stripos($productName, $prod['name']) !== false) {
                $productImage = $prod['image'];
                $productId = $prod['id'];
                break;
            }
        }
    }
    $inquiryType = $productName !== '' ? 'product' : 'general';

    $row = compact('id', 'name', 'message', 'email', 'phone') + [
        'company' => val('company', 120),
        'city' => $city,
        'state' => $state,
        'country' => $country,
        'product' => $productName,
        'product_id' => $productId,
        'product_image' => $productImage,
        'source' => val('source', 12) === 'quote' ? 'quote' : 'contact',
        'inquiry_type' => $inquiryType,
        'quantity' => val('quantity', 80),
        'gsm' => val('gsm', 60),
        'size' => val('size', 100),
        'status' => 'New',
        'date' => date('c'),
    ];
    $key = 'enquiries';
    $purpose = 'enquiry';
    $fields = $row;
    unset($fields['id'], $fields['date']);
    $digest = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
    $code = val('otp', 12);
    if ($code === '') {
        rate('enquiry_send', 5, 8, 15);
        $challenge = email_challenge($email, $purpose, $d);
        if (!$challenge['ok']) {
            http_response_code(isset($challenge['retry_seconds']) ? 429 : 503);
            if (isset($challenge['retry_seconds'])) header('Retry-After: ' . $challenge['retry_seconds']);
            exit(json_encode($challenge));
        }
        $_SESSION['enquiry_digest'] = $digest;
        http_response_code(202);
        exit(json_encode(['ok'=>false, 'verification_required'=>true, 'message'=>$challenge['message']]));
    }
    if (!hash_equals($_SESSION['enquiry_digest'] ?? '', $digest)) {
        http_response_code(422);
        exit(json_encode(['ok'=>false, 'message'=>'Form changed or expired. Request a new code.']));
    }
    $verified = otp_verify($email, $purpose, $code);
    if (!$verified['ok']) {
        http_response_code(isset($verified['retry_seconds']) ? 429 : 422);
        if (isset($verified['retry_seconds'])) header('Retry-After: ' . $verified['retry_seconds']);
        exit(json_encode($verified));
    }
    unset($_SESSION['enquiry_digest']);
    rate('enquiry_submit', 10, 5, 10);
}

store(function (&$dataRef) use ($key, $row) {
    $dataRef[$key][] = $row;
}, true);

if ($type === 'enquiry') {
    try {
        BrevoMailer::sendEnquiryEmails($row, $d);
    } catch (Throwable) {
        error_log('Enquiry notification failed for reference ' . $id);
    }
}

echo json_encode([
    'ok' => true,
    'message' => $type === 'review'
        ? 'Thank you! Your review has been submitted for moderation.'
        : 'Enquiry received! Reference ID: ' . $id,
]);
