<?php

declare(strict_types=1);

use SyncCal\App;
use SyncCal\Calendar\CalDavProvider;
use SyncCal\Calendar\GoogleProvider;
use SyncCal\Calendar\IcsFeedProvider;
use SyncCal\Calendar\MicrosoftProvider;
use SyncCal\Crypto;
use SyncCal\Http\HttpClient;

function account_row(string $provider, array $creds, array $extra = []): array
{
    [$ws] = seed();
    $id = App::db()->insert('calendar_accounts', $extra + [
        'workspace_id' => $ws['id'], 'provider' => $provider, 'label' => $provider,
        'credentials_enc' => Crypto::encryptJson($creds), 'created_at' => db_time(utc_now()),
    ]);
    return App::db()->one('SELECT * FROM calendar_accounts WHERE id = ?', [$id]);
}

function multistatus(array $responses): string
{
    $x = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">';
    foreach ($responses as $href => $props) {
        $x .= "<d:response><d:href>$href</d:href><d:propstat><d:prop>$props</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>";
    }
    return $x . '</d:multistatus>';
}

return [
    'Google: refreshes expired token, saves it, parses freeBusy' => function () {
        App::$config['google'] = ['client_id' => 'cid', 'client_secret' => 'sec'];
        $acct = account_row('google', ['access_token' => 'old', 'refresh_token' => 'r1', 'expires_at' => time() - 10],
            ['calendars_json' => json_encode(['primary', 'family@group.calendar.google.com'])]);
        $calls = [];
        HttpClient::$fake = function ($method, $url, $headers, $body) use (&$calls) {
            $calls[] = [$method, $url, $headers, $body];
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                parse_str($body, $f);
                assert_eq('refresh_token', $f['grant_type']);
                return ['status' => 200, 'body' => json_encode(['access_token' => 'new', 'expires_in' => 3600])];
            }
            assert_eq('Bearer new', $headers['Authorization']);
            $req = json_decode($body, true);
            assert_eq(2, count($req['items']), 'both calendars checked');
            return ['status' => 200, 'body' => json_encode(['calendars' => [
                'primary' => ['busy' => [['start' => '2026-11-20T15:00:00Z', 'end' => '2026-11-20T16:00:00Z']]],
                'family@group.calendar.google.com' => ['busy' => [['start' => '2026-11-20T18:00:00-05:00', 'end' => '2026-11-20T19:00:00-05:00']]],
            ]])];
        };
        $busy = (new GoogleProvider($acct))->busy(utc('2026-11-20'), utc('2026-11-21'));
        assert_eq([[strtotime('2026-11-20T15:00:00Z'), strtotime('2026-11-20T16:00:00Z')], [strtotime('2026-11-20T23:00:00Z'), strtotime('2026-11-21T00:00:00Z')]], $busy);
        $saved = Crypto::decryptJson(App::db()->value('SELECT credentials_enc FROM calendar_accounts WHERE id = ?', [$acct['id']]));
        assert_eq('new', $saved['access_token']);
        assert_eq('r1', $saved['refresh_token'], 'refresh token kept');
    },
    'Google: create event requests Meet and invites attendee' => function () {
        $acct = account_row('google', ['access_token' => 'a', 'refresh_token' => 'r', 'expires_at' => time() + 3600], ['calendar_ref' => 'primary']);
        HttpClient::$fake = function ($method, $url, $headers, $body) {
            assert_true(str_contains($url, '/calendars/primary/events?sendUpdates=all&conferenceDataVersion=1'), $url);
            $b = json_decode($body, true);
            assert_eq('hangoutsMeet', $b['conferenceData']['createRequest']['conferenceSolutionKey']['type']);
            return ['status' => 200, 'body' => json_encode(['id' => 'g123', 'hangoutLink' => 'https://meet.google.com/xyz'])];
        };
        $r = (new GoogleProvider($acct))->createEvent([
            'uid' => 'u1', 'start' => utc('2026-11-20 15:00'), 'end' => utc('2026-11-20 15:30'), 'summary' => 'S', 'description' => 'D',
            'location' => '', 'attendee_name' => 'Ana', 'attendee_email' => 'ana@example.com', 'conference' => 'google_meet',
        ]);
        assert_eq(['id' => 'g123', 'meeting_url' => 'https://meet.google.com/xyz', 'invites_sent' => true], $r);
    },
    'Microsoft: calendarView paging, skips free and cancelled' => function () {
        $acct = account_row('microsoft', ['access_token' => 'a', 'refresh_token' => 'r', 'expires_at' => time() + 3600]);
        $page = 0;
        HttpClient::$fake = function ($method, $url, $headers) use (&$page) {
            assert_eq('outlook.timezone="UTC"', $headers['Prefer']);
            $page++;
            if ($page === 1) {
                assert_true(str_contains($url, '/me/calendarView?'), $url);
                return ['status' => 200, 'body' => json_encode(['value' => [
                    ['start' => ['dateTime' => '2026-11-20T15:00:00.0000000'], 'end' => ['dateTime' => '2026-11-20T16:00:00.0000000'], 'showAs' => 'busy'],
                    ['start' => ['dateTime' => '2026-11-20T17:00:00.0000000'], 'end' => ['dateTime' => '2026-11-20T18:00:00.0000000'], 'showAs' => 'free'],
                ], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/me/calendarView?$skip=2'])];
            }
            return ['status' => 200, 'body' => json_encode(['value' => [
                ['start' => ['dateTime' => '2026-11-20T19:00:00.0000000'], 'end' => ['dateTime' => '2026-11-20T20:00:00.0000000'], 'showAs' => 'tentative'],
                ['start' => ['dateTime' => '2026-11-20T21:00:00.0000000'], 'end' => ['dateTime' => '2026-11-20T22:00:00.0000000'], 'isCancelled' => true],
            ]])];
        };
        $busy = (new MicrosoftProvider($acct))->busy(utc('2026-11-20'), utc('2026-11-21'));
        assert_eq([[strtotime('2026-11-20T15:00Z'), strtotime('2026-11-20T16:00Z')], [strtotime('2026-11-20T19:00Z'), strtotime('2026-11-20T20:00Z')]], $busy);
    },
    'CalDAV: discovers calendars through a redirect (iCloud style)' => function () {
        $acct = account_row('caldav', ['server_url' => 'https://caldav.icloud.com', 'username' => 'me@icloud.com', 'password' => 'app-pass']);
        HttpClient::$fake = function ($method, $url, $headers, $body) {
            assert_eq('Basic ' . base64_encode('me@icloud.com:app-pass'), $headers['Authorization']);
            assert_eq('PROPFIND', $method);
            if (str_contains($body, 'current-user-principal')) {
                return ['status' => 207, 'url' => 'https://p42-caldav.icloud.com/', 'body' => multistatus(['/' => '<d:current-user-principal><d:href>/1234/principal/</d:href></d:current-user-principal>'])];
            }
            if (str_contains($body, 'calendar-home-set')) {
                assert_eq('https://p42-caldav.icloud.com/1234/principal/', $url);
                return ['status' => 207, 'url' => $url, 'body' => multistatus(['/1234/principal/' => '<c:calendar-home-set><d:href>/1234/calendars/</d:href></c:calendar-home-set>'])];
            }
            assert_eq('https://p42-caldav.icloud.com/1234/calendars/', $url);
            return ['status' => 207, 'url' => $url, 'body' => multistatus([
                '/1234/calendars/' => '<d:resourcetype><d:collection/></d:resourcetype>',
                '/1234/calendars/home/' => '<d:resourcetype><d:collection/><c:calendar/></d:resourcetype><d:displayname>Home</d:displayname><c:supported-calendar-component-set><c:comp name="VEVENT"/></c:supported-calendar-component-set>',
                '/1234/calendars/tasks/' => '<d:resourcetype><d:collection/><c:calendar/></d:resourcetype><d:displayname>Reminders</d:displayname><c:supported-calendar-component-set><c:comp name="VTODO"/></c:supported-calendar-component-set>',
                '/1234/calendars/family/' => '<d:resourcetype><d:collection/><c:calendar/></d:resourcetype><d:displayname>Family</d:displayname>',
            ])];
        };
        $cals = (new CalDavProvider($acct))->listCalendars();
        assert_eq(['Home', 'Family'], array_column($cals, 'name'));
        assert_eq('https://p42-caldav.icloud.com/1234/calendars/home/', $cals[0]['id']);
    },
    'CalDAV: busy via REPORT, falls back when server cannot expand' => function () {
        $acct = account_row('caldav', ['server_url' => 'https://caldav.calendar.yahoo.com', 'username' => 'me@yahoo.com', 'password' => 'p', 'timezone' => 'America/New_York'],
            ['calendars_json' => json_encode(['https://caldav.calendar.yahoo.com/dav/me/Calendar/Main/'])]);
        $reports = 0;
        HttpClient::$fake = function ($method, $url, $headers, $body) use (&$reports) {
            assert_eq('REPORT', $method);
            $reports++;
            if (str_contains($body, '<c:expand')) {
                return ['status' => 403, 'body' => ''];
            }
            $ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:r\r\nDTSTART;TZID=America/New_York:20261102T090000\r\nDTEND;TZID=America/New_York:20261102T100000\r\nRRULE:FREQ=WEEKLY;BYDAY=FR\r\nEND:VEVENT\r\nEND:VCALENDAR";
            return ['status' => 207, 'body' => multistatus(['/e1.ics' => '<d:getetag>"1"</d:getetag><c:calendar-data>' . htmlspecialchars($ics) . '</c:calendar-data>'])];
        };
        $busy = (new CalDavProvider($acct))->busy(utc('2026-11-16'), utc('2026-11-30'));
        assert_eq(2, $reports);
        assert_eq([strtotime('2026-11-20 14:00 UTC'), strtotime('2026-11-27 14:00 UTC')], array_column($busy, 0), 'Fridays 9am EST');
    },
    'CalDAV: wrong password gives a clear message' => function () {
        $acct = account_row('caldav', ['server_url' => 'https://caldav.calendar.yahoo.com', 'username' => 'x', 'password' => 'bad']);
        HttpClient::$fake = static fn () => ['status' => 401, 'body' => ''];
        assert_throws(static fn () => (new CalDavProvider($acct))->listCalendars(), 'rejected the username or password');
    },
    'ICS feed: webcal links are fetched over https' => function () {
        $acct = account_row('ics', ['url' => 'webcal://calendar.example.com/feed.ics', 'timezone' => 'UTC']);
        HttpClient::$fake = function ($m, $url) {
            assert_eq('https://calendar.example.com/feed.ics', $url);
            return ['status' => 200, 'body' => "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART:20261120T100000Z\r\nDTEND:20261120T110000Z\r\nEND:VEVENT\r\nEND:VCALENDAR"];
        };
        assert_eq(1, count((new IcsFeedProvider($acct))->busy(utc('2026-11-20'), utc('2026-11-21'))));
        assert_true(!(new IcsFeedProvider($acct))->canWrite());
    },
];
