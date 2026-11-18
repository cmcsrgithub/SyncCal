<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateTimeImmutable;
use SyncCal\Http\HttpClient;

/** Gmail / Google Workspace calendars via the Google Calendar API. */
final class GoogleProvider extends BaseProvider
{
    private const API = 'https://www.googleapis.com/calendar/v3';

    private function token(): string
    {
        if ((int) ($this->creds['expires_at'] ?? 0) < time() + 60) {
            $this->creds = array_merge($this->creds, OAuth::refresh('google', (string) $this->creds['refresh_token']));
            $this->saveCredentials();
        }
        return (string) $this->creds['access_token'];
    }

    private function api(string $method, string $path, ?array $payload = null): array
    {
        return HttpClient::json($method, self::API . $path, ['Authorization' => 'Bearer ' . $this->token()], $payload);
    }

    public function busy(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $ids = $this->calendarsToCheck('primary');
        $data = $this->api('POST', '/freeBusy', [
            'timeMin' => iso_utc($from),
            'timeMax' => iso_utc($to),
            'items' => array_map(static fn ($id) => ['id' => $id], $ids),
        ]);
        $out = [];
        foreach ($data['calendars'] ?? [] as $cal) {
            foreach ($cal['busy'] ?? [] as $b) {
                $out[] = [strtotime($b['start']), strtotime($b['end'])];
            }
        }
        return $out;
    }

    public function listCalendars(): array
    {
        $data = $this->api('GET', '/users/me/calendarList?minAccessRole=freeBusyReader');
        $out = [];
        foreach ($data['items'] ?? [] as $c) {
            $out[] = [
                'id' => (string) $c['id'],
                'name' => (string) ($c['summaryOverride'] ?? $c['summary'] ?? $c['id']),
                'primary' => !empty($c['primary']),
                'writable' => in_array($c['accessRole'] ?? '', ['owner', 'writer'], true),
            ];
        }
        return $out;
    }

    public function createEvent(array $event): array
    {
        $cal = rawurlencode($this->writeCalendar('primary'));
        $body = [
            'summary' => $event['summary'],
            'description' => $event['description'],
            'location' => $event['location'],
            'start' => ['dateTime' => iso_utc($event['start'])],
            'end' => ['dateTime' => iso_utc($event['end'])],
            'attendees' => [['email' => $event['attendee_email'], 'displayName' => $event['attendee_name']]],
            'reminders' => ['useDefault' => true],
            'extendedProperties' => ['private' => ['synccal_uid' => $event['uid']]],
        ];
        $query = '?sendUpdates=all';
        if ($event['conference'] === 'google_meet') {
            $body['conferenceData'] = ['createRequest' => [
                'requestId' => $event['uid'],
                'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
            ]];
            $query .= '&conferenceDataVersion=1';
        }
        $res = $this->api('POST', "/calendars/$cal/events$query", $body);
        return ['id' => (string) $res['id'], 'meeting_url' => $res['hangoutLink'] ?? null, 'invites_sent' => true];
    }

    public function deleteEvent(string $externalId): void
    {
        $cal = rawurlencode($this->writeCalendar('primary'));
        try {
            $this->api('DELETE', "/calendars/$cal/events/" . rawurlencode($externalId) . '?sendUpdates=all');
        } catch (\RuntimeException $e) {
            if (!str_contains($e->getMessage(), 'HTTP 410') && !str_contains($e->getMessage(), 'HTTP 404')) {
                throw $e;
            }
        }
    }
}
