<?php
function upload_brochures(array &$staged): void
{
    $files = $_FILES['documents'] ?? [];
    $dir = ROOT . '/storage/documents';
    foreach ($files['error'] ?? [] as $i => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        $tmp = $files['tmp_name'][$i];
        $name = basename($files['name'][$i]);
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)
            || $files['size'][$i] > 5242880 || !preg_match('/\.pdf$/iD', $name)
            || (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== 'application/pdf'
            || file_get_contents($tmp, false, null, 0, 5) !== '%PDF-'
            || !str_contains(file_get_contents($tmp, false, null, max(0, filesize($tmp) - 1024)), '%%EOF')) {
            throw new RuntimeException('Please upload valid PDF documents up to 5 MB each. Check your hosting upload limit.');
        }
        if (count($staged) >= 5) throw new RuntimeException('Choose up to five PDFs.');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Document storage is unavailable.');
        }
        $key = bin2hex(random_bytes(16));
        if (!move_uploaded_file($tmp, "$dir/$key.bin")) throw new RuntimeException('Could not save PDF.');
        $staged[] = ['id' => $key, 'name' => mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 100) . '.pdf'];
    }
}

function remove_brochures(array $docs): void
{
    foreach ($docs as $doc) {
        $id = $doc['id'];
        if (preg_match('/^[a-f0-9]{32}$/D', $id)) {
            $path = ROOT . '/storage/documents/' . $id . '.bin';
            if (is_file($path)) unlink($path);
        }
    }
}
