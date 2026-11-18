<?php

declare(strict_types=1);

namespace SyncCal\Controllers;

use SyncCal\App;
use SyncCal\Http\Request;
use SyncCal\Http\Response;
use SyncCal\Installer;
use SyncCal\View;

final class InstallController
{
    private static function guessUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = preg_replace('#/install/?$#', '', $path) ?? '';
        return ($https ? 'https' : 'http') . '://' . $host . rtrim($path, '/');
    }

    /** @return list<string> */
    private static function checks(): array
    {
        $problems = [];
        foreach (['pdo', 'curl', 'openssl', 'sodium', 'mbstring', 'dom', 'json'] as $ext) {
            if (!extension_loaded($ext)) {
                $problems[] = "PHP extension \"$ext\" is not enabled (cPanel → Select PHP Version → Extensions).";
            }
        }
        if (!extension_loaded('pdo_mysql') && !extension_loaded('pdo_sqlite')) {
            $problems[] = 'Enable pdo_mysql (recommended) or pdo_sqlite.';
        }
        if (!is_writable(SYNCCAL_ROOT . '/storage')) {
            $problems[] = 'The storage/ folder must be writable (set permissions to 755 or 775).';
        }
        return $problems;
    }

    public function form(Request $r): Response
    {
        if (App::installed()) {
            return Response::redirect(url('admin'));
        }
        return new Response(View::render('install', [
            'values' => ['app_url' => self::guessUrl(), 'driver' => extension_loaded('pdo_mysql') ? 'mysql' : 'sqlite', 'host' => 'localhost', 'port' => '3306', 'timezone' => 'America/New_York'],
            'error' => null,
            'problems' => self::checks(),
            'manualConfig' => null,
        ]));
    }

    public function submit(Request $r): Response
    {
        if (App::installed()) {
            return Response::redirect(url('admin'));
        }
        $v = $r->post;
        $driver = ($v['driver'] ?? '') === 'sqlite' ? 'sqlite' : 'mysql';
        $db = $driver === 'sqlite'
            ? ['driver' => 'sqlite', 'path' => SYNCCAL_ROOT . '/storage/synccal.sqlite']
            : ['driver' => 'mysql', 'host' => trim((string) ($v['host'] ?? 'localhost')), 'port' => (int) ($v['port'] ?? 3306),
               'database' => trim((string) ($v['database'] ?? '')), 'username' => trim((string) ($v['username'] ?? '')), 'password' => (string) ($v['password'] ?? '')];
        try {
            $result = Installer::run([
                'app_url' => (string) ($v['app_url'] ?? ''),
                'db' => $db,
                'business' => (string) ($v['business'] ?? ''),
                'timezone' => (string) ($v['timezone'] ?? 'UTC'),
                'admin_name' => (string) ($v['admin_name'] ?? ''),
                'admin_email' => (string) ($v['admin_email'] ?? ''),
                'admin_password' => (string) ($v['admin_password'] ?? ''),
                'from_email' => (string) ($v['admin_email'] ?? ''),
            ]);
        } catch (\Throwable $e) {
            $msg = $e instanceof \PDOException ? 'Database connection failed: ' . $e->getMessage() : $e->getMessage();
            unset($v['password'], $v['admin_password']);
            return new Response(View::render('install', ['values' => $v, 'error' => $msg, 'problems' => self::checks(), 'manualConfig' => null]), 422);
        }
        if (!$result['written']) {
            return new Response(View::render('install', ['values' => $v, 'error' => null, 'problems' => [], 'manualConfig' => $result['config']]));
        }
        return Response::redirect(rtrim((string) $v['app_url'], '/') . '/admin/login?installed=1', 303);
    }
}
