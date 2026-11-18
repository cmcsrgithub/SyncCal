<?php

declare(strict_types=1);

namespace SyncCal;

/**
 * Tiny service locator. Holds the loaded config and the shared database connection.
 */
final class App
{
    /** @var array<string,mixed> */
    public static array $config = [];
    private static ?Database $db = null;

    public static function configPath(): string
    {
        return getenv('SYNCCAL_CONFIG') ?: SYNCCAL_ROOT . '/config.php';
    }

    public static function installed(): bool
    {
        return is_file(self::configPath());
    }

    public static function boot(?array $config = null): void
    {
        if ($config === null) {
            $config = self::installed() ? require self::configPath() : [];
        }
        self::$config = $config;
        self::$db = null;
    }

    public static function db(): Database
    {
        if (self::$db === null) {
            self::$db = new Database(self::$config['db'] ?? []);
        }
        return self::$db;
    }

    public static function setDb(Database $db): void
    {
        self::$db = $db;
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        $value = self::$config;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }
}
