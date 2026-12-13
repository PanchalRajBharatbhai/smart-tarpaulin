<?php
require __DIR__ . '/config/bootstrap.php';
require __DIR__ . '/config/seo.php';

header('Content-Type: text/plain; charset=utf-8');

$base = site_base_url();
$d = data();
$s = $d['settings'];
$products = published($d);
$phone = $s['phone'] ?? '';
?>
# SMART Tarpaulin — Mamta Tarpaulin (Ahmedabad, Gujarat, India)

> Ahmedabad supplier of tarpaulins, fabric rolls and rainwear. Check the current catalogue and contact sales for custom sizing and delivery.

## Company Overview
- Legal Entity: Mamta Tarpaulin
- Brand: SMART Tarpaulin
- Established: 2010
- GSTIN: 24AERPB5724M1Z9
- Factory & Dispatch Hub: <?= $s['address'] ?>
- Phone / Sales Desk: <?= $phone ?>
- Business Hours: <?= $s['hours'] ?>
- Website: <?= $base ?>/

## Product Catalogue (Live Specs)
<?php foreach ($products as $p):
    $colors = empty($p['colors']) ? 'Confirm with sales' : implode(', ', array_column(parse_product_colors($p['colors'] ?? '', (string)($p['category'] ?? '')), 'name'));
    $gsms = empty($p['gsm_options']) && empty($p['gsm']) ? 'Confirm with sales' : implode(', ', parse_gsm_options($p['gsm_options'] ?? '', (string)($p['gsm'] ?? ''), (string)($p['category'] ?? '')));
    $price = !empty($p['listed_price']) ? $p['listed_price'] : 'Quote on request';
    $mat = !empty($p['material']) ? $p['material'] : 'Confirm with sales';
?>
- **<?= $p['name'] ?>** (Category: <?= $p['category'] ?>)
  - Material: <?= $mat ?> | GSM / Pack Options: <?= $gsms ?>
  - Colors: <?= $colors ?> | Pricing: <?= $price ?> | Availability: <?= $p['availability'] ?? 'Confirm with team' ?>
  - Summary: <?= $p['description'] ?>
  - URL: <?= $base ?>/?page=product&id=<?= rawurlencode((string)$p['id']) ?>
<?php endforeach; ?>

## Example applications
<?php foreach ($d['gallery'] as $g): ?>
- **<?= $g['name'] ?>**: <?= $g['description'] ?>
<?php endforeach; ?>

## Frequently Asked Questions
<?php foreach (seo_faqs($s) as $f): ?>
### <?= $f['q'] ?>
<?= $f['a'] ?>

<?php endforeach; ?>
