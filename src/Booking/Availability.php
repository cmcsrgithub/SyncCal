<?php

declare(strict_types=1);

namespace SyncCal\Booking;

use DateTimeImmutable;
use DateTimeZone;
use SyncCal\Calendar\BusyService;
use SyncCal\Database;

/**
 * Turns an event type's weekly hours + date overrides into bookable slots,
 * minus busy time from every connected calendar.
 */
final class Availability
{
    public function __construct(private Database $db, private BusyService $busy)
    {
    }

    public const DEFAULT_HOURS = [
        '1' => [['09:00', '17:00']], '2' => [['09:00', '17:00']], '3' => [['09:00', '17:00']],
        '4' => [['09:00', '17:00']], '5' => [['09:00', '17:00']], '6' => [], '7' => [],
    ];

    /**
     * @param array<string,mixed> $et event_types row
     * @return list<string> slot start times as ISO-8601 UTC
     */
    public function slots(array $et, DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc, bool $fresh = false, ?DateTimeImmutable $now = null): array
    {
        $now ??= utc_now();
        $tz = new DateTimeZone(valid_timezone($et['timezone']) ? $et['timezone'] : 'UTC');
        $duration = max(5, (int) $et['duration_min']);
        $step = max(5, (int) $et['slot_interval_min'] ?: $duration);
        $before = (int) $et['buffer_before_min'] * 60;
        $after = (int) $et['buffer_after_min'] * 60;

        $earliest = $now->getTimestamp() + (int) $et['min_notice_min'] * 60;
        $latest = $now->getTimestamp() + (int) $et['max_days_ahead'] * 86400;
        $fromTs = max($fromUtc->getTimestamp(), $earliest);
        $toTs = min($toUtc->getTimestamp(), $latest);
        if ($fromTs >= $toTs) {
            return [];
        }
        $from = new DateTimeImmutable("@$fromTs");
        $to = new DateTimeImmutable("@$toTs");

        $busy = $this->busy->forWorkspace((int) $et['workspace_id'], $from->modify('-1 day'), $to->modify('+1 day'), $fresh);
        usort($busy, static fn ($a, $b) => $a[0] <=> $b[0]);

        $weekly = json_decode((string) $et['weekly_hours'], true) ?: self::DEFAULT_HOURS;
        $firstDay = $from->setTimezone($tz)->setTime(0, 0);
        $lastDay = $to->setTimezone($tz)->setTime(0, 0);

        $overrides = [];
        if (!empty($et['id'])) {
            foreach ($this->db->all(
                'SELECT date, intervals FROM date_overrides WHERE event_type_id = ? AND date >= ? AND date <= ?',
                [$et['id'], $firstDay->format('Y-m-d'), $lastDay->format('Y-m-d')]
            ) as $o) {
                $overrides[$o['date']] = json_decode($o['intervals'], true) ?: [];
            }
        }

        $dailyCounts = [];
        $limit = (int) $et['daily_limit'];
        if ($limit > 0 && !empty($et['id'])) {
            foreach ($this->db->all(
                "SELECT start_utc FROM bookings WHERE event_type_id = ? AND status = 'confirmed' AND start_utc >= ? AND start_utc < ?",
                [$et['id'], db_time($firstDay), db_time($lastDay->modify('+1 day'))]
            ) as $b) {
                $d = from_db_time($b['start_utc'])->setTimezone($tz)->format('Y-m-d');
                $dailyCounts[$d] = ($dailyCounts[$d] ?? 0) + 1;
            }
        }

        $slots = [];
        for ($day = $firstDay; $day <= $lastDay; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            if ($limit > 0 && ($dailyCounts[$date] ?? 0) >= $limit) {
                continue;
            }
            $intervals = $overrides[$date] ?? ($weekly[$day->format('N')] ?? []);
            foreach ($intervals as [$s, $e]) {
                $winStart = new DateTimeImmutable("$date $s", $tz);
                $winEnd = $e === '24:00' ? $day->modify('+1 day') : new DateTimeImmutable("$date $e", $tz);
                for ($t = $winStart->getTimestamp(); $t + $duration * 60 <= $winEnd->getTimestamp(); $t += $step * 60) {
                    if ($t < $fromTs || $t >= $toTs) {
                        continue;
                    }
                    if (self::overlaps($t - $before, $t + $duration * 60 + $after, $busy)) {
                        continue;
                    }
                    $slots[] = iso_utc($t);
                }
            }
        }
        $slots = array_values(array_unique($slots));
        sort($slots);
        return $slots;
    }

    /** @param list<array{int,int}> $busy sorted by start */
    private static function overlaps(int $start, int $end, array $busy): bool
    {
        foreach ($busy as [$bs, $be]) {
            if ($bs >= $end) {
                return false;
            }
            if ($be > $start) {
                return true;
            }
        }
        return false;
    }

    /**
     * Parse "09:00-12:00, 13:00-17:00" into [["09:00","12:00"],["13:00","17:00"]].
     * @return list<array{string,string}>
     */
    public static function parseIntervals(string $text): array
    {
        $out = [];
        foreach (preg_split('/[,;]+/', $text) ?: [] as $part) {
            $part = trim($part);
            if ($part === '' || strtolower($part) === 'closed') {
                continue;
            }
            if (!preg_match('/^(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})$/', $part, $m)) {
                throw new \InvalidArgumentException("\"$part\" isn't a valid time range. Use 09:00-17:00.");
            }
            $s = sprintf('%02d:%02d', $m[1], $m[2]);
            $e = sprintf('%02d:%02d', $m[3], $m[4]);
            if ((int) $m[1] > 24 || (int) $m[3] > 24 || (int) $m[2] > 59 || (int) $m[4] > 59 || $e <= $s) {
                throw new \InvalidArgumentException("\"$part\" must end after it starts.");
            }
            $out[] = [$s, $e];
        }
        usort($out, static fn ($a, $b) => strcmp($a[0], $b[0]));
        return $out;
    }

    /** @param list<array{string,string}> $intervals */
    public static function formatIntervals(array $intervals): string
    {
        return implode(', ', array_map(static fn ($i) => $i[0] . '-' . $i[1], $intervals));
    }
}
