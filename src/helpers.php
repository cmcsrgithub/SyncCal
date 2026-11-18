<?php

declare(strict_types=1);

use SyncCal\App;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Absolute URL for an app path, honouring installs in a sub-folder. */
function url(string $path = ''): string
{
    $base = rtrim((string) App::config('app_url', ''), '/');
    return $base . '/' . ltrim($path, '/');
}

function base_path(): string
{
    $path = parse_url((string) App::config('app_url', ''), PHP_URL_PATH) ?: '';
    return rtrim($path, '/');
}

function utc_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('UTC'));
}

function db_time(DateTimeInterface $dt): string
{
    return (new DateTimeImmutable('@' . $dt->getTimestamp()))->format('Y-m-d H:i:s');
}

function from_db_time(string $value): DateTimeImmutable
{
    return new DateTimeImmutable($value, new DateTimeZone('UTC'));
}

function iso_utc(DateTimeInterface|int $dt): string
{
    $ts = is_int($dt) ? $dt : $dt->getTimestamp();
    return gmdate('Y-m-d\TH:i:s\Z', $ts);
}

function valid_timezone(?string $tz): bool
{
    return $tz !== null && $tz !== '' && in_array($tz, DateTimeZone::listIdentifiers(), true);
}

function slugify(string $text): string
{
    $text = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text) ?? '', '-'));
    return $text === '' ? 'item' : substr($text, 0, 60);
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function log_line(string $file, string $message): void
{
    $dir = SYNCCAL_ROOT . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/' . $file, '[' . gmdate('c') . '] ' . $message . "\n", FILE_APPEND | LOCK_EX);
}

/** Format a UTC instant in a timezone for humans. */
function fmt_local(DateTimeInterface $dt, string $tz, string $format = 'l, F j, Y \a\t g:i A T'): string
{
    $zone = valid_timezone($tz) ? new DateTimeZone($tz) : new DateTimeZone('UTC');
    return DateTimeImmutable::createFromInterface($dt)->setTimezone($zone)->format($format);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(\SyncCal\Auth::csrfToken()) . '">';
}
