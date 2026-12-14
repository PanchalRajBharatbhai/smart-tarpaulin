# SMART Tarpaulin hosting guide

## Requirements

Run on a PHP 8.2+ host with MySQL 8, InnoDB, utf8mb4, PHP sessions, PDO MySQL, mbstring, ctype, fileinfo, cURL, current CA certificates and GD with WebP support. Use a supported, patched release. Keep PHP sessions and uploads persistent. Static hosting cannot run this app. The project has no frontend build step.

Admin sign-in, contact and quote submissions require working transactional email. Verify a sender in Brevo and allow outbound HTTPS to api.brevo.com. The sales assistant works without an AI key. Email service availability, DNS, HTTPS and host-specific settings must be checked on the target host.

## Fresh installation or upgrade

1. Keep the site private until setup is complete. Before upgrading, back up the database, storage/, config/local.php and uploads/. Stop writes during migration. Do not deploy development data or overwrite an existing config/local.php.
2. Extract the ZIP into the document root including all hidden .htaccess files. Use Apache 2.4 with mod_rewrite and AllowOverride All for the site directory. On Nginx or other servers, explicitly deny config/, storage/, database/, dotfiles, setup.php and router.php. Disable script execution in uploads/. Map /sitemap.xml to /sitemap.php and /llms.txt to /llms.php. Serve over HTTPS and configure the web server to set HTTPS and REMOTE_ADDR correctly behind trusted proxies. Do not accept client-supplied forwarding headers directly.
3. Allow the PHP worker to write storage/, uploads/ and its session directory. Do not use world-writable permissions. Allow 5 MB per image or PDF. Products and gallery applications accept up to 12 new images per save and 5 PDFs per item. For full batches use upload_max_filesize of at least 5M, max_file_uploads of at least 17, post_max_size of 96M or more and a matching proxy request limit. Size PHP memory for GD decoding up to 24 megapixels. Keep storage/documents/ persistent, backed up and protected from direct web access. Only upload trusted public brochures. download.php serves them as attachments for published products and gallery items. Removing a document or deleting an item removes its files.
4. Create a dedicated MySQL database and user. Grant SELECT, INSERT, UPDATE, DELETE and CREATE in this database for installation. Copy config/local.example.php to config/local.php if it does not exist. Set dsn, db_user and db_password with your hosting provider's values. Use a local database or a secure private connection. Keep credentials out of Git. Set brevo_api_key and brevo_from_email here or supply BREVO_API_KEY and BREVO_FROM_EMAIL to PHP. Set admin_notify_email for enquiry notifications. Existing values saved in admin settings take precedence.
5. Run the following from the project directory using the hosting terminal, SSH or a private CLI job. Use the PHP version configured for this domain. If necessary, ask the host to run the CLI setup. Never expose a browser installer.

```bash
php setup.php --install
```

This command applies database/database.sql and initializes MySQL once. It prefers the existing app_state row, then storage/state.json, then storage/seed.json. An existing MySQL installation with smart_meta.initialized set is preserved. Old sources are retained for rollback and no longer receive writes. Confirm imported counts before removing old data from the server. Existing OTPs and sessions must be renewed. Upload binaries remain in uploads/ and MySQL holds their paths. Application data uses separate smart_* tables, including JSON details per catalogue, gallery, enquiry and review record. The SQL file alone does not seed the site.

6. For a new site, create the first administrator from a private Bash terminal. Use the owner's working inbox and a unique 12–72 byte password. Skip this if the existing admin was imported.

```bash
read -r -p 'Administrator email ' admin_email
read -rs -p 'Administrator password ' admin_password
echo
printf '%s\n' "$admin_password" | php setup.php "$admin_email" --stdin
unset admin_password admin_email
```

The owner can use `php setup.php --reset "$admin_email" --stdin` in the same pipeline for recovery of the primary account. Keep terminal access private. After setup, runtime needs only SELECT, INSERT, UPDATE and DELETE. Restore CREATE permission for future installer runs.

## Launch checks

- Check /api/health.php for MySQL connected, writable directories, email_configured and admin_configured. The email flag checks configuration only. Test actual delivery to an inbox. Check /admin/login.php with a password and code, password reset, a quote, a contact enquiry, status update, CSV export, an uploaded image and review moderation.
- Check that /config/local.php, /storage/state.json, /storage/seed.json, /database/database.sql and /setup.php return 403 or 404. Stop rollout if any private path is readable. Check /sitemap.xml, /llms.txt and public product search.
- Codes expire after 10 minutes. Resend cooldown is 45 seconds with three sends per recipient and purpose in 15 minutes for login, password reset and enquiries. Verification is limited to five attempts per IP, recipient and purpose in 15 minutes. Password attempts are limited per IP and address, with additional IP-wide and account-wide caps. Verified enquiries have a 10-second cooldown and a five-per-10-minute IP limit. Configure the proxy correctly to avoid treating all visitors as one IP.
- Confirm products, contact details, business hours, GSTIN, prices, image rights, maps and privacy disclosures. Seed images are illustrative. Test backup restoration before production use.

## Development

With the same prerequisites and private config in place, run `php -S 127.0.0.1:3000 router.php` from the repository. Use the built-in server only for development. In the current Cloud workspace use /workspace/.smart-db/php for PHP. If the isolated local MySQL process is stopped, start /workspace/.smart-db/start in a separate terminal first. Cloud preview requires port 3000 under HTTP Previews and binding to 0.0.0.0. Credentials and MySQL data are intentionally excluded from the deployment ZIP.

## Brand, email and search launch

- Set `site_url` in config/local.php or `SMART_SITE_URL` to the real HTTPS address, including any installation subdirectory. This pins canonical URLs and enables the safe dashboard link in sales emails. The admin button stays hidden without this setting.
- On Apache keep the root .htaccess rewrite for robots.txt. For other servers route /robots.txt to robots.php along with the sitemap and llms routes. For a subdirectory installation, the domain owner must include the absolute sitemap URL in the domain-root robots.txt.
- Verify the sending domain in Brevo, publish the DNS records shown by Brevo, and confirm the sender and reply inbox. Notifications go separately to the configured notification address, public sales email and registered administrators, deduplicated by address. Check all recipients are authorized to receive customer information. Customer acknowledgements are enabled by default. Use Admin Settings to send a test and check a real quote and contact enquiry after deployment. Review Brevo transactional logs for delivery and bounce status. An enquiry saved in MySQL does not guarantee email delivery.
- Verify the production domain in Google Search Console and submit /sitemap.xml. Inspect the home, catalogue and product pages, and check indexing and rich result eligibility. Keep the Google Business Profile address, phone and opening hours consistent with the site. Use real product photos and verified descriptions, specifications and prices. No search position is guaranteed.
- The sales assistant now uses local English rules and published catalogue data. It recognizes common Hinglish terms and uses the last matched product for short follow-ups in the current chat. Reset clears that context. No external language model or key is used.
- From the checkout run `php tests/brand.php` to check templates, recipients, product answers and metadata offline without sending mail. The production ZIP excludes tests.

## OTP delivery and resends

Sign-in, password recovery, changing an administrator email and customer enquiries each have a separate recipient budget in MySQL. Quotes and contact forms share the enquiry budget. Each recipient can request up to three sends per purpose in a rolling 15-minute window, with at least 45 seconds between requests. The initial request counts. Existing IP and account limits also apply. A rejected delivery attempt still counts toward the send limit.

A code is valid for ten minutes in its issuing browser session. A successful resend replaces the previous code. If the provider rejects the resend, an unexpired previous code stays valid. Sign-in requires password confirmation again if the pending session times out. Run `php tests/otp.php` for offline checks of the cooldown and rolling limit.
