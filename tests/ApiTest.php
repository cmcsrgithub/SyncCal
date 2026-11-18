<?php

declare(strict_types=1);

use SyncCal\App;
use SyncCal\Http\Request;
use SyncCal\Http\Router;

function dispatch(string $method, string $path, array $query = [], ?array $json = null, array $headers = []): array
{
    $router = new Router();
    (require SYNCCAL_ROOT . '/src/routes.php')($router);
    $req = new Request($method, $path, $query, [], $json !== null ? json_encode($json) : '', $headers + ($json !== null ? ['content-type' => 'application/json'] : []));
    $res = $router->dispatch($req);
    return [$res->status, json_decode($res->body, true) ?? $res->body, $res->headers];
}

return [
    'workspace and event type endpoints expose public data only' => function () {
        [$ws] = seed();
        App::db()->update('workspaces', ['smtp_enc' => 'secret'], 'id = ?', [$ws['id']]);
        [$status, $data] = dispatch('GET', '/api/v1/' . $ws['slug']);
        assert_eq(200, $status);
        assert_eq('Wanderlust Travel', $data['workspace']['name']);
        assert_true(!isset($data['workspace']['smtp_enc']) && !isset($data['workspace']['notify_email']));
        assert_eq('30min', $data['event_types'][0]['slug']);
        [$status] = dispatch('GET', '/api/v1/nope');
        assert_eq(404, $status);
    },
    'slots → book → ics → cancel round trip' => function () {
        [$ws] = seed();
        $from = utc_now()->modify('+2 days');
        [$status, $data] = dispatch('GET', "/api/v1/{$ws['slug']}/30min/slots", ['from' => iso_utc($from), 'to' => iso_utc($from->modify('+10 days'))]);
        assert_eq(200, $status);
        assert_true(count($data['slots']) > 10, 'has slots');
        $slot = $data['slots'][0];

        [$status, $data] = dispatch('POST', "/api/v1/{$ws['slug']}/30min/book", [], ['start' => $slot, 'name' => 'Ana', 'email' => 'ana@example.com', 'timezone' => 'America/Chicago', 'answers' => ['']]);
        assert_eq(201, $status);
        $b = $data['booking'];
        assert_eq($slot, $b['start']);
        assert_true(str_contains($b['google_calendar_url'], 'calendar.google.com'));

        [$status] = dispatch('POST', "/api/v1/{$ws['slug']}/30min/book", [], ['start' => $slot, 'name' => 'Bob', 'email' => 'bob@example.com']);
        assert_eq(422, $status, 'second booking of same slot rejected');

        parse_str((string) parse_url($b['ics_url'], PHP_URL_QUERY), $q);
        [$status, $ics] = dispatch('GET', "/api/v1/booking/{$b['uid']}/ics", $q);
        assert_eq(200, $status);
        assert_true(str_contains($ics, 'BEGIN:VEVENT'));
        [$status] = dispatch('GET', "/api/v1/booking/{$b['uid']}/ics", ['token' => 'wrong']);
        assert_eq(404, $status);

        [$status, $data] = dispatch('POST', "/api/v1/booking/{$b['uid']}/cancel", [], ['token' => $q['token']]);
        assert_eq(200, $status);
        assert_eq('cancelled', $data['booking']['status']);
    },
    'range validation' => function () {
        [$ws] = seed();
        [$status] = dispatch('GET', "/api/v1/{$ws['slug']}/30min/slots", ['from' => '2026-01-01', 'to' => '2026-06-01']);
        assert_eq(422, $status);
    },
    'CORS honours allowed origins' => function () {
        [$ws] = seed();
        [, , $h] = dispatch('GET', '/api/v1/' . $ws['slug'], [], null, ['origin' => 'https://anysite.com']);
        assert_eq('https://anysite.com', $h['Access-Control-Allow-Origin'] ?? null, 'open by default');
        App::db()->update('workspaces', ['allowed_origins' => "https://www.agency.com\nhttps://agency.com"], 'id = ?', [$ws['id']]);
        [, , $h] = dispatch('GET', '/api/v1/' . $ws['slug'], [], null, ['origin' => 'https://evil.com']);
        assert_true(!isset($h['Access-Control-Allow-Origin']), 'blocked origin');
        [, , $h] = dispatch('OPTIONS', "/api/v1/{$ws['slug']}/30min/book", [], null, ['origin' => 'https://agency.com']);
        assert_eq('https://agency.com', $h['Access-Control-Allow-Origin'] ?? null);
    },
    'reserved slugs are not given to workspaces' => function () {
        $w = SyncCal\Workspaces::create(App::db(), 'Admin', 'UTC');
        assert_eq('admin-cal', $w['slug']);
        $w2 = SyncCal\Workspaces::create(App::db(), 'Admin', 'UTC');
        assert_eq('admin-cal-2', $w2['slug']);
    },
];
