<?php

declare(strict_types=1);

use SyncCal\App;
use SyncCal\Booking\BookingException;
use SyncCal\Booking\BookingService;
use SyncCal\Mail\Mailer;

/** A weekday at 10:00 New York, a few days from today, as ISO UTC. */
function future_slot(int $daysAhead = 3, string $time = '10:00'): string
{
    $ny = new DateTimeZone('America/New_York');
    $d = (new DateTimeImmutable('today', $ny))->modify("+$daysAhead days");
    while ((int) $d->format('N') >= 6) {
        $d = $d->modify('+1 day');
    }
    return iso_utc(new DateTimeImmutable($d->format('Y-m-d') . " $time", $ny));
}

$input = static fn (array $o = []) => $o + [
    'start' => future_slot(), 'name' => 'Ana Traveler', 'email' => 'ana@example.com',
    'timezone' => 'Europe/Lisbon', 'answers' => ['Lisbon in May, 2 people'],
];

return [
    'books, writes to calendar, emails invitee and host' => function () use ($input) {
        [$ws, $et] = seed(['location_type' => 'google_meet']);
        [$acct, $fake] = fake_account((int) $ws['id'], []);
        App::db()->update('event_types', ['write_account_id' => $acct['id']], 'id = ?', [$et['id']]);
        $et['write_account_id'] = $acct['id'];

        $b = (new BookingService(App::db()))->book($ws, $et, $input(), '1.2.3.4');

        assert_eq('confirmed', $b['status']);
        assert_eq(1, count($fake->created));
        assert_eq('ana@example.com', $fake->created[0]['attendee_email']);
        assert_eq('google_meet', $fake->created[0]['conference']);
        assert_eq('https://meet.example/abc', $b['meeting_url']);
        assert_eq('evt_1', App::db()->value('SELECT external_event_id FROM bookings'));

        assert_eq(2, count(Mailer::$sent));
        [$guest, $host] = Mailer::$sent;
        assert_eq('ana@example.com', $guest['toEmail']);
        assert_true(str_starts_with($guest['subject'], 'Confirmed:'));
        assert_eq([], $guest['attachments'], 'Google already sent the invite, so no duplicate .ics');
        assert_eq('owner@agency.test', $host['toEmail']);
        assert_true(str_contains($host['html'], 'Lisbon in May'), 'answers shown to host');
        assert_eq('ana@example.com', $host['replyTo']);
        assert_true(str_contains($guest['html'], 'WET'), 'time shown in invitee timezone (Lisbon)');
        assert_true(str_contains($host['html'], 'EST'), 'time shown in host timezone');
    },
    'without a write calendar the invitee gets an .ics invite' => function () use ($input) {
        [$ws, $et] = seed();
        (new BookingService(App::db()))->book($ws, $et, $input());
        $guest = Mailer::$sent[0];
        assert_eq('invite.ics', $guest['attachments'][0]['filename']);
        assert_true(str_contains($guest['calendar'], 'METHOD:REQUEST'));
        assert_true(str_contains($guest['calendar'], 'ATTENDEE;CN="Ana Traveler"'));
    },
    'prevents double booking' => function () use ($input) {
        [$ws, $et] = seed();
        $svc = new BookingService(App::db());
        $svc->book($ws, $et, $input());
        assert_throws(static fn () => $svc->book($ws, $et, $input(['email' => 'bob@example.com'])), 'just taken');
        assert_eq(1, (int) App::db()->value('SELECT COUNT(*) FROM bookings'));
    },
    'rejects times outside availability or busy on a connected calendar' => function () use ($input) {
        [$ws, $et] = seed();
        $svc = new BookingService(App::db());
        assert_throws(static fn () => $svc->book($ws, $et, $input(['start' => future_slot(3, '03:00')])), 'taken');
        $slot = future_slot(4);
        fake_account((int) $ws['id'], [[str_replace(['T', 'Z'], [' ', ''], $slot), gmdate('Y-m-d H:i', strtotime($slot) + 3600)]]);
        assert_throws(static fn () => $svc->book($ws, $et, $input(['start' => $slot])), 'taken');
    },
    'validates input, required questions, phone and honeypot' => function () use ($input) {
        [$ws, $et] = seed(['questions' => json_encode([['label' => 'Destination', 'required' => true]])]);
        $svc = new BookingService(App::db());
        assert_throws(static fn () => $svc->book($ws, $et, $input(['email' => 'nope'])), 'valid email');
        assert_throws(static fn () => $svc->book($ws, $et, $input(['name' => ' '])), 'name');
        assert_throws(static fn () => $svc->book($ws, $et, $input(['answers' => ['']])), 'Destination');
        assert_throws(static fn () => $svc->book($ws, $et, $input(['website' => 'http://spam'])), 'Spam');
        App::db()->update('event_types', ['location_type' => 'phone'], 'id = ?', [$et['id']]);
        $et['location_type'] = 'phone';
        assert_throws(static fn () => $svc->book($ws, $et, $input(['phone' => 'abc'])), 'phone');
        $b = $svc->book($ws, $et, $input(['phone' => '+1 (555) 010-2000']));
        assert_eq('Phone: +1 (555) 010-2000', $b['location']);
    },
    'rate limits a single IP' => function () use ($input) {
        [$ws, $et] = seed(['slot_interval_min' => 30, 'duration_min' => 30]);
        $svc = new BookingService(App::db());
        $slots = [];
        foreach ([3, 4, 5, 6, 7, 8, 9] as $d) {
            foreach (['10:00', '11:00', '14:00'] as $t) {
                $slots[future_slot($d, $t)] = true;
            }
        }
        $slots = array_keys($slots);
        for ($i = 0; $i < 10; $i++) {
            $svc->book($ws, $et, $input(['start' => $slots[$i]]), '9.9.9.9');
        }
        assert_throws(static fn () => $svc->book($ws, $et, $input(['start' => $slots[10]]), '9.9.9.9'), 'Too many');
        $other = $svc->book($ws, $et, $input(['start' => $slots[10]]), '8.8.8.8');
        assert_eq('confirmed', $other['status'], 'other visitors unaffected');
    },
    'cancel removes the calendar event and emails a CANCEL' => function () use ($input) {
        [$ws, $et] = seed();
        [$acct, $fake] = fake_account((int) $ws['id'], [], 'caldav');
        $fake2 = new FakeProvider([], true);
        SyncCal\Calendar\ProviderFactory::$override = static fn () => $fake2;
        App::db()->update('event_types', ['write_account_id' => $acct['id']], 'id = ?', [$et['id']]);
        $et['write_account_id'] = $acct['id'];
        $svc = new BookingService(App::db());
        $b = $svc->book($ws, $et, $input());
        Mailer::$sent = [];
        $svc->cancel($b, 'Plans changed');
        assert_eq(['evt_1'], $fake2->deleted);
        assert_eq('cancelled', App::db()->value('SELECT status FROM bookings'));
        assert_true(str_starts_with(Mailer::$sent[0]['subject'], 'Cancelled:'));
        assert_eq('CANCEL', Mailer::$sent[0]['calendarMethod']);
        // the slot opens up again
        $b2 = $svc->book($ws, $et, $input(['email' => 'bob@example.com']));
        assert_eq('confirmed', $b2['status']);
    },
    'reminders go out once, 24h before' => function () {
        [$ws, $et] = seed();
        $now = utc_now();
        foreach (['soon' => '+20 hours', 'later' => '+3 days'] as $uid => $offset) {
            App::db()->insert('bookings', [
                'uid' => $uid, 'workspace_id' => $ws['id'], 'event_type_id' => $et['id'], 'title' => 'Consult',
                'start_utc' => db_time($now->modify($offset)), 'end_utc' => db_time($now->modify($offset)->modify('+30 minutes')),
                'invitee_name' => 'A', 'invitee_email' => "$uid@example.com", 'invitee_tz' => 'UTC', 'status' => 'confirmed',
                'cancel_token' => 't', 'created_at' => db_time($now->modify('-2 days')),
            ]);
        }
        $svc = new BookingService(App::db());
        assert_eq(1, $svc->sendReminders());
        assert_eq('soon@example.com', Mailer::$sent[0]['toEmail']);
        assert_eq(0, $svc->sendReminders(), 'not sent twice');
    },
    'calendar write failure keeps the booking and still emails' => function () use ($input) {
        [$ws, $et] = seed();
        [$acct] = fake_account((int) $ws['id'], []);
        App::db()->update('event_types', ['write_account_id' => $acct['id']], 'id = ?', [$et['id']]);
        $et['write_account_id'] = $acct['id'];
        $broken = new class([], true) extends FakeProviderBase {
            public function createEvent(array $event): array { throw new RuntimeException('quota exceeded'); }
        };
        SyncCal\Calendar\ProviderFactory::$override = static fn () => $broken;
        $b = (new BookingService(App::db()))->book($ws, $et, $input());
        assert_eq('confirmed', $b['status']);
        assert_eq('invite.ics', Mailer::$sent[0]['attachments'][0]['filename'], 'falls back to emailed invite');
        assert_true(str_contains((string) App::db()->value('SELECT last_error FROM calendar_accounts'), 'quota'));
    },
];
