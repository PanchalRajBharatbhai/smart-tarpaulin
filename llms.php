<?php
require __DIR__ . '/config/bootstrap.php';
require __DIR__ . '/config/seo.php';

header('Content-Type: text/plain; charset=utf-8');

$base = site_base_url();
$d = data();
$s = $d['settings'];
$products = published($d);
$phone = $s['phone'] ?: '+91 8306419365';
?>
# SMART Tarpaulin — Mamta Tarpaulin (Ahmedabad, Gujarat, India)

> Manufacturer and wholesale supplier of 70–450 GSM waterproof PP & HDPE tarpaulins, laminated truck tarpaulin fabric, farm pond lining sheets, construction covers, and SMART Rain Ponchos serving customers across India and Asia.

## Company Overview
- Legal Entity: Mamta Tarpaulin
- Brand: SMART Tarpaulin
- Established: 2010
- GSTIN: 24AERPB5724M1Z9
- Primary Contact Person: Badra Ram Prajapat
- Factory & Dispatch Hub: <?= $s['address'] ?>
- Phone / Sales Desk: <?= $phone ?>
- Business Hours: <?= $s['hours'] ?>
- Website: <?= $base ?>/
- Regions Served: All over India (Gujarat, Maharashtra, Delhi NCR, Rajasthan, Punjab, Tamil Nadu, Karnataka, West Bengal) and Asia-wide B2B buyers across South Asia (Bangladesh, Sri Lanka, Nepal, Bhutan), Middle East (UAE / Dubai, Saudi Arabia, Oman, Qatar), and Southeast Asia (Vietnam, Indonesia, Thailand, Malaysia, Singapore).

## Product Catalogue (Live Specs)
<?php foreach ($products as $p):
    $colors = implode(', ', array_column(parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? '')), 'name'));
    $gsms = implode(', ', parse_gsm_options($p['gsm_options'] ?? '', (string)($p['gsm'] ?? ''), (string)($p['category'] ?? '')));
    $price = !empty($p['listed_price']) ? $p['listed_price'] : 'Quote on request';
    $mat = !empty($p['material']) ? $p['material'] : 'Polymer Composite';
?>
- **<?= $p['name'] ?>** (Category: <?= $p['category'] ?>)
  - Material: <?= $mat ?> | GSM / Pack Options: <?= $gsms ?>
  - Colors: <?= $colors ?> | Pricing: <?= $price ?> | Availability: <?= $p['availability'] ?? 'Confirm with team' ?>
  - Summary: <?= $p['description'] ?>
  - URL: <?= $base ?>/?page=product&id=<?= rawurlencode((string)$p['id']) ?>
<?php endforeach; ?>

## Core Applications Across Asia
<?php foreach ($d['gallery'] as $g): ?>
- **<?= $g['name'] ?>**: <?= $g['description'] ?>
<?php endforeach; ?>

## Frequently Asked Questions
<?php foreach (seo_faqs($s) as $f): ?>
### <?= $f['q'] ?>
<?= $f['a'] ?>

<?php endforeach; ?>
