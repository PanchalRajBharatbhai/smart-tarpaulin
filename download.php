<?php
require __DIR__ . '/config/bootstrap.php';

// Resolve only files attached to currently visible items. Never take paths from a URL.
$id = (string)($_GET['id'] ?? '');
if (preg_match('/^[a-f0-9]{32}$/D', $id)) {
    $data = data();
    foreach (array_merge(published($data), $data['gallery']) as $item) {
        foreach ($item['documents'] ?? [] as $doc) {
            if ($doc['id'] !== $id) continue;
            $path = ROOT . '/storage/documents/' . $id . '.bin';
            if (!is_file($path)) break;
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="brochure.pdf"; filename*=UTF-8\'\'' . rawurlencode($doc['name']));
            header('Cache-Control: private, no-store');
            header('Content-Security-Policy: sandbox');
            readfile($path);
            exit;
        }
    }
}
http_response_code(404);
echo 'Document unavailable.';
