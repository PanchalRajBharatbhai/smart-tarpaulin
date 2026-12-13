<?php
require __DIR__ . '/config/bootstrap.php';
require __DIR__ . '/config/seo.php';
header('Content-Type: text/plain; charset=utf-8');
$base = site_base_url();
$path = rtrim((string)parse_url($base, PHP_URL_PATH), '/');
echo str_replace('Disallow: /', 'Disallow: ' . $path . '/', file_get_contents(__DIR__ . '/robots.txt'));
echo "\nSitemap: " . $base . "/sitemap.xml\n";
