<?php
require '../config/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'message' => 'Method not allowed.']));
}

check_csrf();
rate('chat_msg', 1, 25, 10);

$q = val('question', 500);
if ($q === '') {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'message' => 'Please type a question (up to 500 characters).']));
}

require_once ROOT . '/config/assistant.php';
$d = data();
$answer = sales_reply($q, published($d), $d['settings'], val('product_context', 64));
echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
