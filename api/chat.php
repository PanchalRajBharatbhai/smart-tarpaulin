<?php
require '../config/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit(json_encode(['message' => 'Method not allowed.']));
}

check_csrf();
rate('chat', 1);

$q = val('question', 1000);
if ($q === '') {
    http_response_code(422);
    exit(json_encode(['message' => 'Please type a question.']));
}

$d = data();
$products = published($d);
$s = $d['settings'];
$ql = mb_strtolower($q, 'UTF-8');

// Synonym normalization for smarter matching
$norm = str_replace(
    ['raincoat', 'rain coat', 'rainwear', 'rainware', 'ponchu', 'pancho', 'lorry', 'tempo', 'farm', 'crop', 'crops', 'sheet', 'cost', 'rate', 'rates', 'price', 'prices', 'weight', 'thickness', 'shade', 'shades', 'colour', 'colours', 'location', 'map', 'timing', 'timings'],
    ['poncho', 'poncho', 'poncho', 'poncho', 'poncho', 'poncho', 'truck', 'truck', 'agriculture', 'agriculture', 'agriculture', 'tarpaulin', 'price', 'price', 'price', 'price', 'price', 'gsm', 'gsm', 'color', 'color', 'color', 'color', 'address', 'address', 'hours', 'hours'],
    $ql
);

$scored = [];
$tokens = array_values(array_unique(array_filter(preg_split('/[^a-z0-9]+/i', $norm . ' ' . $ql), fn($t) => strlen($t) >= 2)));
$stop = ['what', 'which', 'about', 'have', 'with', 'your', 'this', 'that', 'from', 'available', 'price', 'color', 'colors', 'gsm', 'tell', 'need', 'want', 'for', 'the', 'and', 'can', 'you', 'give', 'please', 'are', 'how', 'much', 'of', 'is', 'in', 'on', 'to', 'me', 'do', 'or', 'it', 'my', 'any', 'all', 'get', 'list', 'show'];
$generic = ['smart', 'tarpaulin', 'tarpaulins'];
$keywords = array_values(array_diff($tokens, $stop));

foreach ($products as $p) {
    $colors = parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? ''));
    $gsmOpts = parse_gsm_options($p['gsm_options'] ?? '', (string)($p['gsm'] ?? ''), (string)($p['category'] ?? ''));
    $pname = mb_strtolower($p['name'], 'UTF-8');
    $pcat = mb_strtolower($p['category'], 'UTF-8');
    $text = mb_strtolower(implode(' ', [
        $p['name'],
        $p['category'],
        $p['material'] ?? '',
        $p['description'] ?? '',
        $p['gsm'] ?? '',
        implode(' ', $gsmOpts),
        implode(' ', array_column($colors, 'name')),
    ]), 'UTF-8');

    $score = 0;
    if ($pname !== '' && (str_contains($ql, $pname) || str_contains($norm, $pname))) {
        $score += 30;
    }
    foreach ($keywords as $kw) {
        $isGeneric = in_array($kw, $generic, true);
        if (str_contains($pname, $kw)) $score += $isGeneric ? 2 : 12;
        elseif (str_contains($pcat, $kw)) $score += $isGeneric ? 1 : 6;
        elseif (preg_match('/\b' . preg_quote($kw, '/') . '/i', $text)) $score += $isGeneric ? 1 : 3;
    }
    if ($score > 0) {
        $scored[] = ['score' => $score, 'product' => $p, 'colors' => $colors, 'gsm_opts' => $gsmOpts];
    }
}
usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

$links = [];
$answer = '';

if (preg_match('/^(hi|hello|hey|namaste|hii+|good\s*(morning|afternoon|evening))\b/i', trim($q))) {
    $names = array_map(fn($p) => $p['name'], $products);
    $answer = "Hello! Welcome to SMART Tarpaulin (Mamta Tarpaulin, Ahmedabad).\n\nOur current range includes: " . implode(', ', $names) . ".\n\nAsk me about any product's price, GSM options, available colors, bulk quotes, or our Ahmedabad contact details.";
} elseif (preg_match('/\b(contact|phone|call|mobile|number|address|where|hours|open|gst|gstin|owner|email|visit)\b/i', $norm)) {
    $answer = "Mamta Tarpaulin (SMART Tarpaulin)\n"
        . "• Phone: {$s['phone']}\n"
        . (!empty($s['email']) ? "• Email: {$s['email']}\n" : '')
        . "• Address: {$s['address']}\n"
        . "• Business Hours: {$s['hours']}\n"
        . "• GSTIN: 24AERPB5724M1Z9 · Contact: Badra Ram Prajapat";
    $links[] = ['label' => 'Contact & Map →', 'url' => '?page=contact'];
} elseif ($scored) {
    $top = $scored[0];
    $tp = $top['product'];
    $cList = implode(', ', array_column($top['colors'], 'name'));
    $gList = implode(', ', $top['gsm_opts']);
    $price = !empty($tp['listed_price']) ? $tp['listed_price'] : 'Request current quotation';
    $mat = !empty($tp['material']) ? $tp['material'] : 'Confirm on request';
    $avail = !empty($tp['availability']) ? $tp['availability'] : 'Confirm with team';

    $answer = "{$tp['name']} ({$tp['category']})\n"
        . "{$tp['description']}\n\n"
        . "• Material: {$mat}\n"
        . "• GSM / Pack Options: {$gList}\n"
        . "• Available Colors: {$cList}\n"
        . "• Pricing: {$price}\n"
        . "• Availability: {$avail}";
    $links[] = ['label' => 'View ' . $tp['name'] . ' →', 'url' => '?page=product&id=' . urlencode($tp['id'])];

    if (count($scored) > 1 && $scored[1]['score'] >= 6) {
        $sec = $scored[1]['product'];
        $answer .= "\n\nRelated option: {$sec['name']} (" . (!empty($sec['listed_price']) ? $sec['listed_price'] : 'Quote') . ").";
        $links[] = ['label' => 'View ' . $sec['name'] . ' →', 'url' => '?page=product&id=' . urlencode($sec['id'])];
    }
} elseif (preg_match('/\b(all\s*products?|products?|catalog|catalogue|range|list|sell|items?)\b/i', $norm)) {
    $lines = [];
    foreach ($products as $p) {
        $pr = !empty($p['listed_price']) ? $p['listed_price'] : 'Request Quote';
        $lines[] = "• {$p['name']} ({$p['category']}) — {$pr}";
    }
    $answer = "Here are all " . count($products) . " products currently available:\n\n" . implode("\n", $lines) . "\n\nAsk about any product by name for colors, GSM and pack options.";
    $links[] = ['label' => 'Browse Full Catalogue →', 'url' => '?page=products'];
} elseif (preg_match('/\b(color)\b/i', $norm)) {
    $allCols = [];
    foreach ($products as $p) {
        foreach (parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? '')) as $c) {
            $allCols[$c['name']] = true;
        }
    }
    $answer = "Across our tarpaulin and rainwear range, available colors include: " . implode(', ', array_keys($allCols)) . ".\n\nColor availability depends on the product—open any product page to select your preferred shade.";
    $links[] = ['label' => 'Explore Products →', 'url' => '?page=products'];
} elseif (preg_match('/\b(gsm)\b/i', $norm)) {
    $answer = "Our listed waterproof PP tarpaulin GSM range is 70–450 GSM (commonly requested grades: 90, 120, 200, 300, and 450 GSM), plus lightweight reusable options for SMART Rain Ponchos.\n\nEach product page lists its exact selectable GSM / pack options.";
    $links[] = ['label' => 'Compare Products →', 'url' => '?page=products'];
} elseif (preg_match('/\b(price|bulk|order|quote|quotation|moq|custom|size|buy|delivery|shipping)\b/i', $norm)) {
    $priced = [];
    foreach ($products as $p) {
        if (!empty($p['listed_price']) && stripos($p['listed_price'], 'quote') === false) {
            $priced[] = "• {$p['name']}: {$p['listed_price']}";
        }
    }
    $answer = ($priced ? "Listed base rates:\n" . implode("\n", $priced) . "\n\n" : '')
        . "For custom dimensions, bulk orders, or current rates on other grades, click 'Request a quote' (or call {$s['phone']}) with your product, GSM/pack, color, and quantity.";
} else {
    $matchedGal = [];
    foreach ($d['gallery'] as $g) {
        $gh = mb_strtolower($g['name'] . ' ' . $g['description'], 'UTF-8');
        foreach ($keywords as $kw) {
            if (str_contains($gh, $kw)) {
                $matchedGal[] = "• {$g['name']}: {$g['description']}";
                break;
            }
        }
    }
    if ($matchedGal) {
        $answer = "Yes, we cover that application:\n\n" . implode("\n", array_slice($matchedGal, 0, 3)) . "\n\nShare your required dimensions and GSM for a tailored recommendation.";
        $links[] = ['label' => 'View Applications Gallery →', 'url' => '?page=gallery'];
    } else {
        $names = array_map(fn($p) => $p['name'], array_slice($products, 0, 5));
        $answer = "I can help with product details, GSM grades, colors, pricing, applications, or contact details.\n\nTry asking about: " . implode(', ', $names) . " — or call us at {$s['phone']}.";
    }
}

// Optional live LLM enhancement if API key is configured in config/local.php
if (config('ai_key') && config('ai_model') && function_exists('curl_init')) {
    $richProducts = array_map(function ($p) {
        return [
            'id' => $p['id'],
            'name' => $p['name'],
            'category' => $p['category'],
            'material' => $p['material'] ?? '',
            'gsm' => $p['gsm'] ?? '',
            'gsm_options' => parse_gsm_options($p['gsm_options'] ?? '', (string)($p['gsm'] ?? ''), (string)($p['category'] ?? '')),
            'colors' => array_column(parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? '')), 'name'),
            'listed_price' => $p['listed_price'] ?? '',
            'availability' => $p['availability'] ?? '',
            'description' => $p['description'] ?? '',
        ];
    }, $products);
    $facts = json_encode(['products' => $richProducts, 'contact' => $s], JSON_UNESCAPED_UNICODE);

    $ch = curl_init(config('ai_url', 'https://api.openai.com/v1/chat/completions'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . config('ai_key')],
        CURLOPT_POSTFIELDS => json_encode([
            'model' => config('ai_model'),
            'messages' => [
                ['role' => 'system', 'content' => 'Answer only using these approved SMART Tarpaulin / Mamta Tarpaulin facts; never invent specifications or prices. Reply concisely in the user language. ' . $facts],
                ['role' => 'user', 'content' => $q],
            ],
        ]),
    ]);
    $r = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    $answer = $r['choices'][0]['message']['content'] ?? $answer;
}

echo json_encode([
    'message' => $answer,
    'links' => $links,
], JSON_UNESCAPED_UNICODE);
