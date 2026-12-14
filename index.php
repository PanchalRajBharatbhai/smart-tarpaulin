<?php
require __DIR__ . '/config/bootstrap.php';
require __DIR__ . '/config/seo.php';
require_once ROOT . '/config/mailer.php';

$page = $_GET['page'] ?? 'home';
if (!in_array($page, ['home', 'about', 'products', 'gallery', 'contact', 'product'], true)) {
    $page = 'home';
}

$d = data();
$s = $d['settings'];
$mapQuery = rawurlencode(trim($s['address']) ?: 'Mamta Tarpaulin, Bakrol, Ahmedabad');
$allProducts = published($d);
$p = product($_GET['id'] ?? '', $d);
if ($page === 'product' && !$p) {
    http_response_code(404);
}
track($page);

$title = $page === 'product' && $p ? $p['name'] : ucfirst($page);
$approvedReviews = array_values(array_filter($d['reviews'], fn($r) => !empty($r['approved'])));
$seo = seo_meta($page, $p, $allProducts, $s);

function enquiry_notice(array $data): void
{
    if (!BrevoMailer::isConfigured($data)) {
        $phone = $data['settings']['phone'] ?? '';
        ?>
        <p class="admin-alert" role="status">Online verification is temporarily unavailable.
            <?php if ($phone): ?><a href="tel:<?= e($phone) ?>">Call <?= e($phone) ?> for a quote</a>.<?php endif; ?>
        </p>
        <?php
    }
}

function enquiry_verification(): void
{
    ?>
    <div class="email-check" hidden>
        <label>Check your email for a six-digit code
            <input class="otp-input" name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" disabled>
        </label>
        <button type="button" class="resend-code">Resend OTP</button>
    </div>
    <button type="submit" class="btn btn-full">Send verification code</button>
    <?php
}

function product_cards(array $items): void
{
    foreach ($items as $item) {
        $badge = !empty($item['material']) ? $item['material'] : $item['category'];
        $price = !empty($item['listed_price']) ? $item['listed_price'] : 'Request Quote';
        $gsm = !empty($item['gsm']) ? $item['gsm'] . (str_contains(strtolower((string)$item['gsm']), 'gsm') ? '' : ' GSM') : 'Custom GSM';
        $isQuote = stripos($price, 'quote') !== false;
        $pColors = parse_product_colors($item['colors'] ?? '', (string)($item['category'] ?? ''));
        $searchBlob = strtolower(implode(' ', [
            $item['name'],
            $item['material'] ?? '',
            $item['category'],
            $item['gsm'] ?? '',
            $item['gsm_options'] ?? '',
            implode(' ', array_column($pColors, 'name')),
            $item['description'] ?? '',
        ]));
        ?>
        <article class="p-card anim"
                 data-name="<?= e($searchBlob) ?>"
                 data-cat="<?= e($item['category']) ?>"
                 data-title="<?= e($item['name']) ?>"
                 data-material="<?= e($item['material'] ?: 'Standard') ?>">
            <div class="p-thumb">
                <span class="p-badge <?= $isQuote ? 'alt' : '' ?>"><?= e($badge) ?></span>
                <a class="p-thumb-link" href="?page=product&id=<?= e($item['id']) ?>" aria-label="View <?= e($item['name']) ?> details">
                    <img loading="lazy" decoding="async" width="640" height="480" src="<?= e(img_opt($item['image'], 'card')) ?>" alt="<?= e($item['name']) ?>">
                </a>
                <div class="p-overlay">
                    <a class="p-overlay-link" href="?page=product&id=<?= e($item['id']) ?>" aria-hidden="true" tabindex="-1"></a>
                    <div class="p-overlay-btns">
                        <a class="btn btn-light" href="?page=product&id=<?= e($item['id']) ?>">View Details</a>
                        <button type="button" class="btn quote" data-product="<?= e($item['name']) ?>" data-product-id="<?= e($item['id']) ?>">Quick Enquire</button>
                    </div>
                </div>
            </div>
            <div class="p-body">
                <div class="p-meta-top">
                    <small><?= e($item['category']) ?></small>
                    <span class="p-gsm"><?= e($gsm) ?></span>
                </div>
                <h3><a href="?page=product&id=<?= e($item['id']) ?>" style="color:inherit"><?= e($item['name']) ?></a></h3>
                <p class="p-sub"><?= e($item['description']) ?></p>
                <div class="p-dots-mini" aria-label="Available colors">
                    <?php foreach (array_slice($pColors, 0, 5) as $pc): ?>
                        <i style="background:<?= e($pc['hex']) ?>" title="<?= e($pc['name']) ?>"></i>
                    <?php endforeach; ?>
                </div>
                <div class="p-price-row">
                    <span class="p-price"><?= e($price) ?></span>
                    <a class="more" href="?page=product&id=<?= e($item['id']) ?>">Details →</a>
                </div>
            </div>
        </article>
        <?php
    }
}

function gallery_cat(string $name): string
{
    $n = strtolower($name);
    if (str_contains($n, 'transport') || str_contains($n, 'rail') || str_contains($n, 'marine')) return 'Transport';
    if (str_contains($n, 'agricult') || str_contains($n, 'poultry') || str_contains($n, 'pond')) return 'Agriculture';
    if (str_contains($n, 'construct') || str_contains($n, 'industrial') || str_contains($n, 'machinery') || str_contains($n, 'timber')) return 'Industrial';
    return 'Outdoor';
}

function brochure_links(array $item): void
{
    if (empty($item['documents'])) return;
    ?>
    <div class="media-downloads">
        <?php foreach ($item['documents'] as $doc): ?>
            <a href="download.php?id=<?= e($doc['id']) ?>" download>↓ <?= e($doc['name']) ?> (PDF)</a>
        <?php endforeach; ?>
    </div>
    <?php
}

function gallery_cards(array $items): void
{
    foreach ($items as $g) {
        $gcat = gallery_cat($g['name']);
        ?>
        <article class="card anim" data-gcat="<?= e($gcat) ?>">
            <a href="<?= e(img($g['image'])) ?>" class="zoom" data-caption="<?= e($g['name']) ?>">
                <img loading="lazy" decoding="async" width="640" height="400" src="<?= e(img_opt($g['image'], 'card')) ?>" alt="<?= e($g['name']) ?>">
            </a>
            <div class="pad">
                <small><?= e($gcat) ?></small>
                <h3><?= e($g['name']) ?></h3>
                <p><?= e($g['description']) ?></p>
                <?php if (count($g['images'] ?? []) > 1): ?>
                    <div class="gallery-extras">
                        <?php foreach (array_slice($g['images'], 1) as $index => $photo): ?>
                            <a class="zoom" href="<?= e(img($photo)) ?>" data-caption="<?= e($g['name']) ?>">
                                <img loading="lazy" src="<?= e(img_opt($photo, 'thumb')) ?>" alt="<?= e($g['name']) ?> photo <?= $index + 2 ?>">
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php brochure_links($g); ?>
            </div>
        </article>
        <?php
    }
}

function product_thumbs(array $item): array
{
    $unique = product_gallery_list($item);
    return array_map(fn($name) => [
        'stage' => img($name),
        'thumb' => img_opt($name, 'thumb'),
    ], $unique);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($seo['title']) ?> | SMART Tarpaulin</title>
    <meta name="description" content="<?= e($seo['description']) ?>">
    <meta name="robots" content="<?= (($page === 'product' && !$p) || isset($_GET['q'])) ? 'noindex' : 'index' ?>, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <meta name="author" content="Mamta Tarpaulin">
    <link rel="canonical" href="<?= e($seo['canonical']) ?>">
    <link rel="alternate" hreflang="en" href="<?= e($seo['canonical']) ?>">
    <link rel="alternate" hreflang="x-default" href="<?= e($seo['canonical']) ?>">
    <link rel="sitemap" type="application/xml" title="Sitemap" href="sitemap.php">
    <link rel="alternate" type="text/plain" title="LLM Knowledge Profile" href="llms.php">
    <meta property="og:type" content="<?= e($seo['og_type']) ?>">
    <meta property="og:site_name" content="SMART Tarpaulin · Mamta Tarpaulin">
    <meta property="og:title" content="<?= e($seo['title']) ?>">
    <meta property="og:description" content="<?= e($seo['description']) ?>">
    <meta property="og:url" content="<?= e($seo['canonical']) ?>">
    <meta property="og:image" content="<?= e($seo['og_image']) ?>">
    <meta property="og:locale" content="en_IN">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($seo['title']) ?>">
    <meta name="twitter:description" content="<?= e($seo['description']) ?>">
    <meta name="twitter:image" content="<?= e($seo['og_image']) ?>">
    <link rel="icon" type="image/webp" href="assets/images/opt/logo.webp">
    <script type="application/ld+json"><?= json_encode($seo['schema'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
    <link rel="preload" as="font" type="font/woff2" href="assets/fonts/manrope-latin.woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset_v('assets/css/site.css')) ?>">
    <script src="<?= e(asset_v('assets/js/otp.js')) ?>"></script>
</head>
<body data-page="<?= e($page) ?>">
<header id="siteHeader">
    <div class="wrap nav">
        <a class="brand-logo" href="index.php">
            <picture>
                <source srcset="assets/images/opt/logo-landscape.webp" type="image/webp">
                <img decoding="async" fetchpriority="high" width="166" height="48" src="assets/images/opt/logo-landscape.png" alt="SMART Tarpaulin">
            </picture>
        </a>
        <nav id="mainNav">
            <?php foreach (['home' => 'Home', 'about' => 'About Us', 'products' => 'Products', 'gallery' => 'Gallery', 'contact' => 'Contact Us'] as $k => $v): ?>
                <a class="<?= ($page === $k || ($page === 'product' && $k === 'products')) ? 'active' : '' ?>" href="?page=<?= $k ?>"><?= $v ?></a>
            <?php endforeach; ?>
        </nav>
        <form class="header-search" id="headerSearchForm" action="index.php" method="get" role="search">
            <input type="hidden" name="page" value="products">
            <div class="search-box">
                <svg class="search-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                <input id="globalSearch" name="q" type="search" maxlength="100" autocomplete="off" placeholder="Search tarpaulin, GSM..." value="<?= e($_GET['q'] ?? '') ?>" aria-label="Search products">
                <div class="search-suggest" id="globalSuggest" hidden></div>
            </div>
        </form>
        <div class="nav-actions">
            <button type="button" id="searchToggleBtn" class="search-toggle-btn" aria-label="Search products" aria-expanded="false">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
            </button>
            <button class="btn quote">Get a quote <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 16 16 4M4 4h12v12"/></svg></button>
            <button id="menu" aria-label="Toggle navigation" aria-expanded="false">☰</button>
        </div>
    </div>
</header>

<?php if ($page === 'home'): ?>
    <section class="hero" id="hero">
        <div class="hero-bg" aria-hidden="true">
            <video id="heroVideo" muted loop playsinline preload="none"
                   poster="assets/images/opt/hero-poster.webp"
                   data-mobile="assets/images/opt/hero-mix-mobile.mp4"
                   data-desktop="assets/images/opt/hero-mix.mp4"></video>
        </div>
        <div class="wrap">
            <div class="hero-copy">
                <span class="hero-eyebrow"><i aria-hidden="true"></i>Tarpaulin specialists since 2010</span>
                <h1>Built to protect.<br>Made to last<span>.</span></h1>
                <p>Heavy-duty tarpaulins for transport, agriculture and industry. Available in custom sizes and bulk quantities.</p>
                <div class="hero-actions">
                    <a class="btn" href="?page=products">Explore products
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 12h17m-7-7 7 7-7 7"/></svg>
                    </a>
                    <button type="button" id="watchFilm" data-dialog="film">
                        <svg width="30" height="30" viewBox="0 0 32 32" fill="none" aria-hidden="true"><circle cx="16" cy="16" r="15" stroke="currentColor"/><path d="M13 10v12l9-6z" fill="currentColor"/></svg>
                        Watch video
                    </button>
                </div>
            </div>
            <button type="button" id="heroToggle" aria-label="Play background video" aria-controls="heroVideo" hidden>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path class="play-icon" d="M7 4v16l13-8z"/>
                    <path class="pause-icon" d="M6 4h4v16H6zm8 0h4v16h-4z"/>
                </svg>
            </button>
        </div>
    </section>
    <dialog id="film" aria-label="Tarpaulins in use">
        <button type="button" class="close" aria-label="Close video">×</button>
        <video controls playsinline preload="none" poster="assets/images/opt/hero-poster.webp"></video>
    </dialog>

    <div class="trust-bar">
        <div class="wrap stats">
            <div class="stat-item anim">
                <div class="stat-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3 7h7l-5.5 4.5L18.5 21 12 16.8 5.5 21l2-7.5L2 9h7z"/></svg>
                </div>
                <div><b>Since 2010</b><span>Based in Ahmedabad</span></div>
            </div>
            <div class="stat-item anim">
                <div class="stat-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </div>
                <div><b>70–450 GSM</b><span>Waterproof range</span></div>
            </div>
            <div class="stat-item anim">
                <div class="stat-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18"/></svg>
                </div>
                <div><b>Custom sizes</b><span>Bulk orders welcome</span></div>
            </div>
            <div class="stat-item anim">
                <div class="stat-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                </div>
                <div><b>Gujarat, India</b><span>Bakrol Industrial Hub</span></div>
            </div>
        </div>
    </div>

    <?php
    $ponchoProd = product('7', $d);
    $ponchoColors = parse_product_colors($ponchoProd['colors'] ?? '', 'Rainwear');
    ?>
    <?php if ($ponchoProd): ?>
    <section class="poncho-banner">
        <div class="poncho-media anim">
            <a class="poncho-media-link" href="?page=product&id=7" aria-label="View <?= e($ponchoProd['name']) ?> details">
                <img loading="lazy" decoding="async" width="1600" height="900" src="<?= e(img($ponchoProd['image'])) ?>" alt="<?= e($ponchoProd['name']) ?>">
            </a>
            <span class="poncho-blur-edge" aria-hidden="true"></span>
        </div>
        <div class="wrap poncho-content">
            <div class="poncho-info anim">
                <small>NEW LAUNCH · RAIN READY, ALL DAY</small>
                <h2><?= e($ponchoProd['name']) ?></h2>
                <p class="poncho-lead"><?= e($ponchoProd['description'] ?? '100% waterproof, lightweight and comfortable hooded rain poncho packed in a compact pouch that is easy to wear and carry.') ?></p>
                <div class="poncho-features">
                    <div class="poncho-feat"><b>100% Waterproof</b><span>Full rain protection with hood</span></div>
                    <div class="poncho-feat"><b>Lightweight &amp; Comfy</b><span>Easy all-day wear without bulk</span></div>
                    <div class="poncho-feat"><b>Durable &amp; Reusable</b><span>Tear-resistant waterproof build</span></div>
                    <div class="poncho-feat"><b>Easy to Wear &amp; Carry</b><span>Compact travel-ready pouch</span></div>
                </div>
                <div class="poncho-colors">
                    <span>Available Shades:</span>
                    <?php foreach ($ponchoColors as $pc): ?>
                        <i style="background:<?= e($pc['hex']) ?>" title="<?= e($pc['name']) ?>"></i>
                    <?php endforeach; ?>
                </div>
                <div class="poncho-actions">
                    <a class="btn" href="?page=product&id=7">View Product Details →</a>
                    <button type="button" class="btn outline quote" data-product="<?= e($ponchoProd['name']) ?>" data-product-id="7">Order / Bulk Quote</button>
                </div>
            </div>
        </div>
    </section>

    <?php endif; ?>

    <section class="wrap">
        <div class="sec-head anim">
            <small>BROWSE THE RANGE</small>
            <h2>Solutions for every sector</h2>
            <p>Select protective tarpaulins, fabrics and rainwear designed for cargo, crops, industry and monsoon protection.</p>
        </div>
        <div class="range-grid">
            <a class="range-card anim" href="?page=products&cat=Transport">
                <div class="range-img"><img loading="lazy" decoding="async" width="640" height="360" src="<?= e(img_opt('truck-cover.webp', 'card')) ?>" alt="Transport tarpaulin covers"></div>
                <h3>Transport &amp; Fleet</h3>
                <p>Weatherproof truck and cargo covers</p>
            </a>
            <a class="range-card anim" href="?page=products&cat=HDPE">
                <div class="range-img"><img loading="lazy" decoding="async" width="640" height="360" src="<?= e(img_opt('farm.webp', 'card')) ?>" alt="Agricultural crop tarpaulins"></div>
                <h3>Agriculture &amp; Ponds</h3>
                <p>Crop covers, hay protection &amp; pond liners</p>
            </a>
            <a class="range-card anim" href="?page=products&cat=Fabric">
                <div class="range-img"><img loading="lazy" decoding="async" width="640" height="360" src="<?= e(img_opt('rolls.webp', 'card')) ?>" alt="Industrial tarpaulin fabric rolls"></div>
                <h3>Industrial &amp; Fabric</h3>
                <p>PP &amp; HDPE rolls, sheets and waterproofing</p>
            </a>
            <a class="range-card anim" href="?page=products&cat=Rainwear">
                <div class="range-img"><img loading="lazy" decoding="async" width="640" height="360" src="<?= e(img_opt('rain-poncho-walk.webp', 'card')) ?>" alt="SMART Rain Poncho waterproof rainwear"></div>
                <h3>Rainwear &amp; Ponchos</h3>
                <p>100% waterproof SMART Rain Ponchos</p>
            </a>
        </div>
    </section>

    <section class="soft">
        <div class="wrap">
            <div class="sec-head anim">
                <small>OUR PRODUCTS</small>
                <h2>Explore our tarpaulin range</h2>
                <p>Hover over any product to view full specifications or request an instant quotation.</p>
            </div>
            <div class="grid"><?php product_cards($allProducts); ?></div>
            <div class="center-cta">
                <a class="btn outline" href="?page=products">Show full catalogue →</a>
            </div>
        </div>
    </section>

    <section class="inspire-sec">
        <div class="wrap inspire-wrap">
            <div class="anim">
                <small>REAL-WORLD APPLICATIONS</small>
                <h2>Protection across industries</h2>
                <p>From highway logistics and grain stacks to farm pond lining and outdoor shelters, explore how protective tarpaulins perform in the field.</p>
                <a class="btn" href="?page=gallery">Explore gallery →</a>
                <div class="inspire-ctrl">
                    <button type="button" class="circle-btn" id="inspPrev" aria-label="Previous application">‹</button>
                    <button type="button" class="circle-btn" id="inspNext" aria-label="Next application">›</button>
                </div>
            </div>
            <div class="inspire-slider anim">
                <div class="inspire-track" id="inspTrack">
                    <?php foreach ($d['gallery'] as $idx => $g): ?>
                        <a class="inspire-slide zoom" href="<?= e(img($g['image'])) ?>">
                            <img loading="lazy" decoding="async" width="640" height="480" src="<?= e(img_opt($g['image'], 'card')) ?>" alt="<?= e($g['name']) ?>">
                            <div class="inspire-cap">
                                <small><?= str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT) ?> — Application</small>
                                <b><?= e($g['name']) ?></b>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="wrap">
        <div class="sec-head anim">
            <small>#SMARTTARPAULIN</small>
            <h2>Protection in action</h2>
            <p>Click any illustration below to inspect in full detail.</p>
        </div>
        <div class="mosaic-grid">
            <?php
            $mosaic = array_slice($d['gallery'], 6, 8);
            foreach ($mosaic as $mi => $g):
                $cls = 'm-' . ($mi + 1);
            ?>
                <a class="mosaic-item zoom anim <?= $cls ?>" href="<?= e(img($g['image'])) ?>">
                    <img loading="lazy" decoding="async" width="640" height="480" src="<?= e(img_opt($g['image'], 'card')) ?>" alt="<?= e($g['name']) ?>">
                    <span><?= e($g['name']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="feature-split">
        <div class="wrap split">
            <img class="anim" loading="lazy" decoding="async" width="960" height="540" src="<?= e(img_opt('detail.webp', 'split')) ?>" alt="Close-up of reinforced corner grommet and waterproof weave">
            <div class="anim">
                <small>MATERIAL &amp; FINISH</small>
                <h2>Built for demanding weather &amp; daily handling.</h2>
                <p>Every covering requirement has its own load, UV and moisture profile. Explore the practical build details across our PP and HDPE tarpaulin options.</p>
                <div class="spec-points">
                    <div class="spec-point"><b>Waterproof Weave</b><span>Laminated PP &amp; HDPE surface protection</span></div>
                    <div class="spec-point"><b>Reinforced Corners</b><span>Grommeted &amp; hemmed fastening edges</span></div>
                    <div class="spec-point"><b>70–450 GSM Range</b><span>Light covers to heavy-duty transit grades</span></div>
                    <div class="spec-point"><b>Custom Sizing</b><span>Tailored dimensions on bulk B2B orders</span></div>
                </div>
                <a class="btn" href="?page=products">Compare products →</a>
            </div>
        </div>
    </section>

    <section class="wrap">
        <div class="sec-head anim">
            <small>SIMPLE B2B PROCESS</small>
            <h2>How ordering works</h2>
            <p>Confirm the right tarpaulin grade and specification directly with our Ahmedabad team.</p>
        </div>
        <div class="steps-grid">
            <article class="step-card anim">
                <div class="step-num">01</div>
                <h3>Select Material &amp; GSM</h3>
                <p>Browse PP, HDPE, waterproof fabric or truck cover options and pick your preferred GSM range.</p>
            </article>
            <article class="step-card anim">
                <div class="step-num">02</div>
                <h3>Request a Quotation</h3>
                <p>Send your required dimensions, color and quantity through any quick enquiry button or product page.</p>
            </article>
            <article class="step-card anim">
                <div class="step-num">03</div>
                <h3>Confirm Stock &amp; Dispatch</h3>
                <p>Our sales desk verifies current stock, pricing and fastening details before dispatch.</p>
            </article>
        </div>
    </section>

    <section class="soft">
        <div class="wrap split">
            <img class="anim" loading="lazy" decoding="async" width="960" height="540" src="<?= e(img_opt('rolls.webp', 'split')) ?>" alt="Illustrative tarpaulin rolls and folded waterproof sheets">
            <div class="anim">
                <small>ABOUT MAMTA TARPAULIN</small>
                <h2>Practical materials.<br>Purposeful protection.</h2>
                <p>Based in Ahmedabad, Gujarat, Mamta Tarpaulin supplies protective fabric solutions for commercial, agricultural and industrial requirements. Reach out to confirm GSM, dimensions and availability for your order.</p>
                <a class="btn" href="?page=about">About our company →</a>
            </div>
        </div>
    </section>

    <section class="wrap" id="reviewsSection">
        <div class="sec-head anim">
            <small>CUSTOMER FEEDBACK</small>
            <h2>Customer reviews</h2>
        </div>
        <?php if (!$approvedReviews): ?>
            <div class="review-empty anim">
                <div class="stars">★★★★★</div>
                <h3>Share your experience with SMART Tarpaulin</h3>
                <p style="color:var(--muted);margin-bottom:20px">No published customer reviews yet. Submitted feedback is reviewed before publishing.</p>
                <button class="btn" data-dialog="review">Write the first review</button>
            </div>
        <?php else: ?>
            <div class="grid">
                <?php foreach ($approvedReviews as $r): $stars = max(1, min(5, (int)$r['rating'])); ?>
                    <article class="pad card anim rev-card">
                        <div class="rev-stars" aria-label="<?= $stars ?> out of 5 stars"><?= str_repeat('★', $stars) ?><span class="dim"><?= str_repeat('★', 5 - $stars) ?></span></div>
                        <b class="rev-author"><?= e($r['name']) ?></b>
                        <?php if (!empty($r['company']) || !empty($r['product'])): ?>
                            <small class="rev-meta"><?= e(implode(' · ', array_filter([$r['company'] ?? '', $r['product'] ?? '']))) ?></small>
                        <?php endif; ?>
                        <p><?= e($r['message']) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="center-cta">
                <button class="btn outline" data-dialog="review">Write a review</button>
            </div>
        <?php endif; ?>
    </section>

    <section class="soft asia-seo-sec" id="asia-supply">
        <div class="wrap seo-asia-grid">
            <div class="anim">
                <small>AHMEDABAD · GUJARAT</small>
                <h2>Choosing the right tarpaulin</h2>
                <p>Covering a truck, protecting a harvest or ordering fabric by the roll? Compare materials and grades in our <a class="more" href="?page=products">product catalogue</a>.</p>
                <p>For a bulk order, tell our <a class="more" href="?page=contact">Ahmedabad sales team</a> the finished size, quantity and destination. We’ll help you confirm the specifications before quoting.</p>
            </div>
            <div class="faq-list anim">
                <?php foreach ($seo['faqs'] as $idx => $faq): ?>
                    <details class="faq-item" <?= $idx === 0 ? 'open' : '' ?>>
                        <summary><?= e($faq['q']) ?></summary>
                        <p><?= e($faq['a']) ?></p>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

<?php elseif ($page === 'about'): ?>
    <div class="banner">
        <div class="wrap">
            <small>OUR COMPANY</small>
            <h1>About Mamta Tarpaulin</h1>
            <div class="crumbs"><a href="index.php">Home</a> › <span>About Us</span></div>
        </div>
    </div>
    <section class="wrap">
        <div class="split">
            <img class="anim" loading="lazy" decoding="async" width="960" height="540" src="<?= e(img_opt('hero.webp', 'split')) ?>" alt="Illustrative tarpaulin sheets and rolls in warehouse">
            <div class="anim">
                <small>ESTABLISHED 2010</small>
                <h2>Built around your requirements.</h2>
                <p>Based in Ahmedabad, Gujarat, Mamta Tarpaulin provides tarpaulin and plastic fabric solutions for transport, agriculture, industrial storage and commercial covering applications.</p>
                <p>Our goal is to help buyers match the right material, GSM grade and dimensions to real operating conditions.</p>
                <button class="btn quote">Talk to our team →</button>
            </div>
        </div>
        <div class="cred-grid">
            <div class="cred-card anim"><small>Established</small><b>2010</b></div>
            <div class="cred-card anim"><small>GSTIN</small><b>24AERPB5724M1Z9</b></div>
            <div class="cred-card anim"><small>Contact Person</small><b>Badra Ram Prajapat</b></div>
            <div class="cred-card anim"><small>Location</small><b>Bakrol, Ahmedabad</b></div>
        </div>
    </section>
    <section class="soft">
        <div class="wrap split">
            <div class="anim">
                <small>QUALITY &amp; RANGE</small>
                <h2>From 70 GSM covers to heavy-duty liners.</h2>
                <p>Whether you need lightweight protective sheets, multi-color PP fabric rolls, reinforced truck tarpaulins or farm pond lining solutions, confirm availability and current rates directly with our team.</p>
                <a class="btn outline" href="?page=products">Browse product catalogue →</a>
            </div>
            <img class="anim" loading="lazy" decoding="async" width="960" height="720" src="<?= e(img_opt('pond-lining.webp', 'split')) ?>" alt="Illustrative farm pond lining application">
        </div>
    </section>

<?php elseif ($page === 'products'): ?>
    <div class="banner">
        <div class="wrap">
            <small>PRODUCT CATALOGUE</small>
            <h1>Our Products</h1>
            <div class="crumbs"><a href="index.php">Home</a> › <span>Products</span></div>
        </div>
    </div>
    <section class="wrap">
        <?php
        $cats = array_values(array_unique(array_map(fn($x) => $x['category'], $allProducts)));
        $activeCat = $_GET['cat'] ?? 'All';
        ?>
        <div class="shop-bar">
            <div class="cat-pills" id="catPills">
                <button type="button" class="pill <?= $activeCat === 'All' ? 'active' : '' ?>" data-cat="All">All</button>
                <?php foreach ($cats as $cat): ?>
                    <button type="button" class="pill <?= $activeCat === $cat ? 'active' : '' ?>" data-cat="<?= e($cat) ?>"><?= e($cat) ?></button>
                <?php endforeach; ?>
            </div>
            <div class="shop-controls">
                <div class="search-box shop-search-box">
                    <svg class="search-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                    <input id="filter" type="search" maxlength="100" autocomplete="off" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search GSM, color, name...">
                    <div class="search-suggest" id="shopSuggest" hidden></div>
                </div>
                <select id="sortSelect" aria-label="Sort products">
                    <option value="default">Sort: Featured</option>
                    <option value="az">Name: A to Z</option>
                    <option value="za">Name: Z to A</option>
                </select>
                <span class="count-label" id="prodCount" role="status"><?= count($allProducts) ?> of <?= count($allProducts) ?> products</span>
            </div>
        </div>

        <div id="emptyCatalogue" class="card pad" hidden>
            <h3>No products found</h3>
            <p>Try a different search or ask us about a custom size.</p>
            <a href="?page=products" class="btn outline">Clear filters</a>
            <button class="btn quote" type="button">Get a quote</button>
        </div>
        <div class="grid" id="catalogue"><?php product_cards($allProducts); ?></div>
    </section>

    <div class="trust-bar">
        <div class="wrap stats">
            <div class="stat-item"><div><b>High Durability</b><span>PP &amp; HDPE weaves</span></div></div>
            <div class="stat-item"><div><b>70–450 GSM</b><span>Light to heavy grades</span></div></div>
            <div class="stat-item"><div><b>Custom Sizing</b><span>Tailored to bulk orders</span></div></div>
            <div class="stat-item"><div><b>Direct Support</b><span>Ahmedabad sales desk</span></div></div>
        </div>
    </div>

<?php elseif ($page === 'product'): ?>
    <?php if (!$p): ?>
        <section class="wrap">
            <h1>Product not found</h1>
            <p><a class="btn" href="?page=products">Return to catalogue →</a></p>
        </section>
    <?php else:
        $thumbs = product_thumbs($p);
        $related = array_values(array_filter($allProducts, fn($x) => $x['id'] !== $p['id']));
        $related = array_slice($related, 0, 3);
        $isRainwear = ($p['category'] ?? '') === 'Rainwear';
        $gsmOptions = parse_gsm_options($p['gsm_options'] ?? '', (string)($p['gsm'] ?? ''), (string)($p['category'] ?? ''));
        $productColors = parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? ''));
        ?>
        <div class="crumb-strip">
            <div class="wrap">
                <div class="crumbs">
                    <a href="index.php">Home</a> ›
                    <a href="?page=products">Products</a> ›
                    <strong><?= e($p['name']) ?></strong>
                </div>
            </div>
        </div>

        <section class="wrap">
            <div class="pd-wrap">
                <div class="pd-gallery anim">
                    <div class="pd-thumbs" id="pdThumbs">
                        <?php foreach ($thumbs as $ti => $th): ?>
                            <button type="button" class="pd-thumb <?= $ti === 0 ? 'active' : '' ?>" data-src="<?= e($th['stage']) ?>" aria-label="Preview image <?= $ti + 1 ?>">
                                <img loading="lazy" decoding="async" width="180" height="180" src="<?= e($th['thumb']) ?>" alt="<?= e($p['name']) ?> thumbnail <?= $ti + 1 ?>">
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="pd-stage <?= $isRainwear ? 'pd-stage-contain' : '' ?>" id="pdStage">
                        <img id="pdMainImg" decoding="async" fetchpriority="high" width="800" height="600" src="<?= e($thumbs[0]['stage']) ?>" alt="<?= e($p['name']) ?>">
                        <span class="pd-stage-hint">Click to zoom</span>
                    </div>
                </div>

                <div class="pd-info anim">
                    <small><?= e($p['category']) ?></small>
                    <h1><?= e($p['name']) ?></h1>
                    <div class="pd-price"><?= e(!empty($p['listed_price']) ? $p['listed_price'] : 'Request current quotation') ?></div>
                    <div class="pd-rating">
                        <span class="stars">★★★★★</span>
                        <span><?= count($approvedReviews) ?> Customer Review(s) · Confirm specifications before ordering</span>
                    </div>
                    <p class="pd-desc"><?= e($p['description']) ?></p>

                    <span class="pd-opt-label"><?= $isRainwear ? 'Order / Pack Selection' : 'Grade / GSM Selection' ?></span>
                    <div class="gsm-pills" id="gsmOpts">
                        <?php foreach ($gsmOptions as $gi => $gOpt): ?>
                            <button type="button" class="gsm-btn <?= $gi === 0 ? 'active' : '' ?>" data-val="<?= e($gOpt) ?>"><?= e($gOpt) ?></button>
                        <?php endforeach; ?>
                    </div>

                    <span class="pd-opt-label">Color Preference: <strong id="selectedColorName" style="color:var(--navy)"><?= e($productColors[0]['name']) ?></strong></span>
                    <div class="swatches" id="colorOpts">
                        <?php foreach ($productColors as $ci => $col): ?>
                            <button type="button" class="swatch <?= $ci === 0 ? 'active' : '' ?>" data-val="<?= e($col['name']) ?>" style="background:<?= e($col['hex']) ?>" aria-label="<?= e($col['name']) ?>" title="<?= e($col['name']) ?>"></button>
                        <?php endforeach; ?>
                    </div>

                    <div class="pd-buy-row">
                        <div class="qty-box">
                            <button type="button" id="qtyMinus" aria-label="Decrease quantity">−</button>
                            <input id="qtyVal" type="number" min="1" max="100000" value="1" aria-label="Quantity">
                            <button type="button" id="qtyPlus" aria-label="Increase quantity">+</button>
                        </div>
                        <button type="button" class="btn" id="pdQuoteBtn" data-product="<?= e($p['name']) ?>" data-product-id="<?= e($p['id']) ?>">Request Quotation →</button>
                        <a class="btn outline" href="tel:<?= e($s['phone']) ?>">Call Team</a>
                    </div>

                    <?php brochure_links($p); ?>
                    <div class="pd-meta">
                        <div><span>Category:</span> <?= e($p['category']) ?></div>
                        <div><span>Material:</span> <?= e($p['material'] ?: 'Confirm on enquiry') ?></div>
                        <div><span>GSM Range:</span> <?= e($p['gsm'] ?: 'On request') ?></div>
                        <div><span>Availability:</span> <?= e(!empty($p['availability']) ? $p['availability'] : 'Confirm with team') ?></div>
                        <div><span>Brand:</span> <?= e(!empty($p['brand']) ? $p['brand'] : 'SMART / Mamta Tarpaulin') ?></div>
                    </div>
                </div>
            </div>
        </section>

        <section class="tabs-sec">
            <div class="wrap">
                <div class="tab-nav">
                    <button type="button" class="tab-btn active" data-tab="desc">Description</button>
                    <button type="button" class="tab-btn" data-tab="spec">Additional Information</button>
                    <button type="button" class="tab-btn" data-tab="rev">Reviews (<?= count($approvedReviews) ?>)</button>
                </div>

                <div class="tab-panel" id="tab-desc">
                    <p><?= e($p['description']) ?> Designed for practical weather and dust protection across commercial, agricultural and logistics applications.</p>
                    <p>Contact our Ahmedabad sales desk with your required dimensions, GSM grade, color and order volume to confirm current stock and pricing. Product images shown are AI-generated illustrations for visual reference.</p>
                </div>

                <div class="tab-panel" id="tab-spec" hidden>
                    <table class="spec-table">
                        <tr><th>Product Name</th><td><?= e($p['name']) ?></td></tr>
                        <tr><th>Category</th><td><?= e($p['category']) ?></td></tr>
                        <tr><th>Material</th><td><?= e($p['material'] ?: 'Confirm on request') ?></td></tr>
                        <tr><th>GSM Grade</th><td><?= e($p['gsm'] ?: 'Custom / On request') ?></td></tr>
                        <tr><th>Available Options</th><td><?= e(implode(', ', $gsmOptions)) ?></td></tr>
                        <tr><th>Available Colors</th><td><?= e(implode(', ', array_column($productColors, 'name'))) ?></td></tr>
                        <tr><th>Listed Pricing</th><td><?= e(!empty($p['listed_price']) ? $p['listed_price'] : 'Request current quotation') ?></td></tr>
                        <tr><th>Availability</th><td><?= e(!empty($p['availability']) ? $p['availability'] : 'Confirm with team') ?></td></tr>
                    </table>
                </div>

                <div class="tab-panel" id="tab-rev" hidden>
                    <?php if (!$approvedReviews): ?>
                        <p style="text-align:center;color:var(--muted)">No published reviews yet.</p>
                    <?php else: ?>
                        <div class="grid">
                            <?php foreach ($approvedReviews as $r): $stars = max(1, min(5, (int)$r['rating'])); ?>
                                <article class="pad card rev-card">
                                    <div class="rev-stars" aria-label="<?= $stars ?> out of 5 stars"><?= str_repeat('★', $stars) ?><span class="dim"><?= str_repeat('★', 5 - $stars) ?></span></div>
                                    <b class="rev-author"><?= e($r['name']) ?></b>
                                    <?php if (!empty($r['company']) || !empty($r['product'])): ?>
                                        <small class="rev-meta"><?= e(implode(' · ', array_filter([$r['company'] ?? '', $r['product'] ?? '']))) ?></small>
                                    <?php endif; ?>
                                    <p><?= e($r['message']) ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="center-cta">
                        <button class="btn outline" data-dialog="review">Write a review</button>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($related): ?>
            <section class="wrap">
                <div class="sec-head anim">
                    <small>EXPLORE MORE</small>
                    <h2>Related Products</h2>
                </div>
                <div class="grid"><?php product_cards($related); ?></div>
                <div class="center-cta">
                    <a class="btn outline" href="?page=products">Show more →</a>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>

<?php elseif ($page === 'gallery'): ?>
    <div class="banner">
        <div class="wrap">
            <small>REAL-WORLD APPLICATIONS</small>
            <h1>Tarpaulin in Action</h1>
            <div class="crumbs"><a href="index.php">Home</a> › <span>Gallery</span></div>
        </div>
    </div>
    <section class="wrap">
        <div class="shop-bar">
            <div class="cat-pills" id="galPills">
                <button type="button" class="pill active" data-gcat="All">All Applications</button>
                <button type="button" class="pill" data-gcat="Transport">Transport</button>
                <button type="button" class="pill" data-gcat="Agriculture">Agriculture</button>
                <button type="button" class="pill" data-gcat="Industrial">Industrial</button>
                <button type="button" class="pill" data-gcat="Outdoor">Outdoor &amp; Shelter</button>
            </div>
            <span class="count-label" id="galCount">Showing <?= count($d['gallery']) ?> applications · Click any image to zoom</span>
        </div>
        <div class="grid" id="galGrid"><?php gallery_cards($d['gallery']); ?></div>
    </section>

<?php else: ?>
    <div class="banner">
        <div class="wrap">
            <small>GET IN TOUCH</small>
            <h1>Contact Us</h1>
            <div class="crumbs"><a href="index.php">Home</a> › <span>Contact</span></div>
        </div>
    </div>
    <section class="wrap split">
        <div class="anim">
            <small>AHMEDABAD OFFICE</small>
            <h2>Let's discuss your requirements.</h2>
            <div class="contact-cards">
                <div class="contact-item"><small>Address</small><?= e($s['address']) ?></div>
                <div class="contact-item"><small>Phone</small><a href="tel:<?= e($s['phone']) ?>"><strong><?= e($s['phone']) ?></strong></a></div>
                <?php if (!empty($s['email'])): ?>
                    <div class="contact-item"><small>Email</small><a href="mailto:<?= e($s['email']) ?>"><strong><?= e($s['email']) ?></strong></a></div>
                <?php endif; ?>
                <div class="contact-item"><small>Business Hours &amp; GSTIN</small><?= e($s['hours']) ?> · GSTIN: 24AERPB5724M1Z9</div>
            </div>
            <a class="btn outline" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?= e($mapQuery) ?>">View on Google Maps →</a>
        </div>
        <div class="card pad anim form-card">
            <small>DIRECT ENQUIRY</small>
            <h2>Request a quotation</h2>
            <p class="form-sub">Fields marked <span class="req-mark">*</span> are required. Our sales desk replies within 1 business day.</p>
            <form class="ajax" action="api/submit.php" method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="type" value="enquiry">
                <?php enquiry_notice($d); ?>
                <input class="hp-field" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
                <div class="form-grid">
                    <div class="field">
                        <label for="cName">Full Name <span class="req-mark">*</span></label>
                        <input id="cName" name="name" type="text" required minlength="2" maxlength="100" autocomplete="name" placeholder="e.g. Rajesh Patel">
                    </div>
                    <div class="field">
                        <label for="cCompany">Company / Organization</label>
                        <input id="cCompany" name="company" type="text" maxlength="120" autocomplete="organization" placeholder="Optional">
                    </div>
                    <div class="field">
                        <label for="cEmail">Email Address <span class="req-mark">*</span></label>
                        <input id="cEmail" name="email" type="email" required maxlength="160" autocomplete="email" inputmode="email" placeholder="you@company.com">
                    </div>
                    <div class="field">
                        <label for="cPhone">Phone Number <span class="req-mark">*</span></label>
                        <input id="cPhone" name="phone" type="tel" required minlength="7" maxlength="20" pattern="[\d\s+\-\(\).]{7,20}" title="Enter a valid 7 to 15 digit phone number" autocomplete="tel" inputmode="tel" placeholder="+91 98765 43210">
                    </div>
                    <div class="loc-grid">
                        <div class="field">
                            <label for="cCity">City <span class="req-mark">*</span></label>
                            <input id="cCity" name="city" type="text" required minlength="2" maxlength="80" autocomplete="address-level2" placeholder="e.g. Ahmedabad / Dubai">
                        </div>
                        <div class="field">
                            <label for="cState">State / Province <span class="req-mark">*</span></label>
                            <input id="cState" name="state" type="text" required minlength="2" maxlength="80" autocomplete="address-level1" placeholder="e.g. Gujarat">
                        </div>
                        <div class="field">
                            <label for="cCountry">Country <span class="req-mark">*</span></label>
                            <input id="cCountry" name="country" type="text" list="countryOptions" required minlength="2" maxlength="80" autocomplete="country-name" placeholder="Select or type country">
                        </div>
                    </div>
                    <div class="field">
                        <label for="cProduct">Product Interested In</label>
                        <input id="cProduct" name="product" type="text" list="productOptions" maxlength="120" placeholder="Select or type product">
                    </div>
                    <div class="field">
                        <label for="cGsm">GSM Grade / Pack</label>
                        <input id="cGsm" name="gsm" type="text" list="gsmOptions" maxlength="60" placeholder="e.g. 200 GSM / Bulk Pack">
                    </div>
                    <div class="field">
                        <label for="cSize">Product Size / Dimensions</label>
                        <input id="cSize" name="size" type="text" list="sizeOptions" maxlength="100" placeholder="e.g. 18 x 24 ft / Custom">
                    </div>
                    <div class="field">
                        <label for="cQty">Quantity</label>
                        <input id="cQty" name="quantity" type="text" maxlength="80" placeholder="e.g. 50 pcs / 500 kg">
                    </div>
                    <div class="field full">
                        <div class="field-head-row">
                            <label for="cMsg">Requirements / Message <span class="req-mark">*</span></label>
                            <span class="char-count" data-for="cMsg">0 / 2000</span>
                        </div>
                        <textarea id="cMsg" name="message" required minlength="5" maxlength="2000" placeholder="Share required dimensions, GSM grade, color preference or delivery city..."></textarea>
                    </div>
                </div>
                <?php enquiry_verification(); ?>
                <p class="result" role="status"></p>
            </form>
        </div>
    </section>
    <section class="soft map-section">
        <div class="wrap">
            <div class="map-card anim">
                <div class="map-head">
                    <div>
                        <small>OUR LOCATION</small>
                        <h2>Visit Mamta Tarpaulin</h2>
                        <p><?= e($s['address']) ?></p>
                    </div>
                    <a class="btn outline" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?= e($mapQuery) ?>">Open in Google Maps ↗</a>
                </div>
                <div class="map-frame">
                    <iframe
                        title="Mamta Tarpaulin location map"
                        src="https://www.google.com/maps?q=<?= e($mapQuery) ?>&amp;output=embed"
                        loading="lazy"
                        allowfullscreen
                        referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>

<section class="cta">
    <div class="wrap anim">
        <h2>Need a custom tarpaulin solution?</h2>
        <p>Tell us your material, size, GSM and quantity requirements for a tailored quote.</p>
        <button class="btn quote">Request a quote →</button>
    </div>
</section>

<footer>
    <div class="wrap">
        <div class="foot-grid">
            <div>
                <a class="foot-logo" href="index.php">
                    <picture>
                        <source srcset="assets/images/opt/logo.webp" type="image/webp">
                        <img loading="lazy" decoding="async" width="96" height="92" src="assets/images/opt/logo.png" alt="SMART Tarpaulin">
                    </picture>
                </a>
                <p class="foot-meta"><strong>Mamta Tarpaulin</strong> · Ahmedabad, Gujarat</p>
                <p class="foot-meta"><?= e($s['address']) ?></p>
                <p class="foot-meta"><strong>Phone:</strong> <a style="display:inline" href="tel:<?= e($s['phone']) ?>"><?= e($s['phone']) ?></a></p>
                <p class="foot-meta"><strong>Hours:</strong> <?= e($s['hours']) ?></p>
                <p class="foot-meta"><strong>GSTIN:</strong> 24AERPB5724M1Z9</p>
            </div>
            <div>
                <h4>Products</h4>
                <?php foreach ($allProducts as $fp): ?>
                    <a href="?page=product&id=<?= e($fp['id']) ?>"><?= e($fp['name']) ?></a>
                <?php endforeach; ?>
            </div>
            <div>
                <h4>Links &amp; Support</h4>
                <a href="?page=home">Home</a>
                <a href="?page=products">Catalogue</a>
                <a href="?page=gallery">Applications Gallery</a>
                <a href="?page=about">About Us</a>
                <a href="?page=contact">Contact Us</a>
                <a href="#" data-dialog="review">Write a Review</a>
                <a href="admin/login.php">Admin Portal</a>
            </div>
            <div>
                <h4>Quick Quote</h4>
                <p class="foot-meta">Enter your email to pre-fill a quotation request with our team.</p>
                <form class="foot-sub" id="footQuoteForm">
                    <input type="email" id="footEmail" maxlength="160" placeholder="Enter Your Email Address" required aria-label="Email address for quick quote">
                    <button type="submit">ENQUIRE</button>
                </form>
                <small>Application and product images are AI-generated illustrations. Confirm specifications, pricing and company details with Mamta Tarpaulin before ordering.</small>
            </div>
        </div>
        <div class="foot-bottom">
            <span>© <?= date('Y') ?> Mamta Tarpaulin. All rights reserved.</span>
            <div class="foot-bottom-links">
                <a href="#" id="backToTop">Back to top ↑</a>
                <a href="admin/login.php">Admin</a>
            </div>
        </div>
    </div>
</footer>

<datalist id="productOptions">
    <?php foreach ($allProducts as $optP): ?>
        <option value="<?= e($optP['name']) ?>"></option>
    <?php endforeach; ?>
    <option value="Custom Size Tarpaulin"></option>
</datalist>
<datalist id="gsmOptions">
    <option value="90 GSM"></option>
    <option value="120 GSM"></option>
    <option value="200 GSM"></option>
    <option value="250 GSM"></option>
    <option value="300 GSM"></option>
    <option value="450 GSM"></option>
    <option value="Single Retail Pouch"></option>
    <option value="Bulk Pack (25 pcs)"></option>
    <option value="Wholesale (100+ pcs)"></option>
</datalist>
<datalist id="sizeOptions">
    <option value="12 x 15 ft"></option>
    <option value="15 x 20 ft"></option>
    <option value="18 x 24 ft"></option>
    <option value="24 x 30 ft"></option>
    <option value="30 x 40 ft"></option>
    <option value="Standard Free Size (Rain Poncho)"></option>
    <option value="Custom Size"></option>
</datalist>
<datalist id="countryOptions">
    <option value="India"></option>
    <option value="United Arab Emirates"></option>
    <option value="Saudi Arabia"></option>
    <option value="Oman"></option>
    <option value="Qatar"></option>
    <option value="Kuwait"></option>
    <option value="Bahrain"></option>
    <option value="Bangladesh"></option>
    <option value="Sri Lanka"></option>
    <option value="Nepal"></option>
    <option value="Bhutan"></option>
    <option value="Vietnam"></option>
    <option value="Indonesia"></option>
    <option value="Thailand"></option>
    <option value="Malaysia"></option>
    <option value="Singapore"></option>
    <option value="Philippines"></option>
</datalist>

<dialog id="enquiry" class="premium-dialog">
    <div class="dlg-head">
        <div>
            <small>SMART TARPAULIN · QUOTATION</small>
            <h2>Request a quotation</h2>
            <p>Fields marked <span class="req-mark">*</span> are required.</p>
        </div>
        <button type="button" class="close" aria-label="Close">×</button>
    </div>
    <form class="ajax" action="api/submit.php" method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="source" value="quote">
        <input type="hidden" name="type" value="enquiry">
                <?php enquiry_notice($d); ?>
        <input type="hidden" name="product_id" value="">
        <input class="hp-field" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="form-grid">
            <div class="field">
                <label for="mName">Full Name <span class="req-mark">*</span></label>
                <input id="mName" name="name" type="text" required minlength="2" maxlength="100" autocomplete="name" placeholder="e.g. Rajesh Patel">
            </div>
            <div class="field">
                <label for="mCompany">Company</label>
                <input id="mCompany" name="company" type="text" maxlength="120" autocomplete="organization" placeholder="Optional">
            </div>
            <div class="field">
                <label for="mEmail">Email Address <span class="req-mark">*</span></label>
                <input id="mEmail" name="email" type="email" required maxlength="160" autocomplete="email" inputmode="email" placeholder="you@company.com">
            </div>
            <div class="field">
                <label for="mPhone">Phone Number <span class="req-mark">*</span></label>
                <input id="mPhone" name="phone" type="tel" required minlength="7" maxlength="20" pattern="[\d\s+\-\(\).]{7,20}" title="Enter a valid 7 to 15 digit phone number" autocomplete="tel" inputmode="tel" placeholder="+91 98765 43210">
            </div>
            <div class="loc-grid">
                <div class="field">
                    <label for="mCity">City <span class="req-mark">*</span></label>
                    <input id="mCity" name="city" type="text" required minlength="2" maxlength="80" autocomplete="address-level2" placeholder="e.g. Ahmedabad / Dubai">
                </div>
                <div class="field">
                    <label for="mState">State / Province <span class="req-mark">*</span></label>
                    <input id="mState" name="state" type="text" required minlength="2" maxlength="80" autocomplete="address-level1" placeholder="e.g. Gujarat">
                </div>
                <div class="field">
                    <label for="mCountry">Country <span class="req-mark">*</span></label>
                    <input id="mCountry" name="country" type="text" list="countryOptions" required minlength="2" maxlength="80" autocomplete="country-name" placeholder="Select or type country">
                </div>
            </div>
            <div class="field">
                <label for="mProduct">Product</label>
                <input id="mProduct" name="product" type="text" list="productOptions" maxlength="120" placeholder="Select or type product">
            </div>
            <div class="field">
                <label for="mGsm">GSM Grade / Pack</label>
                <input id="mGsm" name="gsm" type="text" list="gsmOptions" maxlength="60" placeholder="e.g. 200 GSM / Bulk Pack">
            </div>
            <div class="field">
                <label for="mSize">Product Size / Dimensions</label>
                <input id="mSize" name="size" type="text" list="sizeOptions" maxlength="100" placeholder="e.g. 18 x 24 ft / Custom">
            </div>
            <div class="field">
                <label for="mQty">Quantity</label>
                <input id="mQty" name="quantity" type="text" maxlength="80" placeholder="e.g. 100 pcs / 500 kg">
            </div>
            <div class="field full">
                <div class="field-head-row">
                    <label for="mMsg">Requirements <span class="req-mark">*</span></label>
                    <span class="char-count" data-for="mMsg">0 / 2000</span>
                </div>
                <textarea id="mMsg" name="message" required minlength="5" maxlength="2000" placeholder="Mention dimensions, GSM grade, color preference or delivery location..."></textarea>
            </div>
        </div>
        <?php enquiry_verification(); ?>
        <p class="result" role="status"></p>
    </form>
</dialog>

<dialog id="review" class="premium-dialog">
    <div class="dlg-head">
        <div>
            <small>CUSTOMER FEEDBACK</small>
            <h2>Write a review</h2>
            <p>Tap the stars below like Google Reviews. Fields marked <span class="req-mark">*</span> are required.</p>
        </div>
        <button type="button" class="close" aria-label="Close">×</button>
    </div>
    <form class="ajax" action="api/submit.php" method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="type" value="review">
        <input class="hp-field" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="form-grid">
            <div class="field full">
                <label>Overall Rating <span class="req-mark">*</span></label>
                <div class="g-rating-box">
                    <div class="star-rate" role="radiogroup" aria-label="Rate from 1 to 5 stars">
                        <input type="radio" id="revStar5" name="rating" value="5" checked required>
                        <label for="revStar5" title="5 stars — Excellent" data-text="5.0 · Excellent">★</label>
                        <input type="radio" id="revStar4" name="rating" value="4">
                        <label for="revStar4" title="4 stars — Good" data-text="4.0 · Good">★</label>
                        <input type="radio" id="revStar3" name="rating" value="3">
                        <label for="revStar3" title="3 stars — Average" data-text="3.0 · Average">★</label>
                        <input type="radio" id="revStar2" name="rating" value="2">
                        <label for="revStar2" title="2 stars — Fair" data-text="2.0 · Fair">★</label>
                        <input type="radio" id="revStar1" name="rating" value="1">
                        <label for="revStar1" title="1 star — Poor" data-text="1.0 · Poor">★</label>
                    </div>
                    <span class="star-caption" id="starCaption">5.0 · Excellent</span>
                </div>
            </div>
            <div class="field">
                <label for="rName">Your Name <span class="req-mark">*</span></label>
                <input id="rName" name="name" type="text" required minlength="2" maxlength="100" autocomplete="name" placeholder="e.g. Sureshbhai Desai">
            </div>
            <div class="field">
                <label for="rCompany">Company / City</label>
                <input id="rCompany" name="company" type="text" maxlength="120" autocomplete="organization" placeholder="Optional (e.g. Ahmedabad)">
            </div>
            <div class="field full">
                <label for="rProduct">Product Purchased</label>
                <input id="rProduct" name="product" type="text" list="productOptions" maxlength="120" placeholder="Optional (e.g. SMART Rain Poncho)">
            </div>
            <div class="field full">
                <div class="field-head-row">
                    <label for="rMsg">Share Your Experience <span class="req-mark">*</span></label>
                    <span class="char-count" data-for="rMsg">0 / 1200</span>
                </div>
                <textarea id="rMsg" name="message" required minlength="5" maxlength="1200" placeholder="Tell us about waterproofing, material strength, finishing or delivery service..."></textarea>
            </div>
        </div>
        <button type="submit" class="btn btn-full">Post review →</button>
        <p class="result" role="status"></p>
    </form>
</dialog>

<?php
$robotSvg = '<svg width="34" height="34" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
    . '<path d="M24 6v5" stroke="#ffffff" stroke-width="2.6" stroke-linecap="round"/>'
    . '<circle cx="24" cy="5" r="2.6" fill="#ffd166"/>'
    . '<rect x="6" y="19" width="4" height="10" rx="2" fill="#d9f4ec"/>'
    . '<rect x="38" y="19" width="4" height="10" rx="2" fill="#d9f4ec"/>'
    . '<rect x="10" y="11" width="28" height="26" rx="10" fill="#ffffff"/>'
    . '<rect x="14" y="16" width="20" height="13" rx="6" fill="#0f2942"/>'
    . '<circle cx="20" cy="22" r="2.4" fill="#4ef2c9"/>'
    . '<circle cx="28" cy="22" r="2.4" fill="#4ef2c9"/>'
    . '<path d="M21 26.2c1.7 1.2 4.3 1.2 6 0" stroke="#4ef2c9" stroke-width="1.8" stroke-linecap="round"/>'
    . '<path d="M18 33h12" stroke="#cbd8e4" stroke-width="2" stroke-linecap="round"/>'
    . '<path d="M38 7l1.1 2.4L41.5 10.5l-2.4 1.1L38 14l-1.1-2.4-2.4-1.1 2.4-1.1L38 7z" fill="#ffd166"/>'
    . '</svg>';
?>
<button class="chat-toggle" id="chatToggle" aria-label="Open SMART Sales Assistant" title="SMART Sales Assistant">
    <?= $robotSvg ?>
</button>
<div id="chat" hidden>
    <div class="chat-head">
        <div class="chat-head-id">
            <div class="chat-avatar"><?= $robotSvg ?></div>
            <div>
                <h3>SMART Sales Assistant</h3>
                <span>Online · Product &amp; B2B quote help</span>
            </div>
        </div>
        <div class="chat-head-actions">
            <button type="button" class="chat-reset-btn" id="chatClear" title="Clear chat">Reset</button>
            <button type="button" class="close" id="chatClose" aria-label="Close">×</button>
        </div>
    </div>
    <div class="chat-body">
        <div id="messages" aria-live="polite">
            <div class="msg bot"><strong>Welcome to SMART Tarpaulin!</strong><br>What would you like to cover? I can help you compare products, check listed prices or request a quote.</div>
        </div>
        <div class="chat-chips" id="chatChips">
            <button type="button" class="chat-chip" data-q="Tell me about SMART Rain Poncho">Rain Poncho</button>
            <button type="button" class="chat-chip" data-q="Show all products and prices">All Products</button>
            <button type="button" class="chat-chip" data-q="Bulk order &amp; custom sizes">Bulk &amp; Custom</button>
            <button type="button" class="chat-chip" data-q="What GSM grades and colors are available?">GSM &amp; Colors</button>
            <button type="button" class="chat-chip" data-q="Share contact number and Ahmedabad address">Contact</button>
        </div>
        <form id="chatForm">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input name="question" required maxlength="500" autocomplete="off" placeholder="Ask about products, GSM, bulk price...">
            <button type="submit" class="btn">Send</button>
        </form>
    </div>
</div>

<dialog id="lightbox">
    <button class="close" aria-label="Close">×</button>
    <img alt="Application preview">
</dialog>

<script src="<?= e(asset_v('assets/js/site.js')) ?>"></script>
</body>
</html>
