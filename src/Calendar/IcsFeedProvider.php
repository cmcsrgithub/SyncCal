<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use SyncCal\Http\HttpClient;

/**
 * Read-only "secret iCal address" / published calendar feed. Works with almost any service
 * (Google, Outlook, Yahoo, Apple, Airbnb, Booking.com, school calendars...) for busy-time blocking.
 */
final class IcsFeedProvider extends BaseProvider
{
    public static function normaliseUrl(string $url): string
    {
        $url = trim($url);
        if (str_starts_with(strtolower($url), 'webcal://')) {
            $url = 'https://' . substr($url, 9);
        }
        return $url;
    }

    public function busy(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $res = HttpClient::request('GET', self::normaliseUrl((string) $this->creds['url']), ['Accept' => 'text/calendar'], null, 30);
        if ($res['status'] !== 200 || !str_contains($res['body'], 'BEGIN:VCALENDAR')) {
            throw new \RuntimeException("Calendar feed could not be read (HTTP {$res['status']}).");
        }
        $tz = new DateTimeZone((string) ($this->creds['timezone'] ?? 'UTC'));
        return IcsParser::busyIntervals($res['body'], $from, $to, $tz);
    }

    public function listCalendars(): array
    {
        return [['id' => 'feed', 'name' => 'Calendar feed', 'writable' => false]];
    }

    public function canWrite(): bool
    {
        return false;
    }

    public function createEvent(array $event): array
    {
        throw new \LogicException('ICS feeds are read-only.');
    }

    public function deleteEvent(string $externalId): void
    {
    }
}
