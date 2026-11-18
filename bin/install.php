<?php

/**
 * Command-line installer (alternative to the web installer at /install).
 *
 *   php bin/install.php --url=https://book.example.com --business="Wanderlust Travel" \
 *     --tz=America/New_York --email=you@example.com --password=secret123 \
 *     --db=mysql --db-host=localhost --db-name=synccal --db-user=synccal --db-pass=...
 *
 *   php bin/install.php --url=http://localhost:8080 --db=sqlite ...   (local testing)
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use SyncCal\App;
use SyncCal\Installer;

$o = getopt('', ['url:', 'business:', 'tz:', 'name:', 'email:', 'password:', 'db:', 'db-host:', 'db-port:', 'db-name:', 'db-user:', 'db-pass:', 'db-path:']);
if (App::installed()) {
    fwrite(STDERR, "config.php already exists. Delete it to reinstall.\n");
    exit(1);
}
foreach (['url', 'email', 'password'] as $req) {
    if (empty($o[$req])) {
        fwrite(STDERR, "Missing --$req. See the header of bin/install.php for usage.\n");
        exit(1);
    }
}
$db = ($o['db'] ?? 'mysql') === 'sqlite'
    ? ['driver' => 'sqlite', 'path' => $o['db-path'] ?? SYNCCAL_ROOT . '/storage/synccal.sqlite']
    : ['driver' => 'mysql', 'host' => $o['db-host'] ?? 'localhost', 'port' => (int) ($o['db-port'] ?? 3306),
       'database' => $o['db-name'] ?? '', 'username' => $o['db-user'] ?? '', 'password' => $o['db-pass'] ?? ''];

try {
    $r = Installer::run([
        'app_url' => $o['url'], 'db' => $db, 'business' => $o['business'] ?? 'My Calendar',
        'timezone' => $o['tz'] ?? 'UTC', 'admin_name' => $o['name'] ?? 'Admin',
        'admin_email' => $o['email'], 'admin_password' => $o['password'], 'from_email' => $o['email'],
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, 'Install failed: ' . $e->getMessage() . "\n");
    exit(1);
}
echo $r['written'] ? "Installed. Sign in at {$o['url']}/admin\n" : "Could not write config.php. Save this as config.php:\n\n{$r['config']}";
