<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Parses iCalendar data (CalDAV responses, published .ics feeds) into busy intervals.
 */
final class IcsParser
{
    /** Common Windows zone names that Outlook/Exchange put in TZID. */
    private const WINDOWS_TZ = [
        'Eastern Standard Time' => 'America/New_York',
        'Central Standard Time' => 'America/Chicago',
        'Mountain Standard Time' => 'America/Denver',
        'US Mountain Standard Time' => 'America/Phoenix',
        'Pacific Standard Time' => 'America/Los_Angeles',
        'Alaskan Standard Time' => 'America/Anchorage',
        'Hawaiian Standard Time' => 'Pacific/Honolulu',
        'Atlantic Standard Time' => 'America/Halifax',
        'SA Pacific Standard Time' => 'America/Bogota',
        'Jamaica Standard Time' => 'America/Jamaica',
        'Canada Central Standard Time' => 'America/Regina',
        'Mexico Standard Time' => 'America/Mexico_City',
        'GMT Standard Time' => 'Europe/London',
        'Greenwich Standard Time' => 'Atlantic/Reykjavik',
        'W. Europe Standard Time' => 'Europe/Berlin',
        'Romance Standard Time' => 'Europe/Paris',
        'Central Europe Standard Time' => 'Europe/Budapest',
        'E. Europe Standard Time' => 'Europe/Chisinau',
        'GTB Standard Time' => 'Europe/Bucharest',
        'FLE Standard Time' => 'Europe/Kiev',
        'Russian Standard Time' => 'Europe/Moscow',
        'South Africa Standard Time' => 'Africa/Johannesburg',
        'Arabian Standard Time' => 'Asia/Dubai',
        'India Standard Time' => 'Asia/Kolkata',
        'China Standard Time' => 'Asia/Shanghai',
        'Singapore Standard Time' => 'Asia/Singapore',
        'Tokyo Standard Time' => 'Asia/Tokyo',
        'AUS Eastern Standard Time' => 'Australia/Sydney',
        'New Zealand Standard Time' => 'Pacific/Auckland',
        'E. South America Standard Time' => 'America/Sao_Paulo',
        'UTC' => 'UTC',
    ];

    /**
     * @return list<array<string,list<array{params:array<string,string>,value:string}>>>
     */
    public static function events(string $ics): array
    {
        $ics = preg_replace("/\r?\n[ \t]/", '', $ics) ?? '';
        $events = [];
        $stack = [];
        $current = null;
        foreach (preg_split("/\r?\n/", $ics) ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, 'BEGIN:')) {
                $comp = strtoupper(trim(substr($line, 6)));
                $stack[] = $comp;
                if ($comp === 'VEVENT') {
                    $current = [];
                }
                continue;
            }
            if (str_starts_with($line, 'END:')) {
                $comp = array_pop($stack);
                if ($comp === 'VEVENT' && $current !== null) {
                    $events[] = $current;
                    $current = null;
                }
                continue;
            }
            if ($current === null || end($stack) !== 'VEVENT') {
                continue; // skip VALARM, VTIMEZONE etc.
            }
            [$name, $params, $value] = self::parseLine($line);
            if ($name !== '') {
                $current[$name][] = ['params' => $params, 'value' => $value];
            }
        }
        return $events;
    }

    /** @return array{string, array<string,string>, string} */
    private static function parseLine(string $line): array
    {
        $inQuote = false;
        $colon = -1;
        $len = strlen($line);
        for ($i = 0; $i < $len; $i++) {
            if ($line[$i] === '"') {
                $inQuote = !$inQuote;
            } elseif ($line[$i] === ':' && !$inQuote) {
                $colon = $i;
                break;
            }
        }
        if ($colon < 0) {
            return ['', [], ''];
        }
        $head = substr($line, 0, $colon);
        $value = substr($line, $colon + 1);
        $parts = str_getcsv($head, ';', '"', '');
        $name = strtoupper((string) array_shift($parts));
        $params = [];
        foreach ($parts as $p) {
            [$k, $v] = array_pad(explode('=', (string) $p, 2), 2, '');
            $params[strtoupper($k)] = trim($v, '"');
        }
        return [$name, $params, $value];
    }

    public static function zone(?string $tzid, DateTimeZone $fallback): DateTimeZone
    {
        if ($tzid === null || $tzid === '') {
            return $fallback;
        }
        $tzid = trim($tzid, '"');
        if (isset(self::WINDOWS_TZ[$tzid])) {
            return new DateTimeZone(self::WINDOWS_TZ[$tzid]);
        }
        // Some servers prefix with a path, e.g. "/mozilla.org/20050126_1/America/New_York".
        if (preg_match('#([A-Za-z]+/[A-Za-z_\-]+(?:/[A-Za-z_\-]+)?)$#', $tzid, $m) && valid_timezone($m[1])) {
            return new DateTimeZone($m[1]);
        }
        return valid_timezone($tzid) ? new DateTimeZone($tzid) : $fallback;
    }

    /** @param array{params:array<string,string>,value:string} $prop */
    public static function parseDate(array $prop, DateTimeZone $floating): array
    {
        $v = trim($prop['value']);
        $allDay = ($prop['params']['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $v) === 1;
        if ($allDay) {
            return ['dt' => new DateTimeImmutable(substr($v, 0, 8) . 'T000000', $floating), 'allDay' => true];
        }
        if (str_ends_with($v, 'Z')) {
            return ['dt' => new DateTimeImmutable(rtrim($v, 'Z'), new DateTimeZone('UTC')), 'allDay' => false];
        }
        return ['dt' => new DateTimeImmutable($v, self::zone($prop['params']['TZID'] ?? null, $floating)), 'allDay' => false];
    }

    /**
     * Busy intervals (unix timestamps) overlapping [$from, $to).
     * @return list<array{int,int}>
     */
    public static function busyIntervals(string $ics, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeZone $floating): array
    {
        $events = self::events($ics);
        $overridden = [];
        foreach ($events as $ev) {
            if (isset($ev['RECURRENCE-ID'], $ev['UID'])) {
                $rid = self::parseDate($ev['RECURRENCE-ID'][0], $floating)['dt'];
                $overridden[$ev['UID'][0]['value']][$rid->getTimestamp()] = true;
            }
        }

        $out = [];
        foreach ($events as $ev) {
            if (!isset($ev['DTSTART'])) {
                continue;
            }
            if (strtoupper($ev['TRANSP'][0]['value'] ?? '') === 'TRANSPARENT'
                || strtoupper($ev['STATUS'][0]['value'] ?? '') === 'CANCELLED') {
                continue;
            }
            ['dt' => $start, 'allDay' => $allDay] = self::parseDate($ev['DTSTART'][0], $floating);
            if (isset($ev['DTEND'])) {
                $end = self::parseDate($ev['DTEND'][0], $floating)['dt'];
            } elseif (isset($ev['DURATION'])) {
                $end = self::addDuration($start, $ev['DURATION'][0]['value']);
            } else {
                $end = $allDay ? $start->modify('+1 day') : $start;
            }
            $length = $end->getTimestamp() - $start->getTimestamp();
            if ($length <= 0) {
                continue;
            }

            $starts = [$start];
            if (isset($ev['RRULE']) && !isset($ev['RECURRENCE-ID'])) {
                $exclude = $overridden[$ev['UID'][0]['value'] ?? ''] ?? [];
                foreach ($ev['EXDATE'] ?? [] as $ex) {
                    foreach (explode(',', $ex['value']) as $exVal) {
                        $exDt = self::parseDate(['params' => $ex['params'], 'value' => $exVal], $start->getTimezone())['dt'];
                        $exclude[$exDt->getTimestamp()] = true;
                    }
                }
                $starts = RRule::expand($ev['RRULE'][0]['value'], $start, $from->modify("-$length seconds"), $to, $exclude);
            }

            foreach ($starts as $s) {
                $sTs = $s->getTimestamp();
                // Re-derive the end in local wall time so all-day/long events stay correct across DST.
                $eTs = $allDay ? $s->modify('+' . (int) round($length / 86400) . ' days')->getTimestamp() : $sTs + $length;
                if ($eTs > $from->getTimestamp() && $sTs < $to->getTimestamp()) {
                    $out[] = [$sTs, $eTs];
                }
            }
        }
        return $out;
    }

    private static function addDuration(DateTimeImmutable $start, string $duration): DateTimeImmutable
    {
        $neg = str_starts_with($duration, '-');
        $duration = ltrim($duration, '+-');
        try {
            $interval = new DateInterval($duration);
        } catch (\Exception) {
            return $start;
        }
        return $neg ? $start->sub($interval) : $start->add($interval);
    }
}
