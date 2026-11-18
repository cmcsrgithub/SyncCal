<?php

declare(strict_types=1);

namespace SyncCal\Controllers;

use SyncCal\App;
use SyncCal\Booking\BookingException;
use SyncCal\Booking\BookingService;
use SyncCal\Http\Request;
use SyncCal\Http\Response;
use SyncCal\View;

/**
 * Public JSON API used by the embeddable widget, plus hosted booking pages.
 */
final class PublicController
{
    private function workspace(string $slug): ?array
    {
        return App::db()->one('SELECT * FROM workspaces WHERE slug = ?', [$slug]);
    }

    private function eventType(array $ws, string $slug): ?array
    {
        return App::db()->one('SELECT * FROM event_types WHERE workspace_id = ? AND slug = ? AND active = 1', [$ws['id'], $slug]);
    }

    /** CORS: allow the workspace's listed origins, or any origin when none are configured. */
    public static function cors(Request $r, Response $res, ?array $ws = null): Response
    {
        $origin = $r->header('origin');
        if ($origin === null) {
            return $res;
        }
        $allowed = array_filter(array_map('trim', preg_split('/[\s,]+/', (string) ($ws['allowed_origins'] ?? '')) ?: []));
        $ok = !$allowed || in_array(rtrim($origin, '/'), array_map(static fn ($o) => rtrim($o, '/'), $allowed), true)
            || rtrim($origin, '/') === rtrim((string) App::config('app_url'), '/');
        if (!$ok) {
            return $res;
        }
        return $res->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Vary', 'Origin')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type')
            ->withHeader('Access-Control-Max-Age', '86400');
    }

    private function error(Request $r, string $msg, int $status, ?array $ws = null): Response
    {
        return self::cors($r, Response::json(['error' => $msg], $status), $ws);
    }

    private static function publicWorkspace(array $ws): array
    {
        return [
            'name' => $ws['name'],
            'slug' => $ws['slug'],
            'timezone' => $ws['timezone'],
            'brand_color' => $ws['brand_color'],
            'logo_url' => $ws['logo_url'],
        ];
    }

    private static function publicEventType(array $et): array
    {
        $questions = array_map(
            static fn ($q) => ['label' => (string) $q['label'], 'required' => !empty($q['required'])],
            json_decode((string) ($et['questions'] ?? ''), true) ?: []
        );
        $loc = match ($et['location_type']) {
            'in_person' => (string) $et['location_value'],
            'phone' => 'Phone call',
            'custom_link' => 'Video call (link in confirmation)',
            'google_meet' => 'Google Meet',
            'teams' => 'Microsoft Teams',
            default => '',
        };
        return [
            'slug' => $et['slug'],
            'title' => $et['title'],
            'description' => (string) $et['description'],
            'duration' => (int) $et['duration_min'],
            'location' => $loc,
            'needs_phone' => $et['location_type'] === 'phone',
            'questions' => $questions,
            'max_days_ahead' => (int) $et['max_days_ahead'],
        ];
    }

    public function preflight(Request $r, string $ws = '', string ...$rest): Response
    {
        $workspace = $ws !== '' ? $this->workspace($ws) : null;
        return self::cors($r, new Response('', 204, []), $workspace);
    }

    public function apiWorkspace(Request $r, string $ws): Response
    {
        $workspace = $this->workspace($ws);
        if (!$workspace) {
            return $this->error($r, 'Calendar not found.', 404);
        }
        $types = App::db()->all('SELECT * FROM event_types WHERE workspace_id = ? AND active = 1 ORDER BY id', [$workspace['id']]);
        return self::cors($r, Response::json([
            'workspace' => self::publicWorkspace($workspace),
            'event_types' => array_map([self::class, 'publicEventType'], $types),
        ]), $workspace);
    }

    public function apiEventType(Request $r, string $ws, string $type): Response
    {
        $workspace = $this->workspace($ws);
        $et = $workspace ? $this->eventType($workspace, $type) : null;
        if (!$et) {
            return $this->error($r, 'Booking type not found.', 404, $workspace);
        }
        return self::cors($r, Response::json([
            'workspace' => self::publicWorkspace($workspace),
            'event_type' => self::publicEventType($et),
        ]), $workspace);
    }

    public function apiSlots(Request $r, string $ws, string $type): Response
    {
        $workspace = $this->workspace($ws);
        $et = $workspace ? $this->eventType($workspace, $type) : null;
        if (!$et) {
            return $this->error($r, 'Booking type not found.', 404, $workspace);
        }
        try {
            $from = new \DateTimeImmutable($r->str('from') ?: 'now');
            $to = new \DateTimeImmutable($r->str('to') ?: '+31 days');
        } catch (\Exception) {
            return $this->error($r, 'Invalid date range.', 422, $workspace);
        }
        if ($to <= $from || $to->getTimestamp() - $from->getTimestamp() > 62 * 86400) {
            return $this->error($r, 'Date range must be between 1 and 62 days.', 422, $workspace);
        }
        $slots = (new BookingService(App::db()))->availability()->slots($et, $from, $to);
        return self::cors($r, Response::json([
            'slots' => $slots,
            'duration' => (int) $et['duration_min'],
            'host_timezone' => $et['timezone'],
        ]), $workspace);
    }

    public function apiBook(Request $r, string $ws, string $type): Response
    {
        $workspace = $this->workspace($ws);
        $et = $workspace ? $this->eventType($workspace, $type) : null;
        if (!$et) {
            return $this->error($r, 'Booking type not found.', 404, $workspace);
        }
        $input = str_contains((string) $r->header('content-type'), 'json') ? $r->json() : $r->post;
        try {
            $b = (new BookingService(App::db()))->book($workspace, $et, $input, client_ip());
        } catch (BookingException $e) {
            return $this->error($r, $e->getMessage(), 422, $workspace);
        }
        return self::cors($r, Response::json(['booking' => self::publicBooking($workspace, $b)], 201), $workspace);
    }

    private static function publicBooking(array $ws, array $b): array
    {
        $start = from_db_time($b['start_utc']);
        $end = from_db_time($b['end_utc']);
        $google = 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE',
            'text' => $b['title'] . ' with ' . $ws['name'],
            'dates' => gmdate('Ymd\THis\Z', $start->getTimestamp()) . '/' . gmdate('Ymd\THis\Z', $end->getTimestamp()),
            'details' => 'Manage: ' . url('b/' . $b['uid'] . '?token=' . $b['cancel_token']),
            'location' => (string) ($b['location'] ?? ''),
        ]);
        $outlook = 'https://outlook.live.com/calendar/0/deeplink/compose?' . http_build_query([
            'subject' => $b['title'] . ' with ' . $ws['name'],
            'startdt' => iso_utc($start),
            'enddt' => iso_utc($end),
            'location' => (string) ($b['location'] ?? ''),
            'path' => '/calendar/action/compose',
            'rru' => 'addevent',
        ]);
        return [
            'uid' => $b['uid'],
            'title' => $b['title'],
            'start' => iso_utc($start),
            'end' => iso_utc($end),
            'location' => $b['location'],
            'meeting_url' => $b['meeting_url'],
            'status' => $b['status'],
            'manage_url' => url('b/' . $b['uid'] . '?token=' . $b['cancel_token']),
            'ics_url' => url('api/v1/booking/' . $b['uid'] . '/ics?token=' . $b['cancel_token']),
            'google_calendar_url' => $google,
            'outlook_calendar_url' => $outlook,
        ];
    }

    private function bookingByToken(string $uid, string $token): ?array
    {
        $b = App::db()->one('SELECT * FROM bookings WHERE uid = ?', [$uid]);
        return $b && $token !== '' && hash_equals($b['cancel_token'], $token) ? $b : null;
    }

    public function apiIcs(Request $r, string $uid): Response
    {
        $b = $this->bookingByToken($uid, $r->str('token'));
        if (!$b) {
            return Response::text('Not found', 404);
        }
        $ws = App::db()->one('SELECT * FROM workspaces WHERE id = ?', [$b['workspace_id']]);
        $ics = (new BookingService(App::db()))->ics($ws, $b, $b['status'] === 'cancelled' ? 'CANCEL' : 'PUBLISH');
        return Response::text($ics, 200, 'text/calendar; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="booking.ics"');
    }

    public function apiCancel(Request $r, string $uid): Response
    {
        $input = $r->json() + $r->post;
        $b = $this->bookingByToken($uid, (string) ($input['token'] ?? ''));
        if (!$b) {
            return Response::json(['error' => 'Booking not found.'], 404);
        }
        $b = (new BookingService(App::db()))->cancel($b, (string) ($input['reason'] ?? ''));
        $ws = App::db()->one('SELECT * FROM workspaces WHERE id = ?', [$b['workspace_id']]);
        return self::cors($r, Response::json(['booking' => self::publicBooking($ws, $b)]), $ws);
    }

    // ---------- Hosted pages ----------

    public function workspacePage(Request $r, string $ws): Response
    {
        $workspace = $this->workspace($ws);
        if (!$workspace) {
            return $this->notFound();
        }
        $types = App::db()->all('SELECT * FROM event_types WHERE workspace_id = ? AND active = 1 ORDER BY id', [$workspace['id']]);
        return new Response(View::render('public/workspace', ['ws' => $workspace, 'types' => $types]));
    }

    public function bookingPage(Request $r, string $ws, string $type): Response
    {
        $workspace = $this->workspace($ws);
        $et = $workspace ? $this->eventType($workspace, $type) : null;
        if (!$et) {
            return $this->notFound();
        }
        return new Response(View::render('public/book', ['ws' => $workspace, 'et' => $et]));
    }

    public function managePage(Request $r, string $uid): Response
    {
        $b = $this->bookingByToken($uid, $r->str('token'));
        if (!$b) {
            return $this->notFound('This booking link is invalid or has expired.');
        }
        $ws = App::db()->one('SELECT * FROM workspaces WHERE id = ?', [$b['workspace_id']]);
        return new Response(View::render('public/manage', ['ws' => $ws, 'b' => $b, 'done' => $r->str('done')]));
    }

    public function manageCancel(Request $r, string $uid): Response
    {
        $token = $r->str('token');
        $b = $this->bookingByToken($uid, $token);
        if (!$b) {
            return $this->notFound('This booking link is invalid or has expired.');
        }
        if (from_db_time($b['start_utc']) > utc_now()) {
            (new BookingService(App::db()))->cancel($b, $r->str('reason'));
        }
        return Response::redirect(url("b/$uid?token=" . rawurlencode($token) . '&done=1'), 303);
    }

    private function notFound(string $msg = 'That booking page does not exist.'): Response
    {
        return new Response(View::render('public/error', ['title' => 'Not found', 'message' => $msg]), 404);
    }
}
