<?php
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path === '/robots.txt') {
    require __DIR__ . '/robots.php';
    return true;
}
if (preg_match('~/(?:sitemap\.xml)$~i', $path)) {
    require __DIR__ . '/sitemap.php';
    return true;
}
if (preg_match('~/(?:llms\.txt)$~i', $path)) {
    require __DIR__ . '/llms.php';
    return true;
}
if (
    preg_match('~(?:^|/)(storage|config|database)(?:/|$)|(?:^|/)\.|/setup\.php$|/router\.php$|/README\.(md|txt)$|\.(bak[^/]*|lock|sql|log|md)$~i', $path)
    || preg_match('~^/uploads/.*\.(php[0-9]?|phtml|phar|html?|svg|js|cgi|pl|sh)$~i', $path)
) {
    http_response_code(404);
    exit('Not found');
}
return false;
