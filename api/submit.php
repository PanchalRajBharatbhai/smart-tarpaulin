<?php
require '../config/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'message' => 'Method not allowed.']));
}

check_csrf();
rate('submit', 3);

if (val('website') !== '') {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'message' => 'Submission rejected.']));
}

$type = val('type');
$name = val('name', 120);
$message = val('message', 3000);
$id = uid();

if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($message, 'UTF-8') < 5) {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'message' => 'Please enter your name and a valid message (at least 5 characters).']));
}

if ($type === 'review') {
    $rating = (int)val('rating');
    if ($rating < 1 || $rating > 5) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please choose a star rating between 1 and 5.']));
    }
    $row = compact('id', 'name', 'message', 'rating') + [
        'company' => val('company', 120),
        'product' => val('product', 160),
        'approved' => false,
        'date' => date('c'),
    ];
    $key = 'reviews';
} elseif ($type === 'enquiry') {
    $email = val('email', 160);
    $phone = val('phone', 40);
    $city = val('city', 100);
    $state = val('state', 100);
    $country = val('country', 100);
    $digits = preg_replace('/\D+/', '', $phone);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please enter a valid email address.']));
    }
    if (strlen($digits) < 7 || strlen($digits) > 15) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please enter a valid phone number (7–15 digits).']));
    }
    if (mb_strlen($city, 'UTF-8') < 2 || mb_strlen($state, 'UTF-8') < 2 || mb_strlen($country, 'UTF-8') < 2) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'message' => 'Please enter your city, state and country.']));
    }

    $productName = val('product', 160);
    $productId = val('product_id', 40);
    $productImage = '';
    $d = data();
    foreach ($d['products'] as $prod) {
        if (($productId !== '' && $prod['id'] === $productId) || ($productName !== '' && strcasecmp($prod['name'], $productName) === 0)) {
            $productId = $prod['id'];
            $productName = $prod['name'];
            $productImage = $prod['image'];
            break;
        }
    }
    if ($productName !== '' && $productImage === '') {
        foreach ($d['products'] as $prod) {
            if (stripos($prod['name'], $productName) !== false || stripos($productName, $prod['name']) !== false) {
                $productImage = $prod['image'];
                $productId = $prod['id'];
                break;
            }
        }
    }
    $inquiryType = $productName !== '' ? 'product' : 'general';

    $row = compact('id', 'name', 'message', 'email', 'phone') + [
        'company' => val('company', 140),
        'city' => $city,
        'state' => $state,
        'country' => $country,
        'product' => $productName,
        'product_id' => $productId,
        'product_image' => $productImage,
        'inquiry_type' => $inquiryType,
        'quantity' => val('quantity', 120),
        'gsm' => val('gsm', 80),
        'size' => val('size', 120),
        'status' => 'New',
        'date' => date('c'),
    ];
    $key = 'enquiries';
} else {
    http_response_code(400);
    exit(json_encode(['ok' => false, 'message' => 'Invalid request type.']));
}

store(function (&$d) use ($key, $row) {
    $d[$key][] = $row;
}, true);

echo json_encode([
    'ok' => true,
    'message' => $type === 'review'
        ? 'Thank you! Your review has been submitted for moderation.'
        : 'Enquiry received! Reference ID: ' . $id,
]);
