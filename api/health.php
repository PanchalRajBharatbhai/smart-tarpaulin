<?php
require '../config/bootstrap.php';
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

$healthy = $storageWritable && $stateOk;
http_response_code($healthy ? 200 : 503);

echo json_encode([
    'ok' => $healthy,
    'php' => PHP_VERSION,
    'storage' => $storageWritable ? 'writable' : 'readonly',
    'uploads' => $uploadsWritable ? 'writable' : 'readonly',
    'data' => $stateOk ? 'ok' : 'error',
    'timestamp' => gmdate('c'),
]);
