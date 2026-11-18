<?php

declare(strict_types=1);

use SyncCal\App;
use SyncCal\Booking\Availability;
use SyncCal\Calendar\BusyService;

$svc = static fn () => new Availability(App::db(), new BusyService(App::db()));
// Thursday 2026-11-19 08:00 New York = 13:00 UTC
$now = utc('2026-11-19 13:00');

return [
    'weekly hours produce slots in host timezone' => function () use ($svc, $now) {
        [, $et] = seed(['min_notice_min' => 0, 'duration_min' => 60, 'slot_interval_min' => 60]);
        $slots = $svc()->slots($et, utc('2026-11-19 00:00'), utc('2026-11-20 05:00'), false, $now);
        // 9am–5pm New York (EST, UTC-5) = 14:00–22:00 UTC → starts 14..21
        assert_eq(8, count($slots));
        assert_eq('2026-11-19T14:00:00Z', $slots[0]);
        assert_eq('2026-11-19T21:00:00Z', $slots[7]);
    },
    'weekends closed by default' => function () use ($svc, $now) {
        [, $et] = seed(['min_notice_min' => 0]);
        $slots = $svc()->slots($et, utc('2026-11-21 05:00'), utc('2026-11-23 05:00'), false, $now);
        assert_eq([], $slots);
    },
    'minimum notice and max days ahead' => function () use ($svc, $now) {
        [, $et] = seed(['min_notice_min' => 180, 'max_days_ahead' => 1, 'duration_min' => 60, 'slot_interval_min' => 60]);
        $slots = $svc()->slots($et, utc('2026-11-19 00:00'), utc('2026-11-25 00:00'), false, $now);
        assert_eq('2026-11-19T16:00:00Z', $slots[0], 'first slot is 3h after now');
        assert_true(end($slots) <= '2026-11-20T13:00:00Z', 'nothing beyond 1 day');
    },
    'busy time from calendars and buffers remove slots' => function () use ($svc, $now) {
        [$ws, $et] = seed(['min_notice_min' => 0, 'duration_min' => 30, 'slot_interval_min' => 30, 'buffer_after_min' => 15]);
        fake_account((int) $ws['id'], [['2026-11-19 15:00', '2026-11-19 16:00']]);
        $slots = $svc()->slots($et, utc('2026-11-19 14:00'), utc('2026-11-19 17:00'), false, $now);
        // 14:00 ok? 14:00-14:30 +15 buffer = 14:45 < 15:00 ok. 14:30-15:00+15 overlaps. 15:00,15:30 busy. 16:00 ok.
        assert_eq(['2026-11-19T14:00:00Z', '2026-11-19T16:00:00Z', '2026-11-19T16:30:00Z'], $slots);
    },
    'date overrides close or change a day' => function () use ($svc, $now) {
        [, $et] = seed(['min_notice_min' => 0, 'duration_min' => 60, 'slot_interval_min' => 60]);
        App::db()->insert('date_overrides', ['event_type_id' => $et['id'], 'date' => '2026-11-19', 'intervals' => '[]']);
        App::db()->insert('date_overrides', ['event_type_id' => $et['id'], 'date' => '2026-11-21', 'intervals' => '[["10:00","12:00"]]']);
        $slots = $svc()->slots($et, utc('2026-11-19 05:00'), utc('2026-11-22 05:00'), false, $now);
        $days = array_unique(array_map(static fn ($s) => substr($s, 0, 10), $slots));
        assert_eq(['2026-11-20', '2026-11-21'], array_values($days));
        assert_eq(['2026-11-21T15:00:00Z', '2026-11-21T16:00:00Z'], array_values(array_filter($slots, static fn ($s) => str_starts_with($s, '2026-11-21'))));
    },
    'daily limit' => function () use ($svc, $now) {
        [$ws, $et] = seed(['min_notice_min' => 0, 'daily_limit' => 1, 'duration_min' => 60, 'slot_interval_min' => 60]);
        App::db()->insert('bookings', [
            'uid' => 'x', 'workspace_id' => $ws['id'], 'event_type_id' => $et['id'], 'title' => 't',
            'start_utc' => '2026-11-20 14:00:00', 'end_utc' => '2026-11-20 15:00:00', 'invitee_name' => 'A', 'invitee_email' => 'a@b.c',
            'status' => 'confirmed', 'cancel_token' => 'tok', 'created_at' => '2026-11-18 00:00:00',
        ]);
        $slots = $svc()->slots($et, utc('2026-11-20 05:00'), utc('2026-11-21 05:00'), false, $now);
        assert_eq([], $slots);
    },
    'DST change keeps 9am local' => function () use ($svc) {
        [, $et] = seed(['min_notice_min' => 0, 'duration_min' => 60, 'slot_interval_min' => 60, 'max_days_ahead' => 365]);
        $now = utc('2027-03-01 00:00');
        $before = $svc()->slots($et, utc('2027-03-12 05:00'), utc('2027-03-13 05:00'), false, $now); // Fri, EST
        $after = $svc()->slots($et, utc('2027-03-15 04:00'), utc('2027-03-16 04:00'), false, $now);  // Mon, EDT
        assert_eq('2027-03-12T14:00:00Z', $before[0]);
        assert_eq('2027-03-15T13:00:00Z', $after[0]);
    },
    'busy cache avoids repeat provider calls' => function () use ($svc, $now) {
        [$ws, $et] = seed(['min_notice_min' => 0]);
        [, $fake] = fake_account((int) $ws['id'], []);
        $svc()->slots($et, utc('2026-11-19 14:00'), utc('2026-11-19 20:00'), false, $now);
        $svc()->slots($et, utc('2026-11-19 14:00'), utc('2026-11-19 20:00'), false, $now);
        assert_eq(1, $fake->busyCalls);
        $svc()->slots($et, utc('2026-11-19 14:00'), utc('2026-11-19 20:00'), true, $now);
        assert_eq(2, $fake->busyCalls, 'fresh bypasses cache');
    },
    'failing calendar is flagged but does not break booking page' => function () use ($svc, $now) {
        [$ws, $et] = seed(['min_notice_min' => 0]);
        fake_account((int) $ws['id'], []);
        SyncCal\Calendar\ProviderFactory::$override = static fn () => throw new RuntimeException('token revoked');
        $slots = $svc()->slots($et, utc('2026-11-19 14:00'), utc('2026-11-19 20:00'), false, $now);
        assert_true(count($slots) > 0);
        assert_eq('error', App::db()->value('SELECT status FROM calendar_accounts'));
    },
    'interval parser' => function () {
        assert_eq([['09:00', '12:00'], ['13:00', '17:30']], Availability::parseIntervals('13:00-17:30, 9:00 - 12:00'));
        assert_eq([], Availability::parseIntervals('closed'));
        assert_throws(static fn () => Availability::parseIntervals('5pm-9am'), 'valid');
        assert_throws(static fn () => Availability::parseIntervals('17:00-09:00'), 'end after');
    },
];
