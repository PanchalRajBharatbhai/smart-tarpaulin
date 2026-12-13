<?php
return [
    // Required MySQL connection for both CLI and web PHP
    'dsn' => 'mysql:host=localhost;dbname=smart_tarpaulin;charset=utf8mb4',
    'db_user' => 'YOUR_DB_USER',
    'db_password' => 'YOUR_DB_PASSWORD',

    // Brevo Transactional Email API v3 (https://app.brevo.com/settings/keys/api)
    'brevo_api_key' => '',
    'brevo_from_email' => 'noreply@yourdomain.com',
    'brevo_from_name' => 'SMART Tarpaulin',
    'admin_notify_email' => '',

    // Optional AI Chatbot Enhancement (OpenAI-compatible OR Google Gemini API key)
    'ai_key' => '',
    'ai_model' => 'gemini-2.5-flash-lite',
    'ai_url' => '',
];
