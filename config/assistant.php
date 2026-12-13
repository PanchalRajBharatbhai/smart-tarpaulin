<?php
declare(strict_types=1);

function sales_terms(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/\brain[ -]?coats?\b/u', 'poncho', $text);
    $text = preg_replace('/\bwater[ -]proof\b/u', 'waterproof', $text);
    $aliases = [
        'ponchu'=>'poncho','pancho'=>'poncho','ponchos'=>'poncho','rainwear'=>'poncho','barsati'=>'poncho',
        'lorry'=>'truck','trucks'=>'truck','tempo'=>'truck','cargo'=>'truck','fleet'=>'truck',
        'tirpal'=>'tarpaulin','tarpal'=>'tarpaulin','tarp'=>'tarpaulin','tarps'=>'tarpaulin','tarpaulins'=>'tarpaulin',
        'kimat'=>'price','keemat'=>'price','bhav'=>'price','rate'=>'price','rates'=>'price','prices'=>'price','cost'=>'price',
        'colours'=>'color','colors'=>'color','colour'=>'color','rang'=>'color','shades'=>'color','shade'=>'color',
        'pata'=>'address','timing'=>'hours','timings'=>'hours','kheti'=>'farm','fasal'=>'farm',
        'polypropylene'=>'pp','sheets'=>'sheet','fabrics'=>'fabric','rolls'=>'roll',
        'नमस्ते'=>'hello','कीमत'=>'price','रंग'=>'color','ट्रक'=>'truck','तिरपाल'=>'tarpaulin',
    ];
    $words = preg_split('/[^\p{L}\p{M}\d]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    return implode(' ', array_map(fn($word)=>$aliases[$word] ?? $word, $words));
}

function sales_price(array $product): string
{
    $price = trim((string)($product['listed_price'] ?? ''));
    return $price === '' || preg_match('/quote|request|enquire/i', $price) ? 'Price on request' : $price;
}

function sales_reply(string $question, array $products, array $settings, string $previous = ''): array
{
    $query = sales_terms($question);
    $words = array_unique(explode(' ', $query));
    $has = fn(string $terms) => (bool)array_intersect($words, explode(' ', $terms));
    $catalogue = ['label'=>'Browse products','url'=>'?page=products'];
    $contact = ['label'=>'Contact sales','url'=>'?page=contact'];
    $quote = ['label'=>'Request a quote','url'=>'#quote'];
    $detail = fn($p) => ['label'=>$p['name'],'url'=>'?page=product&id=' . rawurlencode((string)$p['id'])];
    $reply = fn($text, $links = [], $p = null) => [
        'ok'=>true, 'message'=>$text, 'links'=>$links,
        'quote_product'=>$p ? ['id'=>$p['id'],'name'=>$p['name']] : null,
    ];
    $greeting = $has('hello hi hey namaste namaskar hola') || preg_match('/^good (morning|afternoon|evening)/', $query);
    $price = $has('price pricing charges kitna kitne') || str_contains($query, 'how much');
    $grade = $has('gsm weight thickness grades grade') || preg_match('/\d+gsm/', $query);
    $color = $has('color blue green yellow orange red white black');
    $size = $has('size sizes dimensions custom pack packs quantity');
    $bulk = $has('wholesale dealer bulk order buy quote quotation moq minimum b2b sample');
    $delivery = $has('shipping delivery deliver dispatch export courier freight');
    $stock = $has('stock availability available');
    if ($has('contact call phone number email address location map hours open office visit whatsapp gst gstin')) {
        $info = array_filter([$settings['phone'] ?? '', $settings['email'] ?? '', $settings['hours'] ?? '', $settings['address'] ?? '']);
        if ($has('gst gstin')) $info[] = 'GSTIN 24AERPB5724M1Z9';
        return $reply("**Mamta Tarpaulin · Ahmedabad**\n" . implode("\n", $info), [$contact]);
    }
    if ($has('thanks shukriya dhanyavaad bye goodbye') || $query === 'thank you') {
        return $reply("You're welcome! If you need a quote later, have your size, quantity and delivery city ready.", [$quote]);
    }
    if (!$products) return $reply('Please contact our team for the latest product list and availability.', [$contact]);
    $list = function ($items) use ($reply, $catalogue, $quote) {
        $lines = array_map(fn($p)=>'• ' . $p['name'] . ' — ' . sales_price($p), array_slice($items, 0, 12));
        return $reply("**Products and listed prices**\n" . implode("\n", $lines) . "\n\nFor a firm quote, share your size, quantity and delivery city.", [$catalogue, $quote]);
    };
    if ($has('catalog catalogue list') || ($has('all') && $has('products product price'))) return $list($products);

    // Exact names outrank partial matches. Generic words alone cannot select an item.
    $ranked = [];
    $prior = null;
    foreach ($products as $p) {
        if ((string)$p['id'] === $previous) $prior = $p;
        $name = sales_terms($p['name']);
        $tokens = array_unique(explode(' ', $name));
        $common = array_intersect($tokens, $words);
        $specific = array_diff($common, ['smart','tarpaulin','cover','sheet','product']);
        $score = count($specific) * 5 + count($common);
        if ($name !== '' && str_contains(" $query ", " $name ")) $score += 50;
        if ($has('pp') && strtolower((string)($p['material'] ?? '')) === 'pp') $score += 4;
        if ($has('farm crops crop agriculture pond lining grain') && in_array('hdpe', $tokens, true)) $score += 8;
        if ($has('rain monsoon jacket') && in_array('poncho', $tokens, true)) $score += 8;
        if ($has('waterproof') && $has('tarpaulin sheet') && in_array('tarpaulin', $tokens, true)) $score += 3;
        if ($has('roll') && in_array('fabric', $tokens, true)) $score += 4;
        if (in_array('truck', $words, true) && in_array('truck', $tokens, true)) $score += 12;
        if ($score >= 4) $ranked[] = ['score'=>$score, 'product'=>$p];
    }
    usort($ranked, fn($a,$b)=>$b['score'] <=> $a['score']);
    $product = $ranked[0]['product'] ?? null;
    if (count($ranked) >= 2 && ($has('vs versus compare difference') || $ranked[0]['score'] === $ranked[1]['score'])) {
        $pair = array_column(array_slice($ranked, 0, 2), 'product');
        $lines = array_map(fn($p)=>'**' . $p['name'] . "**\n" . ($p['description'] ?? '') . ' ' . sales_price($p), $pair);
        return $reply(implode("\n\n", $lines) . "\n\nWhich one would you like to discuss?", array_map($detail, $pair));
    }
    if (!$product && ($price || $grade || $color || $size || $stock || $delivery || $bulk || $has('it material details'))) {
        $product = $prior;
    }
    if ($product) {
        $p = $product;
        $lines = ['**' . $p['name'] . '**'];
        if (!empty($p['description']) && (!$previous || !$prior || $p['id'] !== $prior['id'] || $has('details about'))) $lines[] = $p['description'];
        if ($price || (!$grade && !$color && !$size)) $lines[] = sales_price($p);
        if (!$price && !empty($p['material'])) $lines[] = 'Material — ' . $p['material'];
        if ($stock && !empty($p['availability']) && strtolower($p['availability']) !== 'confirm') {
            $lines[] = 'Catalogue status — ' . $p['availability'];
        }
        if (($grade || $size || (!$price && !$color)) && (!empty($p['gsm_options']) || !empty($p['gsm']))) {
            $options = parse_gsm_options($p['gsm_options'] ?? '', $p['gsm'] ?? '', $p['category'] ?? '');
            $lines[] = ($p['category'] === 'Rainwear' ? 'Pack options' : 'Grade options') . ' — ' . implode(', ', $options);
        }
        if ($grade && empty($p['gsm_options']) && empty($p['gsm'])) {
            $lines[] = 'The grade is not listed. Include your preferred GSM in the quote request.';
        }
        if ($color && empty($p['colors'])) {
            $lines[] = 'Colour options need confirmation. Which colour and quantity do you need?';
        } elseif ($color) {
            $colors = parse_product_colors($p['colors'] ?? '', $p['category'] ?? '');
            $lines[] = 'Colour options — ' . implode(', ', array_column($colors, 'name')) . '. Please confirm current stock.';
        }
        if ($has('pond lining')) $lines[] = 'Confirm suitability for continuous water contact with sales before ordering a liner.';
        if ($has('moq minimum')) $lines[] = 'Minimum order quantity depends on your specifications. Ask sales to confirm it.';
        if ($stock || $delivery) $lines[] = 'Sales can confirm stock, freight and lead time for your postcode and required date.';
        if ($size || $bulk || $price) $lines[] = $p['category'] === 'Rainwear'
            ? 'How many ponchos do you need, and where should we deliver them?'
            : 'For a quote, share the length, width, units, quantity and delivery city.';
        return $reply(implode("\n", $lines), [$detail($p)], $p);
    }
    if ($greeting && !$price && !$bulk && !$grade) {
        return $reply("**Welcome to SMART Tarpaulin!**\nWhat would you like to protect — cargo, crops, stored goods or yourself from rain?", [$catalogue, $contact]);
    }
    if ($grade || $color) {
        $lines = [];
        if ($grade) $lines[] = 'GSM means grams per square metre. It measures fabric weight. Tell me the application and grade you need.';
        if ($color) $lines[] = 'Colours vary by product. Which sheet, fabric or rain poncho are you looking for?';
        foreach ($products as $item) {
            $specs = [];
            if ($grade && !empty($item['gsm_options']) && ($item['category'] ?? '') !== 'Rainwear') {
                $specs[] = implode(', ', parse_gsm_options($item['gsm_options']));
            }
            if ($color && !empty($item['colors'])) $specs[] = implode(', ', array_column(parse_product_colors($item['colors']), 'name'));
            if ($specs) $lines[] = '**' . $item['name'] . '** — ' . implode(' · ', $specs);
            if (count($lines) >= 5) break;
        }
        return $reply(implode("\n", $lines), [$catalogue, $quote]);
    }
    if ($delivery || $size || $bulk) {
        return $reply('For a custom or bulk order, send the product name, dimensions with units, quantity and delivery postcode. Sales will confirm minimum order, freight, lead time and final pricing.', [$quote,$contact]);
    }
    if ($price || $has('product products tarpaulin range')) return $list($products);
    return $reply('I can help with tarpaulins, fabric rolls and rain ponchos. Try “truck cover”, “HDPE price” or “rain poncho colours”. For anything else, please contact our team.', [$catalogue,$contact]);
}
