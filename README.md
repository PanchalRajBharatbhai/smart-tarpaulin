# SMART Tarpaulin — PHP website v1

Requires PHP 8.2+; no Node server. Local preview uses locked JSON storage. Optional MySQL uses a single transactional app_state table, not a normalized schema. MySQL needs PDO MySQL and table creation permissions.

## Run locally
1. Extract the ZIP and open the smart-tarpaulin directory in a terminal.
2. Run `php setup.php admin@example.com 'YOUR-STRONG-PASSWORD'` (minimum 12 characters; choose your own).
3. Run `php -S localhost:8000 router.php` from this directory.
4. Open http://localhost:8000 and http://localhost:8000/admin/login.php.

## Hosting
Use Apache with .htaccess enabled; upload all files including hidden .htaccess files. Copy config/local.example.php to config/local.php, set MySQL credentials, then run setup.php through hosting SSH. Do not publish setup credentials. Ensure storage and uploads are writable by PHP, and verify private directories are inaccessible over HTTP. Use HTTPS. For AI, configure an API key and model in local.php and enable PHP cURL. Without a key, the assistant uses FAQ fallback.

## Scope and limitations
Five public pages, product details, slider, gallery/lightbox, product CRUD and upload, enquiry persistence, review moderation, settings, basic session-based analytics, optional AI endpoint. Email delivery, multi-product basket, gallery CRUD, SEO sitemap, and normalized database are not implemented in v1. No live AI or MySQL verification in this environment. One sourced product is published; other entries are drafts awaiting approval. All images are illustrative AI-generated assets, not verified company photos. Wordmark is temporary. Confirm business contact and product details before publishing. Analytics retains the last 20,000 page views and is not a precise unique-person count. Add a privacy policy and production anti-spam controls before launch.
