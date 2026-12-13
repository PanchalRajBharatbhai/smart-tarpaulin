<?php
declare(strict_types=1);

// Pin links in outbound messages to the site owner's HTTPS origin.
function public_site_url(): string
{
    $url = rtrim(trim((string)(config('site_url') ?: getenv('SMART_SITE_URL'))), '/');
    if (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
        || strpbrk($url, '?#@') !== false) return '';
    return $url;
}

function site_base_url(): string
{
    if ($url = public_site_url()) return $url;
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[a-z0-9.-]+(:[0-9]+)?$/iD', $host)) $host = 'localhost';
    $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
    if (str_ends_with($dir, '/api') || str_ends_with($dir, '/admin')) $dir = dirname($dir);
    return "$scheme://$host" . ($dir === '.' ? '' : rtrim($dir, '/'));
}

function seo_faqs(array $s): array
{
    $contact = !empty($s['phone']) ? ' Call ' . $s['phone'] . ' for help.' : '';
    return [
        ['q'=>'How do I choose a tarpaulin for my application?',
         'a'=>'Start with what you need to cover. For cargo, measure the load and allow for tie-downs. For storage, describe the exposure to rain and sunlight. Our team can help you compare PP and HDPE options.'],
        ['q'=>'What does GSM mean for a tarpaulin?',
         'a'=>'GSM means grams per square metre. It measures fabric weight per unit area. Check the material, coating and edge reinforcement alongside GSM when choosing a cover.'],
        ['q'=>'Can I request custom sizes or bulk pricing?',
         'a'=>'Yes. Send the finished length and width, units, quantity, colour, preferred grade and delivery postcode through the quote form.' . $contact],
        ['q'=>'How can I confirm delivery outside Ahmedabad?',
         'a'=>'Share your destination, quantity and required date. Our Ahmedabad sales team will confirm freight and lead time for your order.'],
    ];
}

function seo_meta(string $page, ?array $p, array $allProducts, array $s): array
{
    $base = site_base_url() . '/';
    $pages = [
        'home'=>['Tarpaulin Supplier in Ahmedabad', 'Explore PP and HDPE tarpaulins, truck covers and rain ponchos from Mamta Tarpaulin in Ahmedabad. Request custom sizes and bulk pricing.'],
        'products'=>['Tarpaulins, Fabrics & Rain Ponchos', 'Compare tarpaulin sheets, fabric rolls, cargo covers and rainwear. Check materials, sizes and available grades, then request a quote.'],
        'gallery'=>['Tarpaulin Applications Gallery', 'See how tarpaulins are used to cover trucks, machinery, building materials and crops. Explore examples for your own project.'],
        'about'=>['About Mamta Tarpaulin, Ahmedabad', 'Learn about Mamta Tarpaulin, the Ahmedabad business behind SMART Tarpaulin, supplying protective covers and rainwear since 2010.'],
        'contact'=>['Contact Sales & Request a Quote', 'Contact Mamta Tarpaulin in Ahmedabad for product specifications, custom sizes, bulk orders and delivery enquiries. Find sales hours and directions.'],
        'product'=>[$p['name'] ?? 'Product unavailable', trim((string)($p['description'] ?? ''))],
    ];
    [$title, $description] = $pages[$page];
    $canonical = $base . ($page === 'home' ? '' : '?page=' . $page);
    if ($page === 'product' && !$p) $description = 'This product is unavailable. Browse the current SMART Tarpaulin catalogue.';
    $image = $base . 'assets/images/hero.webp';
    $business = $base . '#business';
    $crumbs = ['Home'=>$base];
    if ($page === 'product' && $p) {
        $canonical .= '&id=' . rawurlencode((string)$p['id']);
        $image = $base . img($p['image']);
        $crumbs['Products'] = $base . '?page=products';
        if ($description === '') $description = "Explore $title from SMART Tarpaulin in Ahmedabad.";
        if (mb_strlen($description) < 105) $description .= ' Ask about sizes, pricing and delivery.';
    }
    $description = mb_strimwidth(preg_replace('/\s+/u', ' ', $description), 0, 160, '…');
    if ($page !== 'home') $crumbs[$title] = $canonical;
    $graph = [
        array_filter([
            '@type'=>'LocalBusiness', '@id'=>$business, 'name'=>'Mamta Tarpaulin',
            'alternateName'=>'SMART Tarpaulin', 'url'=>$base, 'image'=>$base . 'assets/images/hero.webp',
            'logo'=>$base . 'assets/images/opt/logo-landscape.png', 'telephone'=>$s['phone'] ?? '',
            'email'=>$s['email'] ?? '', 'address'=>$s['address'] ?? '',
        ]),
        ['@type'=>'WebSite', '@id'=>$base . '#website', 'url'=>$base, 'name'=>'SMART Tarpaulin',
         'publisher'=>['@id'=>$business], 'inLanguage'=>'en-IN'],
        ['@type'=>match ($page) {
            'products','gallery'=>'CollectionPage', 'about'=>'AboutPage', 'contact'=>'ContactPage', default=>'WebPage',
         }, '@id'=>$canonical . '#page', 'url'=>$canonical, 'name'=>$title, 'description'=>$description,
         'isPartOf'=>['@id'=>$base . '#website'], 'inLanguage'=>'en-IN'],
    ];
    if (count($crumbs) > 1) {
        $items = [];
        foreach ($crumbs as $name=>$url) {
            $items[] = ['@type'=>'ListItem','position'=>count($items)+1,'name'=>$name,'item'=>$url];
        }
        $graph[] = ['@type'=>'BreadcrumbList','itemListElement'=>$items];
    }
    if ($page === 'product' && $p) {
        $product = array_filter([
            '@type'=>'Product','name'=>$title,'description'=>$description,'image'=>$image,
            'url'=>$canonical,'mainEntityOfPage'=>['@id'=>$canonical . '#page'],
            'brand'=>['@type'=>'Brand','name'=>($p['brand'] ?? '') ?: 'SMART Tarpaulin'],
            'category'=>$p['category'] ?? '', 'material'=>$p['material'] ?? '',
        ]);
        // Per-kilogram and negotiated prices are not whole-item prices.
        if (preg_match('/^(?:INR|₹)\s*(\d+(?:\.\d+)?)$|^(\d+(?:\.\d+)?)\s*INR$/i', trim($p['listed_price'] ?? ''), $m)) {
            $product['offers'] = ['@type'=>'Offer','url'=>$canonical,'priceCurrency'=>'INR',
                'price'=>end($m), 'seller'=>['@id'=>$business]];
        }
        $graph[] = $product;
    } elseif ($page === 'products') {
        $items = [];
        foreach ($allProducts as $item) {
            $items[] = ['@type'=>'ListItem','position'=>count($items)+1,'name'=>$item['name'],
                'url'=>$base . '?page=product&id=' . rawurlencode((string)$item['id'])];
        }
        $graph[] = ['@type'=>'ItemList','itemListElement'=>$items];
    }
    $faqs = seo_faqs($s);
    if ($page === 'home') {
        $graph[] = ['@type'=>'FAQPage','mainEntity'=>array_map(fn($faq)=>[
            '@type'=>'Question','name'=>$faq['q'],'acceptedAnswer'=>['@type'=>'Answer','text'=>$faq['a']],
        ], $faqs)];
    }
    return compact('title','description','canonical','faqs') + [
        'og_type'=>($page === 'product' && $p) ? 'product' : 'website',
        'og_image'=>$image, 'schema'=>['@context'=>'https://schema.org','@graph'=>$graph],
    ];
}
