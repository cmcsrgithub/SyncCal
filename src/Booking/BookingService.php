<?php

declare(strict_types=1);

namespace SyncCal\Booking;

use DateTimeImmutable;
use SyncCal\Calendar\BusyService;
use SyncCal\Calendar\IcsBuilder;
use SyncCal\Calendar\ProviderFactory;
use SyncCal\Crypto;
use SyncCal\Database;
use SyncCal\Mail\Mailer;
use SyncCal\Mail\Templates;

final class BookingService
{
    public const LOCATION_TYPES = [
        'none' => 'No location',
        'in_person' => 'In person (address)',
        'phone' => 'Phone call (we collect their number)',
        'custom_link' => 'Video link (Zoom, Whereby, etc.)',
        'google_meet' => 'Google Meet (auto-created)',
        'teams' => 'Microsoft Teams (auto-created, work accounts)',
    ];

    private Availability $availability;

    public function __construct(private Database $db, ?BusyService $busy = null)
    {
        $this->availability = new Availability($db, $busy ?? new BusyService($db));
    }

    /**
     * @param array<string,mixed> $ws
     * @param array<string,mixed> $et
     * @param array<string,mixed> $input name, email, start, timezone, answers{}, phone, website (honeypot)
     * @return array<string,mixed> the booking row
     */
    public function book(array $ws, array $et, array $input, string $ip = ''): array
    {
        if (!empty($input['website'])) {
            throw new BookingException('Spam check failed.'); // honeypot field, invisible to humans
        }
        $name = trim((string) ($input['name'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $tz = (string) ($input['timezone'] ?? '');
        if ($name === '' || mb_strlen($name) > 190) {
            throw new BookingException('Please enter your name.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            throw new BookingException('Please enter a valid email address.');
        }
        if (!valid_timezone($tz)) {
            $tz = $ws['timezone'];
        }
        try {
            $start = new DateTimeImmutable((string) ($input['start'] ?? ''));
        } catch (\Exception) {
            throw new BookingException('Invalid time selected.');
        }
        $start = $start->setTimezone(new \DateTimeZone('UTC'));
        $end = $start->modify('+' . (int) $et['duration_min'] . ' minutes');

        // Answers to custom questions
        $answers = [];
        $rawAnswers = is_array($input['answers'] ?? null) ? $input['answers'] : [];
        foreach (json_decode((string) ($et['questions'] ?? ''), true) ?: [] as $i => $q) {
            $val = trim((string) ($rawAnswers[$i] ?? $rawAnswers[$q['label']] ?? ''));
            if (!empty($q['required']) && $val === '') {
                throw new BookingException('Please answer: ' . $q['label']);
            }
            $answers[$q['label']] = mb_substr($val, 0, 2000);
        }
        $location = $this->locationFor($et);
        if ($et['location_type'] === 'phone') {
            $phone = trim((string) ($input['phone'] ?? ''));
            if (!preg_match('/^[0-9+().\-\s]{6,30}$/', $phone)) {
                throw new BookingException('Please enter a valid phone number.');
            }
            $answers['Phone'] = $phone;
            $location = "Phone: $phone";
        }

        // Simple abuse guard for a public endpoint.
        if ($ip !== '') {
            $recent = (int) $this->db->value(
                'SELECT COUNT(*) FROM bookings WHERE ip = ? AND created_at > ?',
                [$ip, db_time(utc_now()->modify('-1 hour'))]
            );
            if ($recent >= 10) {
                throw new BookingException('Too many bookings from your network. Please try again later.');
            }
        }

        // Re-check against live calendars (cache bypassed) so we never double-book.
        $slots = $this->availability->slots($et, $start->modify('-1 minute'), $start->modify('+1 minute'), true);
        if (!in_array(iso_utc($start), $slots, true)) {
            throw new BookingException('Sorry, that time was just taken. Please pick another.');
        }

        $booking = $this->db->transaction(function (Database $db) use ($ws, $et, $start, $end, $name, $email, $tz, $answers, $location, $ip) {
            $db->one('SELECT id FROM workspaces WHERE id = ?' . $db->forUpdate(), [$ws['id']]);
            $clash = $db->value(
                "SELECT COUNT(*) FROM bookings WHERE workspace_id = ? AND status = 'confirmed' AND start_utc < ? AND end_utc > ?",
                [$ws['id'], db_time($end), db_time($start)]
            );
            if ((int) $clash > 0) {
                throw new BookingException('Sorry, that time was just taken. Please pick another.');
            }
            $row = [
                'uid' => bin2hex(random_bytes(10)),
                'workspace_id' => $ws['id'],
                'event_type_id' => $et['id'],
                'title' => $et['title'],
                'start_utc' => db_time($start),
                'end_utc' => db_time($end),
                'invitee_name' => $name,
                'invitee_email' => $email,
                'invitee_tz' => $tz,
                'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE),
                'location' => $location,
                'meeting_url' => in_array($et['location_type'], ['custom_link'], true) ? $et['location_value'] : null,
                'status' => 'confirmed',
                'cancel_token' => Crypto::token(),
                'ip' => $ip ?: null,
                'created_at' => db_time(utc_now()),
            ];
            $row['id'] = $db->insert('bookings', $row);
            return $row;
        });

        $booking = $this->pushToCalendar($ws, $et, $booking);
        $this->notify($ws, $booking, 'confirmed');
        return $booking;
    }

    /** @param array<string,mixed> $et */
    private function locationFor(array $et): string
    {
        return match ($et['location_type']) {
            'in_person', 'custom_link' => (string) $et['location_value'],
            'google_meet' => 'Google Meet',
            'teams' => 'Microsoft Teams',
            default => '',
        };
    }

    /** Create the event on the host's chosen calendar (Google / Outlook / CalDAV). */
    private function pushToCalendar(array $ws, array $et, array $b): array
    {
        if (empty($et['write_account_id'])) {
            return $b;
        }
        $account = $this->db->one('SELECT * FROM calendar_accounts WHERE id = ? AND workspace_id = ?', [$et['write_account_id'], $ws['id']]);
        if (!$account) {
            return $b;
        }
        try {
            $provider = ProviderFactory::make($account);
            if (!$provider->canWrite()) {
                return $b;
            }
            $description = $this->describe($b);
            $res = $provider->createEvent([
                'uid' => $b['uid'] . '@synccal',
                'start' => from_db_time($b['start_utc']),
                'end' => from_db_time($b['end_utc']),
                'summary' => $b['title'] . ' with ' . $b['invitee_name'],
                'description' => $description,
                'location' => (string) $b['location'],
                'attendee_name' => $b['invitee_name'],
                'attendee_email' => $b['invitee_email'],
                'conference' => in_array($et['location_type'], ['google_meet', 'teams'], true) ? $et['location_type'] : null,
            ]);
            $update = [
                'external_account_id' => $account['id'],
                'external_event_id' => $res['id'],
                'invite_sent_by_provider' => $res['invites_sent'] ? 1 : 0,
            ];
            if (!empty($res['meeting_url'])) {
                $update['meeting_url'] = $res['meeting_url'];
                if (in_array($et['location_type'], ['google_meet', 'teams'], true)) {
                    $update['location'] = $res['meeting_url'];
                }
            }
            $this->db->update('bookings', $update, 'id = ?', [$b['id']]);
            (new BusyService($this->db))->forget((int) $account['id']);
            return array_merge($b, $update);
        } catch (\Throwable $e) {
            // Booking stands; the ICS email still lands it on the invitee's calendar.
            log_line('calendar.log', "Create event failed for booking {$b['uid']}: " . $e->getMessage());
            $this->db->update('calendar_accounts', ['status' => 'error', 'last_error' => 'Could not create event: ' . substr($e->getMessage(), 0, 900)], 'id = ?', [$account['id']]);
            return $b;
        }
    }

    private function describe(array $b): string
    {
        $lines = ["Booked via SyncCal", "Invitee: {$b['invitee_name']} <{$b['invitee_email']}>", "Invitee timezone: {$b['invitee_tz']}"];
        foreach (json_decode((string) $b['answers'], true) ?: [] as $q => $a) {
            if ($a !== '') {
                $lines[] = "$q: $a";
            }
        }
        $lines[] = 'Manage: ' . url('b/' . $b['uid'] . '?token=' . $b['cancel_token']);
        return implode("\n", $lines);
    }

    /** @param array<string,mixed> $b */
    public function ics(array $ws, array $b, string $method = 'REQUEST'): string
    {
        $organizer = $ws['notify_email'] ?: (string) \SyncCal\App::config('mail.from_email', '');
        return IcsBuilder::event([
            'method' => $method,
            'uid' => $b['uid'] . '@synccal',
            'start' => from_db_time($b['start_utc']),
            'end' => from_db_time($b['end_utc']),
            'summary' => $b['title'] . ' with ' . $ws['name'],
            'description' => trim(($b['meeting_url'] ? "Join: {$b['meeting_url']}\n" : '') . 'Manage your booking: ' . url('b/' . $b['uid'] . '?token=' . $b['cancel_token'])),
            'location' => (string) ($b['location'] ?? ''),
            'url' => $b['meeting_url'] ?: null,
            'organizer_name' => $ws['name'],
            'organizer_email' => $organizer ?: null,
            'attendee_name' => $b['invitee_name'],
            'attendee_email' => $b['invitee_email'],
            'sequence' => $method === 'CANCEL' ? 1 : 0,
        ]);
    }

    /** Email invitee (+ ICS) and host. */
    public function notify(array $ws, array $b, string $kind): void
    {
        $mailer = Mailer::forWorkspace($ws);
        $method = $kind === 'cancelled' ? 'CANCEL' : 'REQUEST';
        $ics = $this->ics($ws, $b, $method);
        // If Google/Microsoft already emailed the invite, don't send a second calendar entry.
        $attachIcs = empty($b['invite_sent_by_provider']);

        try {
            [$subject, $html, $text] = $kind === 'cancelled' ? Templates::cancellation($ws, $b) : Templates::confirmation($ws, $b);
            $mailer->send(
                $b['invitee_email'], $b['invitee_name'], $subject, $html, $text,
                $attachIcs ? [['filename' => 'invite.ics', 'content' => $ics, 'type' => 'application/ics']] : [],
                $attachIcs ? $ics : null,
                $method,
                $ws['notify_email'] ?: null
            );
        } catch (\Throwable $e) {
            log_line('mail.log', "Invitee email failed for {$b['uid']}: " . $e->getMessage());
        }

        if (!empty($ws['notify_email'])) {
            try {
                [$subject, $html, $text] = $kind === 'cancelled' ? Templates::cancellation($ws, $b, true) : Templates::confirmation($ws, $b, true);
                $mailer->send($ws['notify_email'], $ws['name'], $subject, $html, $text, [], null, null, $b['invitee_email']);
            } catch (\Throwable $e) {
                log_line('mail.log', "Host email failed for {$b['uid']}: " . $e->getMessage());
            }
        }
    }

    /** @param array<string,mixed> $b */
    public function cancel(array $b, string $reason = '', bool $notify = true): array
    {
        if ($b['status'] === 'cancelled') {
            return $b;
        }
        $ws = $this->db->one('SELECT * FROM workspaces WHERE id = ?', [$b['workspace_id']]);
        $update = ['status' => 'cancelled', 'cancel_reason' => mb_substr($reason, 0, 1000) ?: null, 'cancelled_at' => db_time(utc_now())];
        $this->db->update('bookings', $update, 'id = ?', [$b['id']]);
        $b = array_merge($b, $update);

        if (!empty($b['external_account_id']) && !empty($b['external_event_id'])) {
            $account = $this->db->one('SELECT * FROM calendar_accounts WHERE id = ?', [$b['external_account_id']]);
            if ($account) {
                try {
                    ProviderFactory::make($account)->deleteEvent((string) $b['external_event_id']);
                    (new BusyService($this->db))->forget((int) $account['id']);
                } catch (\Throwable $e) {
                    log_line('calendar.log', "Delete event failed for booking {$b['uid']}: " . $e->getMessage());
                }
            }
        }
        if ($notify && $ws) {
            $this->notify($ws, $b, 'cancelled');
        }
        return $b;
    }

    /** Send 24-hour reminders. Called from cron. Returns number sent. */
    public function sendReminders(?DateTimeImmutable $now = null): int
    {
        $now ??= utc_now();
        $rows = $this->db->all(
            "SELECT b.*, w.name AS ws_name FROM bookings b JOIN workspaces w ON w.id = b.workspace_id
             WHERE b.status = 'confirmed' AND b.reminder_sent = 0 AND b.start_utc > ? AND b.start_utc <= ? AND b.created_at < ?",
            [db_time($now), db_time($now->modify('+24 hours')), db_time($now->modify('-1 hour'))]
        );
        $sent = 0;
        foreach ($rows as $b) {
            $ws = $this->db->one('SELECT * FROM workspaces WHERE id = ?', [$b['workspace_id']]);
            try {
                [$subject, $html, $text] = Templates::reminder($ws, $b);
                Mailer::forWorkspace($ws)->send($b['invitee_email'], $b['invitee_name'], $subject, $html, $text, [], null, null, $ws['notify_email'] ?: null);
                $sent++;
            } catch (\Throwable $e) {
                log_line('mail.log', "Reminder failed for {$b['uid']}: " . $e->getMessage());
            }
            $this->db->update('bookings', ['reminder_sent' => 1], 'id = ?', [$b['id']]);
        }
        return $sent;
    }

    public function availability(): Availability
    {
        return $this->availability;
    }
}
