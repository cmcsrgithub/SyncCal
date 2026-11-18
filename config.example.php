<?php

// Copy to config.php, or let the web installer (/install) create it for you.

return [
    // Public address of SyncCal, no trailing slash. Use https:// in production.
    'app_url' => 'https://book.example.com',

    // 32-byte key that encrypts stored calendar tokens and passwords.
    // Generate: php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"
    'app_key' => 'base64:CHANGE_ME',

    // Secret for the web-cron URL: https://book.example.com/cron?key=...
    'cron_key' => 'CHANGE_ME',

    'debug' => false,

    'db' => [
        'driver' => 'mysql',          // or 'sqlite'
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'cpaneluser_synccal',
        'username' => 'cpaneluser_synccal',
        'password' => '',
        // 'path' => __DIR__ . '/storage/synccal.sqlite', // for sqlite
    ],

    // Default outgoing mail. Each calendar can override this with its own SMTP under Settings.
    'mail' => [
        'transport' => 'mail',        // mail (PHP mail()), smtp, or log (writes to storage/logs/mail.log)
        'from_email' => 'bookings@example.com',
        'from_name' => 'SyncCal',
        'smtp' => ['host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'password' => ''],
    ],

    // Google Calendar (Gmail / Workspace). See docs/OAUTH-SETUP.md
    'google' => ['client_id' => '', 'client_secret' => ''],

    // Outlook.com / Microsoft 365. See docs/OAUTH-SETUP.md
    'microsoft' => ['client_id' => '', 'client_secret' => '', 'tenant' => 'common'],
];
