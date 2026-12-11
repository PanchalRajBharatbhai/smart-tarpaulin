<?php
/**
 * Shared SEO, Regional Asia GEO & Generative Engine Optimization (GEO) helpers.
 */

function site_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (str_ends_with($scriptDir, '/admin') || str_ends_with($scriptDir, '/api')) {
        $scriptDir = dirname($scriptDir);
    }
    $scriptDir = $scriptDir === '/' || $scriptDir === '.' ? '' : $scriptDir;
    return $scheme . '://' . $host . $scriptDir;
}

function seo_faqs(array $s): array
{
    $phone = $s['phone'] ?: '+91 8306419365';
    return [
        [
            'q' => 'What GSM grades and types of tarpaulin does SMART Tarpaulin manufacture?',
            'a' => 'Mamta Tarpaulin (SMART Tarpaulin) manufactures and supplies Waterproof PP Plastic Tarpaulin, HDPE Woven Tarpaulin, Laminated Truck Tarpaulin Fabric, Plastic Tarpaulin, and SMART Rain Ponchos across 70 GSM to 450 GSM grades (popular grades: 90, 120, 200, 250, 300, and 450 GSM) in multiple colors and custom sheet sizes.',
        ],
        [
            'q' => 'Do you supply bulk tarpaulins across India and Asia?',
            'a' => 'Yes. From our industrial dispatch hub at Bakrol, Ahmedabad (Gujarat, India), we fulfill wholesale, dealer, transport, agricultural, and industrial orders across India as well as buyers in South Asia, the Middle East, and Southeast Asia including UAE, Saudi Arabia, Bangladesh, Sri Lanka, Nepal, Bhutan, Vietnam, Indonesia, Thailand, Malaysia, and Singapore.',
        ],
        [
            'q' => 'What are the main applications for SMART HDPE and PP tarpaulins?',
            'a' => 'SMART tarpaulins are used for truck and railway freight covers, farm crop & grain protection, silage pits, agricultural pond lining, construction scaffolding shelters, outdoor warehouse stock covers, poultry shed curtains, machinery covers, and monsoon rainwear.',
        ],
        [
            'q' => 'Are SMART Rain Ponchos available for retail and bulk corporate or monsoon orders?',
            'a' => 'Yes. SMART Rain Ponchos (100% waterproof lightweight LDPE with compact travel pouch) are supplied in Single Retail Pouches, Bulk Packs (25 pcs), Wholesale Cartons (100+ pcs), and Custom Branding options in Royal Blue, Sun Yellow, Safety Orange, and Crimson Red.',
        ],
        [
            'q' => 'How can I request custom dimensions or a wholesale export quote?',
            'a' => "Call or WhatsApp our Ahmedabad sales desk at {$phone} or use the Request Quotation form with your required product, GSM grade, color, dimensions, and delivery destination.",
        ],
    ];
}

function seo_meta(string $page, ?array $p, array $allProducts, array $s, array $approvedReviews): array
{
    $base = site_base_url();
    $geoAreas = [
        'India', 'Asia', 'South Asia', 'Middle East', 'Southeast Asia',
        'Gujarat', 'Maharashtra', 'Delhi NCR', 'Rajasthan', 'Punjab', 'Tamil Nadu', 'Karnataka',
        'United Arab Emirates', 'Saudi Arabia', 'Oman', 'Qatar',
        'Bangladesh', 'Sri Lanka', 'Nepal', 'Bhutan',
        'Vietnam', 'Indonesia', 'Thailand', 'Malaysia', 'Singapore',
    ];

    $baseKeywords = [
        'SMART Tarpaulin',
        'Mamta Tarpaulin Ahmedabad',
        'HDPE tarpaulin manufacturer India',
        'waterproof plastic tarpaulin Asia',
        'PP tarpaulin fabric exporter',
        'heavy duty truck tarpaulin cover',
        'agricultural crop cover tirpal',
        'farm pond lining tarpaulin sheet',
        'construction monsoon tarpaulin 70 to 450 GSM',
        'waterproof rain poncho wholesale Asia',
        'bulk tarpaulin supplier UAE Bangladesh Nepal Sri Lanka Southeast Asia',
        'silage cover HDPE sheet',
        'industrial storage tarpaulin',
    ];

    $faqs = seo_faqs($s);
    $ogType = 'website';
    $ogImage = $base . '/' . img('hero.webp');
    $canonical = $base . '/' . ($page === 'home' ? '' : '?page=' . rawurlencode($page));
    $crumbs = [['name' => 'Home', 'url' => $base . '/']];

    if ($page === 'product' && $p) {
        $ogType = 'product';
        $canonical = $base . '/?page=product&id=' . rawurlencode((string)$p['id']);
        $ogImage = $base . '/' . img($p['image']);
        $colors = array_column(parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? '')), 'name');
        $gsmOpts = parse_gsm_options($p['gsm_options'] ?? '', (string)($p['gsm'] ?? ''), (string)($p['category'] ?? ''));
        $title = $p['name'] . ' Manufacturer & Supplier India & Asia';
        $description = trim(($p['description'] ?? '') . ' Available in ' . implode(', ', array_slice($gsmOpts, 0, 4))
            . ' and ' . implode(', ', array_slice($colors, 0, 4)) . '. Bulk supply from Mamta Tarpaulin, Ahmedabad across India & Asia.');
        if (mb_strlen($description, 'UTF-8') > 165) {
            $description = mb_substr($description, 0, 162, 'UTF-8') . '...';
        }
        $keywords = implode(', ', array_unique(array_merge([
            $p['name'],
            $p['name'] . ' supplier India',
            $p['name'] . ' exporter Asia',
            $p['category'] . ' tarpaulin',
            $p['material'] ?? 'PP HDPE tarpaulin',
        ], $gsmOpts, $colors, $baseKeywords)));
        $crumbs[] = ['name' => 'Products', 'url' => $base . '/?page=products'];
        $crumbs[] = ['name' => $p['name'], 'url' => $canonical];
    } elseif ($page === 'products') {
        $title = 'Tarpaulin & Rain Poncho Catalogue | 70–450 GSM HDPE & PP Sheets';
        $description = 'Browse waterproof PP & HDPE tarpaulins, truck covers, pond liners & SMART Rain Ponchos (70–450 GSM). Bulk wholesale & custom sizing from India across Asia.';
        $keywords = implode(', ', array_unique(array_merge(
            array_map(fn($item) => $item['name'], $allProducts),
            $baseKeywords
        )));
        $crumbs[] = ['name' => 'Products', 'url' => $canonical];
    } elseif ($page === 'gallery') {
        $title = 'Industrial, Agriculture & Monsoon Tarpaulin Applications Gallery';
        $description = 'See how SMART HDPE & PP tarpaulins and Rain Ponchos protect highway trucks, farm crops, pond liners, construction sites and monsoon teams across Asia.';
        $keywords = 'tarpaulin applications Asia, truck cover tarpaulin photos, farm pond liner HDPE, construction shelter sheet, SMART Rain Poncho monsoon, ' . implode(', ', $baseKeywords);
        $crumbs[] = ['name' => 'Applications Gallery', 'url' => $canonical];
    } elseif ($page === 'about') {
        $title = 'About Mamta Tarpaulin | Tarpaulin Manufacturer in Ahmedabad Since 2010';
        $description = 'Mamta Tarpaulin (SMART Tarpaulin, EST. 2010) in Bakrol, Ahmedabad supplies 70–450 GSM waterproof PP/HDPE tarpaulins & rain ponchos across India and Asia.';
        $keywords = 'Mamta Tarpaulin Ahmedabad, Badra Ram Prajapat tarpaulin, GSTIN 24AERPB5724M1Z9, Bakrol industrial tarpaulin factory, ' . implode(', ', $baseKeywords);
        $crumbs[] = ['name' => 'About Us', 'url' => $canonical];
    } elseif ($page === 'contact') {
        $title = 'Contact Mamta Tarpaulin Ahmedabad | Bulk & Export Quote Across Asia';
        $description = 'Request bulk quotes for HDPE tarpaulins, PP rolls & SMART Rain Ponchos. Call ' . ($s['phone'] ?: '+91 8306419365') . ' or visit Bakrol Industrial Hub, Ahmedabad, India.';
        $keywords = 'tarpaulin dealer Ahmedabad contact, wholesale tarpaulin quote India Asia, Bakrol tarpaulin supplier phone, ' . implode(', ', $baseKeywords);
        $crumbs[] = ['name' => 'Contact Us', 'url' => $canonical];
    } else {
        $title = 'HDPE & Waterproof PP Tarpaulin, Rain Poncho Manufacturer India & Asia';
        $description = 'SMART Tarpaulin by Mamta Tarpaulin (Ahmedabad, India): Manufacturer of 70–450 GSM waterproof HDPE & PP tarpaulins, truck covers, pond liners & rain ponchos serving India & Asia.';
        $keywords = implode(', ', array_unique(array_merge(
            array_map(fn($item) => $item['name'], $allProducts),
            $baseKeywords
        )));
    }

    // Schema.org @graph for Google Search Rich Snippets & GEO AI Citation Engines
    $orgId = $base . '/#organization';
    $webId = $base . '/#website';

    $graph = [
        [
            '@type' => ['Organization', 'LocalBusiness'],
            '@id' => $orgId,
            'name' => 'Mamta Tarpaulin (SMART Tarpaulin)',
            'alternateName' => ['SMART Tarpaulin', 'Mamta Tarpaulin Ahmedabad'],
            'url' => $base . '/',
            'logo' => $base . '/assets/images/opt/logo.png',
            'image' => $base . '/assets/images/opt/hero-poster.webp',
            'description' => 'Established in 2010 in Ahmedabad, Gujarat, India. Manufacturer and bulk supplier of 70–450 GSM waterproof PP & HDPE tarpaulins, laminated truck covers, agricultural sheets, pond liners, and SMART Rain Ponchos serving India and clients across Asia.',
            'telephone' => $s['phone'] ?: '+91 8306419365',
            'taxID' => '24AERPB5724M1Z9',
            'foundingDate' => '2010',
            'founder' => ['@type' => 'Person', 'name' => 'Badra Ram Prajapat'],
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => '405–406, Gopalcharan Industrial Hub, Kujad–Bakrol Road, Bakrol',
                'addressLocality' => 'Ahmedabad',
                'addressRegion' => 'Gujarat',
                'postalCode' => '382430',
                'addressCountry' => 'IN',
            ],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => 22.9935039,
                'longitude' => 72.7381745,
            ],
            'areaServed' => array_map(fn($a) => ['@type' => 'Place', 'name' => $a], $geoAreas),
            'openingHours' => 'Mo-Sa 10:00-19:00',
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'telephone' => $s['phone'] ?: '+91 8306419365',
                'contactType' => 'sales',
                'areaServed' => ['IN', 'AE', 'SA', 'BD', 'LK', 'NP', 'VN', 'ID', 'TH', 'MY', 'SG'],
                'availableLanguage' => ['English', 'Hindi', 'Gujarati'],
            ],
        ],
        [
            '@type' => 'WebSite',
            '@id' => $webId,
            'url' => $base . '/',
            'name' => 'SMART Tarpaulin | Mamta Tarpaulin',
            'publisher' => ['@id' => $orgId],
            'inLanguage' => 'en',
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => $base . '/?page=products&q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ],
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(
                fn($c, $idx) => [
                    '@type' => 'ListItem',
                    'position' => $idx + 1,
                    'name' => $c['name'],
                    'item' => $c['url'],
                ],
                $crumbs,
                array_keys($crumbs)
            ),
        ],
    ];

    if ($page === 'product' && $p) {
        $prodSchema = [
            '@type' => 'Product',
            'name' => $p['name'],
            'description' => $p['description'] ?: $title,
            'category' => $p['category'],
            'image' => [$base . '/' . img($p['image'])],
            'brand' => ['@type' => 'Brand', 'name' => !empty($p['brand']) ? $p['brand'] : 'SMART Tarpaulin'],
            'material' => !empty($p['material']) ? $p['material'] : 'PP / HDPE Waterproof Polymer',
            'sku' => 'SMART-' . strtoupper((string)$p['id']),
            'manufacturer' => ['@id' => $orgId],
            'offers' => [
                '@type' => 'Offer',
                'url' => $canonical,
                'priceCurrency' => 'INR',
                'availability' => 'https://schema.org/InStock',
                'seller' => ['@id' => $orgId],
                'areaServed' => 'Asia',
            ],
        ];
        if (preg_match('/(\d+(?:\.\d+)?)\s*INR/i', (string)($p['listed_price'] ?? ''), $m)) {
            $prodSchema['offers']['price'] = $m[1];
        }
        if ($approvedReviews) {
            $avg = round(array_sum(array_map(fn($r) => (int)$r['rating'], $approvedReviews)) / count($approvedReviews), 1);
            $prodSchema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $avg,
                'reviewCount' => count($approvedReviews),
                'bestRating' => '5',
                'worstRating' => '1',
            ];
        }
        $graph[] = $prodSchema;
    }

    if (in_array($page, ['home', 'products'], true)) {
        $graph[] = [
            '@type' => 'ItemList',
            'name' => 'SMART Tarpaulin & Rainwear Product Catalogue',
            'numberOfItems' => count($allProducts),
            'itemListElement' => array_map(
                fn($item, $idx) => [
                    '@type' => 'ListItem',
                    'position' => $idx + 1,
                    'url' => $base . '/?page=product&id=' . rawurlencode((string)$item['id']),
                    'name' => $item['name'],
                ],
                $allProducts,
                array_keys($allProducts)
            ),
        ];
    }

    if (in_array($page, ['home', 'products', 'contact'], true)) {
        $graph[] = [
            '@type' => 'FAQPage',
            'mainEntity' => array_map(
                fn($f) => [
                    '@type' => 'Question',
                    'name' => $f['q'],
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $f['a'],
                    ],
                ],
                $faqs
            ),
        ];
    }

    return [
        'title' => $title,
        'description' => $description,
        'keywords' => $keywords,
        'canonical' => $canonical,
        'og_type' => $ogType,
        'og_image' => $ogImage,
        'base_url' => $base,
        'faqs' => $faqs,
        'schema' => [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ],
    ];
}
