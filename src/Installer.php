<?php

declare(strict_types=1);

namespace SyncCal;

/**
 * First-run setup: writes config.php, creates the tables, the first calendar and the admin login.
 * Used by the web installer (/install) and bin/install.php.
 */
final class Installer
{
    /**
     * @param array<string,mixed> $in app_url, db{}, business, timezone, admin_name, admin_email, admin_password
     * @return array{config:string, written:bool}
     */
    public static function run(array $in, ?string $configPath = null): array
    {
        $configPath ??= App::configPath();
        $config = [
            'app_url' => rtrim((string) $in['app_url'], '/'),
            'app_key' => Crypto::generateKey(),
            'cron_key' => Crypto::token(18),
            'debug' => false,
            'db' => $in['db'],
            'mail' => [
                'transport' => 'mail',
                'from_email' => (string) ($in['from_email'] ?? ''),
                'from_name' => (string) ($in['business'] ?? 'SyncCal'),
                'smtp' => ['host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'password' => ''],
            ],
            'google' => ['client_id' => '', 'client_secret' => ''],
            'microsoft' => ['client_id' => '', 'client_secret' => '', 'tenant' => 'common'],
        ];

        $email = strtolower(trim((string) $in['admin_email']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Enter a valid admin email.');
        }
        if (strlen((string) $in['admin_password']) < 8) {
            throw new \InvalidArgumentException('Admin password must be at least 8 characters.');
        }
        if (!filter_var($config['app_url'], FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Enter the full site address, e.g. https://book.example.com');
        }

        App::boot($config);
        $db = App::db(); // throws if DB credentials are wrong
        Schema::migrate($db);
        if ((int) $db->value('SELECT COUNT(*) FROM users') > 0) {
            throw new \RuntimeException('This database already has SyncCal users. Use a fresh database, or restore your old config.php.');
        }
        $db->transaction(function (Database $db) use ($in, $email) {
            $ws = Workspaces::create($db, trim((string) $in['business']) ?: 'My Calendar', (string) $in['timezone'], null, $email);
            Workspaces::createUser($db, (int) $ws['id'], $email, trim((string) $in['admin_name']) ?: 'Admin', (string) $in['admin_password'], 'super');
        });

        $php = "<?php\n\n// SyncCal configuration. Keep this file private; app_key encrypts stored calendar passwords and tokens.\n// If you lose app_key, connected calendars must be reconnected.\n\nreturn " . self::export($config) . ";\n";
        $written = @file_put_contents($configPath, $php, LOCK_EX) !== false;
        if ($written) {
            @chmod($configPath, 0640);
        }
        return ['config' => $php, 'written' => $written];
    }

    private static function export(mixed $v, int $indent = 0): string
    {
        if (!is_array($v)) {
            return var_export($v, true);
        }
        $pad = str_repeat('    ', $indent + 1);
        $out = "[\n";
        foreach ($v as $k => $item) {
            $out .= $pad . var_export($k, true) . ' => ' . self::export($item, $indent + 1) . ",\n";
        }
        return $out . str_repeat('    ', $indent) . ']';
    }
}
