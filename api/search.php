<?php
require '../config/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

rate('search_api', 0, 60, 1);

$q = trim((string)($_GET['q'] ?? ''));
$q = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $q), 0, 100, 'UTF-8');
$ql = mb_strtolower($q, 'UTF-8');

$d = data();
$products = published($d);
$results = [];

foreach ($products as $p) {
    $colors = parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? ''));
    $gsmOpts = parse_gsm_options($p['gsm_options'] ?? '', (string)($p['gsm'] ?? ''), (string)($p['category'] ?? ''));
    $haystack = mb_strtolower(implode(' ', [
        $p['name'],
        $p['category'],
        $p['material'] ?? '',
        $p['gsm'] ?? '',
        implode(' ', $gsmOpts),
        implode(' ', array_column($colors, 'name')),
        $p['description'] ?? '',
        $p['listed_price'] ?? '',
    ]), 'UTF-8');

    $score = 0;
    if ($ql === '') {
        $score = 1;
    } else {
        if (mb_stripos($p['name'], $ql, 0, 'UTF-8') === 0) $score += 100;
        elseif (mb_stripos($p['name'], $ql, 0, 'UTF-8') !== false) $score += 60;
        if (mb_stripos($p['category'], $ql, 0, 'UTF-8') !== false) $score += 40;
        if (str_contains($haystack, $ql)) $score += 25;
        $words = preg_split('/\s+/u', $ql, -1, PREG_SPLIT_NO_EMPTY);
        $matchedWords = 0;
        foreach ($words as $w) {
            if (str_contains($haystack, $w)) {
                $matchedWords++;
                $score += 12;
            }
        }
        if ($words && $matchedWords === count($words)) $score += 20;
    }

    if ($score > 0) {
        $results[] = [
            'score' => $score,
            'type' => 'product',
            'id' => $p['id'],
            'name' => $p['name'],
            'category' => $p['category'],
            'material' => $p['material'] ?? '',
            'gsm' => $p['gsm'] ?: 'Custom',
            'price' => !empty($p['listed_price']) ? $p['listed_price'] : 'Request Quote',
            'thumb' => img_opt($p['image'], 'thumb'),
            'url' => '?page=product&id=' . urlencode($p['id']),
            'colors' => array_slice(array_column($colors, 'name'), 0, 5),
        ];
    }
}

usort($results, fn($a, $b) => $b['score'] <=> $a['score']);

$galleryMatches = [];
if ($ql !== '') {
    foreach ($d['gallery'] as $g) {
        $gh = mb_strtolower($g['name'] . ' ' . $g['description'], 'UTF-8');
        if (str_contains($gh, $ql)) {
            $galleryMatches[] = [
                'type' => 'gallery',
                'name' => $g['name'],
                'description' => $g['description'],
                'thumb' => img_opt($g['image'], 'thumb'),
                'url' => '?page=gallery',
            ];
        }
    }
}

echo json_encode([
    'query' => $q,
    'products' => array_slice($results, 0, 8),
    'gallery' => array_slice($galleryMatches, 0, 4),
    'total_products' => count($products),
], JSON_UNESCAPED_UNICODE);
