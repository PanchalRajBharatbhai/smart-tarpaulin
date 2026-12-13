<?php
return [
    // Public HTTPS URL including the application subdirectory, without a trailing slash
    'site_url' => '',
    // Required MySQL connection for both CLI and web PHP
    'dsn' => 'mysql:host=localhost;dbname=smart_tarpaulin;charset=utf8mb4',
    'db_user' => 'YOUR_DB_USER',
    'db_password' => 'YOUR_DB_PASSWORD',

    // Brevo Transactional Email API v3 (https://app.brevo.com/settings/keys/api)
    'brevo_api_key' => '',
    'brevo_from_email' => 'noreply@yourdomain.com',
    'brevo_from_name' => 'SMART Tarpaulin',
    'admin_notify_email' => '',
];
