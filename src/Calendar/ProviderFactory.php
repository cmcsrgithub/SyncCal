<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

final class ProviderFactory
{
    public const LABELS = [
        'google' => 'Google Calendar',
        'microsoft' => 'Outlook / Microsoft 365',
        'caldav' => 'CalDAV',
        'ics' => 'ICS feed (read-only)',
    ];

    /** @var (callable(array):CalendarProvider)|null  Test hook. */
    public static $override = null;

    /** @param array<string,mixed> $account */
    public static function make(array $account): CalendarProvider
    {
        if (self::$override !== null) {
            return (self::$override)($account);
        }
        return match ($account['provider']) {
            'google' => new GoogleProvider($account),
            'microsoft' => new MicrosoftProvider($account),
            'caldav' => new CalDavProvider($account),
            'ics' => new IcsFeedProvider($account),
            default => throw new \InvalidArgumentException('Unknown calendar provider: ' . $account['provider']),
        };
    }
}
