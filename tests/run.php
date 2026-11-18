<?php

/**
 * Zero-dependency test runner:  php tests/run.php [filter]
 * Each tests/*Test.php returns an array of "description" => closure.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/helpers.php';

$filter = $argv[1] ?? '';
$passed = $failed = 0;
foreach (glob(__DIR__ . '/*Test.php') as $file) {
    $tests = require $file;
    foreach ($tests as $name => $fn) {
        $label = basename($file, '.php') . ' › ' . $name;
        if ($filter !== '' && stripos($label, $filter) === false) {
            continue;
        }
        try {
            fresh_app();
            $fn();
            $passed++;
            echo "  \033[32m✓\033[0m $label\n";
        } catch (Throwable $e) {
            $failed++;
            echo "  \033[31m✗ $label\033[0m\n    " . $e->getMessage() . "\n    at " . basename($e->getFile()) . ':' . $e->getLine() . "\n";
        }
    }
}
echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
