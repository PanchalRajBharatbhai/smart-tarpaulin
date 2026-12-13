<?php
require __DIR__ . '/config/bootstrap.php';
require __DIR__ . '/config/seo.php';

header('Content-Type: application/xml; charset=utf-8');

$base = site_base_url();
$d = data();
$products = published($d);

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
  <url>
    <loc><?= e($base . '/') ?></loc>
  </url>
  <url>
    <loc><?= e($base . '/?page=products') ?></loc>
  </url>
  <url>
    <loc><?= e($base . '/?page=gallery') ?></loc>
  </url>
  <url>
    <loc><?= e($base . '/?page=about') ?></loc>
  </url>
  <url>
    <loc><?= e($base . '/?page=contact') ?></loc>
  </url>
<?php foreach ($products as $prod): ?>
  <url>
    <loc><?= e($base . '/?page=product&id=' . rawurlencode((string)$prod['id'])) ?></loc>
    <image:image>
      <image:loc><?= e($base . '/' . img($prod['image'])) ?></image:loc>
    </image:image>
  </url>
<?php endforeach; ?>
</urlset>
