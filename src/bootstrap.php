<?php

declare(strict_types=1);

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('SyncCal requires PHP 8.1 or newer. This server runs PHP ' . PHP_VERSION . '.');
}

define('SYNCCAL_ROOT', dirname(__DIR__));
define('SYNCCAL_VERSION', '0.1.0');

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'SyncCal\\', 8) !== 0) {
        return;
    }
    $file = SYNCCAL_ROOT . '/src/' . str_replace('\\', '/', substr($class, 8)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require SYNCCAL_ROOT . '/src/helpers.php';

date_default_timezone_set('UTC');
