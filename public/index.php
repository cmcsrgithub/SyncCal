<?php

// Kept deliberately simple so even an old PHP version can run it and show a clear message.
if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><title>PHP update needed</title><div style="font:16px/1.5 system-ui,sans-serif;max-width:560px;margin:15vh auto;padding:0 16px">'
        . '<h1 style="font-size:22px">SyncCal needs PHP 8.1 or newer</h1>'
        . '<p>This site is running PHP ' . htmlspecialchars(PHP_VERSION) . '. In cPanel, open <b>MultiPHP Manager</b> or <b>Select PHP Version &rarr; Per Domain Settings</b>, '
        . 'choose PHP 8.2 or newer for this domain, then reload this page.</p></div>';
    exit;
}

$result = require dirname(__DIR__) . '/src/web.php';
if ($result === false) {
    return false; // PHP built-in dev server: serve the static file
}
