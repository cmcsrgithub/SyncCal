<?php

declare(strict_types=1);

use SyncCal\Calendar\RRule;

$ny = new DateTimeZone('America/New_York');
$dates = static fn (array $list) => array_map(static fn ($d) => $d->format('Y-m-d H:i'), $list);

return [
    'weekly on Mon/Wed with COUNT' => function () use ($ny, $dates) {
        $start = new DateTimeImmutable('2026-11-02 10:00', $ny); // Monday
        $out = RRule::expand('FREQ=WEEKLY;BYDAY=MO,WE;COUNT=5', $start, $start, $start->modify('+1 year'));
        assert_eq(['2026-11-02 10:00', '2026-11-04 10:00', '2026-11-09 10:00', '2026-11-11 10:00', '2026-11-16 10:00'], $dates($out));
    },
    'daily with UNTIL keeps local time across DST' => function () use ($ny) {
        $start = new DateTimeImmutable('2026-10-30 09:00', $ny);
        $out = RRule::expand('FREQ=DAILY;UNTIL=20261103T235959Z', $start, $start, $start->modify('+1 month'));
        assert_eq(5, count($out));
        foreach ($out as $d) {
            assert_eq('09:00', $d->format('H:i'), 'local wall time');
        }
        assert_eq(13, (int) $out[0]->setTimezone(new DateTimeZone('UTC'))->format('G'), 'EDT offset');
        assert_eq(14, (int) $out[4]->setTimezone(new DateTimeZone('UTC'))->format('G'), 'EST offset');
    },
    'monthly second Tuesday and last Friday' => function () use ($ny, $dates) {
        $start = new DateTimeImmutable('2026-01-13 18:00', $ny);
        $out = RRule::expand('FREQ=MONTHLY;BYDAY=2TU', $start, $start, new DateTimeImmutable('2026-04-30', $ny));
        assert_eq(['2026-01-13 18:00', '2026-02-10 18:00', '2026-03-10 18:00', '2026-04-14 18:00'], $dates($out));
        $start = new DateTimeImmutable('2026-01-30 12:00', $ny);
        $out = RRule::expand('FREQ=MONTHLY;BYDAY=-1FR;COUNT=3', $start, $start, $start->modify('+1 year'));
        assert_eq(['2026-01-30 12:00', '2026-02-27 12:00', '2026-03-27 12:00'], $dates($out));
    },
    'monthly on the 31st skips short months' => function () use ($ny, $dates) {
        $start = new DateTimeImmutable('2026-01-31 08:00', $ny);
        $out = RRule::expand('FREQ=MONTHLY;COUNT=3', $start, $start, $start->modify('+2 years'));
        assert_eq(['2026-01-31 08:00', '2026-03-31 08:00', '2026-05-31 08:00'], $dates($out));
    },
    'yearly birthday and interval' => function () use ($ny, $dates) {
        $start = new DateTimeImmutable('2020-06-15 00:00', $ny);
        $out = RRule::expand('FREQ=YEARLY;INTERVAL=2', $start, new DateTimeImmutable('2025-01-01', $ny), new DateTimeImmutable('2029-01-01', $ny));
        assert_eq(['2026-06-15 00:00', '2028-06-15 00:00'], $dates($out));
    },
    'old daily series jumps straight to the window' => function () use ($ny) {
        $start = new DateTimeImmutable('2001-01-01 07:00', $ny);
        $win = new DateTimeImmutable('2026-11-20 00:00', $ny);
        $out = RRule::expand('FREQ=DAILY', $start, $win, $win->modify('+3 days'));
        assert_eq(3, count($out));
        assert_eq('2026-11-20 07:00', $out[0]->format('Y-m-d H:i'));
    },
    'excluded instances are skipped' => function () use ($ny, $dates) {
        $start = new DateTimeImmutable('2026-11-02 10:00', $ny);
        $ex = [(new DateTimeImmutable('2026-11-03 10:00', $ny))->getTimestamp() => true];
        $out = RRule::expand('FREQ=DAILY;COUNT=3', $start, $start, $start->modify('+1 month'), $ex);
        assert_eq(['2026-11-02 10:00', '2026-11-04 10:00'], $dates($out));
    },
];
