<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Practical RFC 5545 RRULE expander covering what real calendars emit:
 * FREQ DAILY/WEEKLY/MONTHLY/YEARLY with INTERVAL, COUNT, UNTIL, BYDAY (incl. 2TU / -1FR),
 * BYMONTHDAY and BYMONTH. Expansion happens in the event's own timezone so DST is respected.
 */
final class RRule
{
    private const DAYS = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];

    /**
     * @param array<int,bool> $excludeTs  occurrence start timestamps to skip (EXDATE / overridden instances)
     * @return list<DateTimeImmutable>
     */
    public static function expand(
        string $rule,
        DateTimeImmutable $dtstart,
        DateTimeImmutable $winStart,
        DateTimeImmutable $winEnd,
        array $excludeTs = [],
        int $max = 1000,
    ): array {
        $r = [];
        foreach (explode(';', strtoupper(trim($rule))) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
            if ($k !== '') {
                $r[$k] = $v;
            }
        }
        $freq = $r['FREQ'] ?? '';
        if (!in_array($freq, ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)) {
            return [];
        }
        $interval = max(1, (int) ($r['INTERVAL'] ?? 1));
        $count = isset($r['COUNT']) ? (int) $r['COUNT'] : null;
        $until = isset($r['UNTIL']) ? self::parseUntil($r['UNTIL'], $dtstart->getTimezone()) : null;

        $byDay = [];
        foreach (array_filter(explode(',', $r['BYDAY'] ?? '')) as $d) {
            if (preg_match('/^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/', $d, $m)) {
                $byDay[] = ['n' => (int) ($m[1] ?? 0), 'wd' => self::DAYS[$m[2]]];
            }
        }
        $byMonthDay = array_map('intval', array_filter(explode(',', $r['BYMONTHDAY'] ?? ''), 'strlen'));
        $byMonth = array_map('intval', array_filter(explode(',', $r['BYMONTH'] ?? ''), 'strlen'));

        // Without COUNT we can jump close to the window instead of walking from DTSTART.
        $k = 0;
        if ($count === null && $winStart > $dtstart) {
            $diff = $dtstart->diff($winStart);
            $periods = match ($freq) {
                'DAILY' => intdiv((int) $diff->days, $interval),
                'WEEKLY' => intdiv(intdiv((int) $diff->days, 7), $interval),
                'MONTHLY' => intdiv($diff->y * 12 + $diff->m, $interval),
                'YEARLY' => intdiv($diff->y, $interval),
            };
            $k = max(0, $periods - 1);
        }

        $out = [];
        $n = 0;
        for ($i = 0; $i < 3000; $i++, $k++) {
            $offset = $k * $interval;
            [$periodStart, $cands] = self::candidates($freq, $offset, $dtstart, $byDay, $byMonthDay, $byMonth);
            if ($periodStart > $winEnd && ($until === null || $periodStart > $until)) {
                break;
            }
            usort($cands, static fn ($a, $b) => $a <=> $b);
            foreach ($cands as $c) {
                if ($c < $dtstart) {
                    continue;
                }
                if ($until !== null && $c > $until) {
                    break 2;
                }
                if ($count !== null && $n >= $count) {
                    break 2;
                }
                $n++;
                if ($c > $winEnd) {
                    break 2;
                }
                if ($c >= $winStart && !isset($excludeTs[$c->getTimestamp()])) {
                    $out[] = $c;
                    if (count($out) >= $max) {
                        break 2;
                    }
                }
            }
        }
        return $out;
    }

    /**
     * @param list<array{n:int,wd:int}> $byDay
     * @param list<int> $byMonthDay
     * @param list<int> $byMonth
     * @return array{DateTimeImmutable, list<DateTimeImmutable>}
     */
    private static function candidates(string $freq, int $offset, DateTimeImmutable $dtstart, array $byDay, array $byMonthDay, array $byMonth): array
    {
        switch ($freq) {
            case 'DAILY':
                $d = $dtstart->modify("+$offset days");
                $ok = (!$byMonth || in_array((int) $d->format('n'), $byMonth, true))
                    && (!$byDay || in_array((int) $d->format('N'), array_column($byDay, 'wd'), true))
                    && (!$byMonthDay || in_array((int) $d->format('j'), $byMonthDay, true));
                return [$d, $ok ? [$d] : []];

            case 'WEEKLY':
                $weekStart = $dtstart->modify('-' . ((int) $dtstart->format('N') - 1) . ' days')->modify('+' . ($offset * 7) . ' days');
                $days = $byDay ? array_unique(array_column($byDay, 'wd')) : [(int) $dtstart->format('N')];
                $out = [];
                foreach ($days as $wd) {
                    $d = $weekStart->modify('+' . ($wd - 1) . ' days');
                    if (!$byMonth || in_array((int) $d->format('n'), $byMonth, true)) {
                        $out[] = $d;
                    }
                }
                return [$weekStart, $out];

            case 'MONTHLY':
                $base = $dtstart->setDate((int) $dtstart->format('Y'), (int) $dtstart->format('n'), 1)->modify("+$offset months");
                if ($byMonth && !in_array((int) $base->format('n'), $byMonth, true)) {
                    return [$base, []];
                }
                return [$base, self::monthCandidates($base, $dtstart, $byDay, $byMonthDay)];

            default: // YEARLY
                $year = (int) $dtstart->format('Y') + $offset;
                $base = $dtstart->setDate($year, 1, 1);
                $months = $byMonth ?: [(int) $dtstart->format('n')];
                $out = [];
                foreach ($months as $m) {
                    $monthBase = $dtstart->setDate($year, $m, 1);
                    if ($byDay || $byMonthDay) {
                        array_push($out, ...self::monthCandidates($monthBase, $dtstart, $byDay, $byMonthDay));
                    } elseif ((int) $dtstart->format('j') <= (int) $monthBase->format('t')) {
                        $out[] = $dtstart->setDate($year, $m, (int) $dtstart->format('j'));
                    }
                }
                return [$base, $out];
        }
    }

    /**
     * @param list<array{n:int,wd:int}> $byDay
     * @param list<int> $byMonthDay
     * @return list<DateTimeImmutable>
     */
    private static function monthCandidates(DateTimeImmutable $monthBase, DateTimeImmutable $dtstart, array $byDay, array $byMonthDay): array
    {
        $y = (int) $monthBase->format('Y');
        $m = (int) $monthBase->format('n');
        $dim = (int) $monthBase->format('t');
        $days = [];

        if ($byDay) {
            foreach ($byDay as ['n' => $nth, 'wd' => $wd]) {
                $matches = [];
                for ($d = 1; $d <= $dim; $d++) {
                    if ((int) $monthBase->setDate($y, $m, $d)->format('N') === $wd) {
                        $matches[] = $d;
                    }
                }
                if ($nth === 0) {
                    array_push($days, ...$matches);
                } elseif ($nth > 0 && isset($matches[$nth - 1])) {
                    $days[] = $matches[$nth - 1];
                } elseif ($nth < 0 && isset($matches[count($matches) + $nth])) {
                    $days[] = $matches[count($matches) + $nth];
                }
            }
            if ($byMonthDay) {
                $resolved = array_map(static fn ($md) => $md < 0 ? $dim + $md + 1 : $md, $byMonthDay);
                $days = array_values(array_intersect($days, $resolved));
            }
        } elseif ($byMonthDay) {
            foreach ($byMonthDay as $md) {
                $d = $md < 0 ? $dim + $md + 1 : $md;
                if ($d >= 1 && $d <= $dim) {
                    $days[] = $d;
                }
            }
        } else {
            $d = (int) $dtstart->format('j');
            if ($d <= $dim) {
                $days[] = $d;
            }
        }

        return array_map(static fn (int $d) => $monthBase->setDate($y, $m, $d), array_values(array_unique($days)));
    }

    private static function parseUntil(string $v, DateTimeZone $tz): DateTimeImmutable
    {
        if (preg_match('/^\d{8}$/', $v)) {
            return (new DateTimeImmutable($v, $tz))->setTime(23, 59, 59);
        }
        if (str_ends_with($v, 'Z')) {
            return (new DateTimeImmutable(rtrim($v, 'Z'), new DateTimeZone('UTC')));
        }
        return new DateTimeImmutable($v, $tz);
    }
}
