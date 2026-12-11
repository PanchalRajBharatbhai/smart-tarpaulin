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

$d = data();
$products = published($d);
$s = $d['settings'];
$ql = mb_strtolower($q, 'UTF-8');

$isHinglish = preg_match('/\b(namaste|kaise|kya|chahiye|batao|bataiye|kitna|kitne|kaun|bhai|dost|kahan|rate bata|price kya|milta|milega|bhejo|haa|haan|nahi)\b/i', $ql) === 1;

// Synonym normalization for smarter matching across English & Hinglish queries
$norm = str_replace(
    ['raincoat', 'rain coat', 'rainwear', 'rainware', 'ponchu', 'pancho', 'barsati', 'lorry', 'tempo', 'gaadi', 'farm', 'kheti', 'fasal', 'crop', 'crops', 'sheet', 'tirpal', 'tarpal', 'taadpatri', 'cost', 'rate', 'rates', 'price', 'prices', 'kimat', 'bhav', 'weight', 'thickness', 'mota', 'shade', 'shades', 'colour', 'colours', 'rang', 'location', 'map', 'pata', 'timing', 'timings', 'dealer', 'wholesale', 'wholesaler', 'distributor', 'bulk', 'b2b'],
    ['poncho', 'poncho', 'poncho', 'poncho', 'poncho', 'poncho', 'poncho', 'truck', 'truck', 'truck', 'agriculture', 'agriculture', 'agriculture', 'agriculture', 'agriculture', 'tarpaulin', 'tarpaulin', 'tarpaulin', 'tarpaulin', 'price', 'price', 'price', 'price', 'price', 'price', 'price', 'gsm', 'gsm', 'gsm', 'color', 'color', 'color', 'color', 'color', 'address', 'address', 'address', 'hours', 'hours', 'bulk', 'bulk', 'bulk', 'bulk', 'bulk', 'bulk'],
    $ql
);

$scored = [];
$tokens = array_values(array_unique(array_filter(preg_split('/[^a-z0-9]+/i', $norm . ' ' . $ql), fn($t) => strlen($t) >= 2)));
$stop = ['what', 'which', 'about', 'have', 'with', 'your', 'this', 'that', 'from', 'available', 'price', 'color', 'colors', 'gsm', 'tell', 'need', 'want', 'for', 'the', 'and', 'can', 'you', 'give', 'please', 'are', 'how', 'much', 'of', 'is', 'in', 'on', 'to', 'me', 'do', 'or', 'it', 'my', 'any', 'all', 'get', 'list', 'show', 'kya', 'hai', 'hain', 'ka', 'ki', 'ke', 'ko', 'aur', 'batao', 'chahiye'];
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
        if (str_contains($pname, $kw)) {
            $score += $isGeneric ? 2 : 12;
        } elseif (str_contains($pcat, $kw)) {
            $score += $isGeneric ? 1 : 6;
        } elseif (preg_match('/\b' . preg_quote($kw, '/') . '/i', $text)) {
            $score += $isGeneric ? 1 : 3;
        }
    }
    if ($score > 0) {
        $scored[] = ['score' => $score, 'product' => $p, 'colors' => $colors, 'gsm_opts' => $gsmOpts];
    }
}
usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

$links = [];
$quoteProduct = null;
$answer = '';
$trimmed = trim($q);

$isGreeting = preg_match('/^(hi+|hello+|hey+|namaste|namaskar|salam|kem\s*cho|good\s*(morning|afternoon|evening)|hlo+|hola)\b[\s!.,?]*$/i', $trimmed) === 1
    || (str_word_count($trimmed) <= 4 && preg_match('/\b(hi+|hello+|hey+|namaste|good\s*(morning|afternoon|evening))\b/i', $trimmed) === 1 && empty($scored));

if ($isGreeting) {
    $cats = array_values(array_unique(array_map(fn($p) => $p['category'], $products)));
    if ($isHinglish || preg_match('/\bnamaste\b/i', $trimmed)) {
        $answer = "**Namaste! Welcome to SMART Tarpaulin (Mamta Tarpaulin, Ahmedabad).**\n\n"
            . "Main aapka dedicated Product & B2B Sales Assistant hoon. Aap mujhse pooch sakte hain:\n"
            . "- **Products & Specs:** " . implode(', ', $cats) . " range\n"
            . "- **GSM & Colors:** 70–450 GSM sheets, rolls, aur SMART Rain Poncho\n"
            . "- **Bulk & Dealer Quotes:** Custom sizes, MOQ, aur Ahmedabad dispatch rates\n\n"
            . "Aap kis product ya application (transport, agriculture, construction, rainwear) ke baare mein jaanna chahte hain?";
    } else {
        $answer = "**Hello! Welcome to SMART Tarpaulin (Mamta Tarpaulin, Ahmedabad).**\n\n"
            . "I'm your dedicated Product & B2B Sales Assistant. Here is how I can help you today:\n"
            . "- **Product Catalogue:** " . implode(', ', $cats) . " solutions\n"
            . "- **GSM & Color Guide:** 70–450 GSM tarpaulins & SMART Rain Ponchos\n"
            . "- **Bulk & Custom Quotes:** Size, quantity, and dealer pricing enquiries\n"
            . "- **Contact & Dispatch:** Bakrol, Ahmedabad sales desk & GST details\n\n"
            . "Which product or sector requirement can I help you with?";
    }
    $links[] = ['label' => 'Browse Products →', 'url' => '?page=products'];
    $links[] = ['label' => 'Contact Sales →', 'url' => '?page=contact'];
} elseif (preg_match('/\b(thanks|thank\s*you|shukriya|dhanyavaad|ok\s*bye|bye|goodbye)\b/i', $ql) && empty($scored)) {
    $answer = "You're welcome! Whenever you are ready for pricing, custom dimensions, or sample/bulk dispatch from Ahmedabad, feel free to ask or call **{$s['phone']}**.";
    $links[] = ['label' => 'Request a Quote →', 'url' => '#quote'];
} elseif (preg_match('/\b(contact|phone|call|mobile|number|address|where|hours|open|gst|gstin|owner|email|visit|office|factory|ahmedabad|bakrol)\b/i', $norm)) {
    $answer = "**Mamta Tarpaulin · SMART Tarpaulin (Ahmedabad)**\n\n"
        . "- **Phone:** {$s['phone']}\n"
        . (!empty($s['email']) ? "- **Email:** {$s['email']}\n" : '')
        . "- **Address:** {$s['address']}\n"
        . "- **Business Hours:** {$s['hours']}\n"
        . "- **Contact Person:** Badra Ram Prajapat\n"
        . "- **GSTIN:** 24AERPB5724M1Z9\n\n"
        . "You can submit an enquiry online anytime — our sales desk responds within **1 business day**.";
    $links[] = ['label' => 'Contact & Map →', 'url' => '?page=contact'];
} elseif ($scored) {
    $top = $scored[0];
    $tp = $top['product'];
    $cList = implode(', ', array_column($top['colors'], 'name'));
    $gList = implode(', ', $top['gsm_opts']);
    $price = !empty($tp['listed_price']) ? $tp['listed_price'] : 'Request current quotation';
    $mat = !empty($tp['material']) ? $tp['material'] : 'Confirm on request';
    $avail = !empty($tp['availability']) ? $tp['availability'] : 'Confirm with team';

    $answer = "**{$tp['name']}** ({$tp['category']})\n"
        . "{$tp['description']}\n\n"
        . "- **Material:** {$mat}\n"
        . "- **GSM / Pack Options:** {$gList}\n"
        . "- **Available Colors:** {$cList}\n"
        . "- **Listed Pricing:** {$price}\n"
        . "- **Availability:** {$avail}\n\n"
        . "Need custom dimensions or bulk rates? Click **Request Quote** below and our Ahmedabad team will send an exact quotation.";

    $links[] = ['label' => 'View ' . $tp['name'] . ' →', 'url' => '?page=product&id=' . urlencode($tp['id'])];
    $quoteProduct = ['id' => $tp['id'], 'name' => $tp['name']];

    if (count($scored) > 1 && $scored[1]['score'] >= 6) {
        $sec = $scored[1]['product'];
        $secPrice = !empty($sec['listed_price']) ? $sec['listed_price'] : 'Request Quote';
        $answer .= "\n\n**Related Option:** {$sec['name']} ({$secPrice})";
        $links[] = ['label' => 'View ' . $sec['name'] . ' →', 'url' => '?page=product&id=' . urlencode($sec['id'])];
    }
} elseif (preg_match('/\b(all\s*products?|products?|catalog|catalogue|range|list|sell|items?)\b/i', $norm)) {
    $lines = [];
    foreach ($products as $idx => $p) {
        $pr = !empty($p['listed_price']) ? $p['listed_price'] : 'Request Quote';
        $mat = !empty($p['material']) ? $p['material'] . ' · ' : '';
        $lines[] = '- **' . $p['name'] . "** ({$mat}{$p['category']}) — {$pr}";
    }
    $answer = "**SMART Tarpaulin Product Catalogue (" . count($products) . " items)**\n\n"
        . implode("\n", $lines)
        . "\n\nAsk me about any product by name for full **GSM grades, colors, and pack options**.";
    $links[] = ['label' => 'Browse Full Catalogue →', 'url' => '?page=products'];
} elseif (preg_match('/\b(bulk|export|dealer|b2b|moq|custom|size|dimension|order|quote|quotation|buy|delivery|shipping)\b/i', $norm)) {
    $priced = [];
    foreach ($products as $p) {
        if (!empty($p['listed_price']) && stripos($p['listed_price'], 'quote') === false) {
            $priced[] = "- **{$p['name']}:** {$p['listed_price']}";
        }
    }
    $answer = "**B2B, Bulk & Custom Sizing Support**\n\n"
        . ($priced ? "Listed base rates:\n" . implode("\n", $priced) . "\n\n" : '')
        . "- **Custom Sizes:** Tailored tarpaulin dimensions & reinforced grommet spacing on bulk orders\n"
        . "- **Supply Regions:** Pan-India & Asian export destinations (UAE, Saudi Arabia, Oman, Sri Lanka, Bangladesh, Nepal & more)\n"
        . "- **Fast Quotation:** Share product, GSM/pack, color & quantity for exact dispatch rates\n\n"
        . "Click below to request a custom quote or call **{$s['phone']}**.";
    $links[] = ['label' => 'Open Quote Form →', 'url' => '#quote'];
    $links[] = ['label' => 'Browse Products →', 'url' => '?page=products'];
} elseif (preg_match('/\b(color)\b/i', $norm)) {
    $allCols = [];
    foreach ($products as $p) {
        foreach (parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? '')) as $c) {
            $allCols[$c['name']] = true;
        }
    }
    $answer = "**Available Color Options**\n\n"
        . "Across our tarpaulin and rainwear range, we supply:\n"
        . "- " . implode("\n- ", array_keys($allCols))
        . "\n\nOpen any product page to preview shades and select your preferred color before requesting a quote.";
    $links[] = ['label' => 'Explore Products →', 'url' => '?page=products'];
} elseif (preg_match('/\b(gsm)\b/i', $norm)) {
    $answer = "**GSM Grade & Thickness Guide**\n\n"
        . "- **90–120 GSM:** Lightweight covers for temporary shelter, dust protection & light agriculture\n"
        . "- **200–250 GSM:** Medium-duty covers for warehousing, market stalls & general cargo\n"
        . "- **300–450 GSM:** Heavy-duty waterproof grades for commercial trucks, machinery & pond/monsoon protection\n"
        . "- **SMART Rain Poncho:** Lightweight reusable 100% waterproof LDPE (Retail Pouch, Bulk 25 pcs, Wholesale 100+ pcs)\n\n"
        . "Ask about any product to see its selectable GSM / pack options.";
    $links[] = ['label' => 'Compare Products →', 'url' => '?page=products'];
} else {
    $matchedGal = [];
    foreach ($d['gallery'] as $g) {
        $gh = mb_strtolower($g['name'] . ' ' . $g['description'], 'UTF-8');
        foreach ($keywords as $kw) {
            if (str_contains($gh, $kw)) {
                $matchedGal[] = "- **{$g['name']}:** {$g['description']}";
                break;
            }
        }
    }
    if ($matchedGal) {
        $answer = "**Matching Sector Applications**\n\n"
            . implode("\n", array_slice($matchedGal, 0, 4))
            . "\n\nShare your required dimensions and GSM grade and I can recommend the right material.";
        $links[] = ['label' => 'View Applications Gallery →', 'url' => '?page=gallery'];
    } else {
        $names = array_map(fn($p) => $p['name'], array_slice($products, 0, 5));
        $answer = "**How Can I Assist You?**\n\n"
            . "I can provide structured details on:\n"
            . "- **Products:** " . implode(', ', $names) . "\n"
            . "- **Specifications:** 70–450 GSM grades, PP/HDPE/LDPE materials & colors\n"
            . "- **Quotes & Contact:** Bulk pricing, custom sizing & Ahmedabad office details (**{$s['phone']}**)\n\n"
            . "Try typing a product name or clicking a quick chip below.";
        $links[] = ['label' => 'Browse Products →', 'url' => '?page=products'];
    }
}

// Optional live LLM enhancement (supports Google Gemini API or OpenAI-compatible Chat Completions)
$aiKey = trim((string)(config('ai_key') ?: getenv('GEMINI_API_KEY') ?: getenv('OPENAI_API_KEY') ?: ''));
if ($aiKey !== '' && function_exists('curl_init')) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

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

    $sysPrompt = "You are SMART Sales Assistant for SMART Tarpaulin (Mamta Tarpaulin, Bakrol, Ahmedabad, Gujarat, India).\n"
        . "ROLE & FORMAT:\n"
        . "- Greet warmly and act as a knowledgeable B2B & retail tarpaulin specialist.\n"
        . "- Format product details cleanly using **bold** labels and `- ` bullet points.\n"
        . "- Answer ONLY from the verified JSON facts below; never invent prices, GSM grades, or specifications.\n"
        . "- Reply in the user's language (English, Hindi, or Hinglish) concisely and end with a helpful next step.\n"
        . "VERIFIED FACTS: " . json_encode(['products' => $richProducts, 'gallery' => $d['gallery'], 'contact' => $s], JSON_UNESCAPED_UNICODE);

    $aiUrl = trim((string)config('ai_url'));
    $aiModel = trim((string)(config('ai_model') ?: 'gemini-2.5-flash-lite'));
    $isGemini = str_starts_with($aiKey, 'AIza') || ($aiUrl !== '' && str_contains($aiUrl, 'generativelanguage'));

    if ($isGemini) {
        $endpoint = $aiUrl !== '' ? $aiUrl : "https://generativelanguage.googleapis.com/v1beta/models/{$aiModel}:generateContent?key={$aiKey}";
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'systemInstruction' => ['parts' => [['text' => $sysPrompt]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $q]]]],
                'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 450],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $r = json_decode((string)curl_exec($ch), true);
        curl_close($ch);
        $aiText = trim((string)($r['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        if ($aiText !== '') {
            $answer = $aiText;
        }
    } else {
        $endpoint = $aiUrl !== '' ? $aiUrl : 'https://api.openai.com/v1/chat/completions';
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $aiKey],
            CURLOPT_POSTFIELDS => json_encode([
                'model' => $aiModel ?: 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => $sysPrompt],
                    ['role' => 'user', 'content' => $q],
                ],
                'max_tokens' => 450,
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $r = json_decode((string)curl_exec($ch), true);
        curl_close($ch);
        $aiText = trim((string)($r['choices'][0]['message']['content'] ?? ''));
        if ($aiText !== '') {
            $answer = $aiText;
        }
    }
}

echo json_encode([
    'ok' => true,
    'message' => $answer,
    'links' => $links,
    'quote_product' => $quoteProduct,
], JSON_UNESCAPED_UNICODE);
