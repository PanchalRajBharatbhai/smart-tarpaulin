<?php
require __DIR__ . '/config/bootstrap.php';
require __DIR__ . '/config/seo.php';

header('Content-Type: application/xml; charset=utf-8');

$base = site_base_url();
$d = data();
$products = published($d);
$today = date('Y-m-d');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
  <url>
    <loc><?= e($base . '/') ?></loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>weekly</changefreq>
    <priority>1.0</priority>
  </url>
  <url>
    <loc><?= e($base . '/?page=products') ?></loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>daily</changefreq>
    <priority>0.9</priority>
  </url>
  <url>
    <loc><?= e($base . '/?page=gallery') ?></loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.8</priority>
  </url>
  <url>
    <loc><?= e($base . '/?page=about') ?></loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>monthly</changefreq>
    <priority>0.7</priority>
  </url>
  <url>
    <loc><?= e($base . '/?page=contact') ?></loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>monthly</changefreq>
    <priority>0.8</priority>
  </url>
<?php foreach ($products as $prod): ?>
  <url>
    <loc><?= e($base . '/?page=product&id=' . rawurlencode((string)$prod['id'])) ?></loc>
    <lastmod><?= $today ?></lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.85</priority>
    <image:image>
      <image:loc><?= e($base . '/' . img($prod['image'])) ?></image:loc>
      <image:title><?= e($prod['name']) ?></image:title>
    </image:image>
  </url>
<?php endforeach; ?>
</urlset>
