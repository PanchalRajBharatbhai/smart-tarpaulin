<?php
require '../config/bootstrap.php';
require_once ROOT . '/config/mailer.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$storageWritable = is_writable(ROOT . '/storage');
$uploadsWritable = is_writable(ROOT . '/uploads');
$stateOk = false;

try {
    $d = data();
    $stateOk = is_array($d) && isset($d['products']);
} catch (Throwable) {
    $stateOk = false;
}

$healthy = $storageWritable && $uploadsWritable && $stateOk;
http_response_code($healthy ? 200 : 503);

echo json_encode([
    'ok' => $healthy,
    'mysql' => $stateOk ? 'connected' : 'unavailable',
    'email_configured' => $stateOk && BrevoMailer::isConfigured($d),
    'admin_configured' => $stateOk && !empty($d['admins']),
    'storage' => $storageWritable ? 'writable' : 'readonly',
    'uploads' => $uploadsWritable ? 'writable' : 'readonly',
    'data' => $stateOk ? 'ok' : 'error',
    'timestamp' => gmdate('c'),
]);
