<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateTimeImmutable;
use SyncCal\Http\HttpClient;

/** Outlook.com, Hotmail, Live and Microsoft 365 calendars via Microsoft Graph. */
final class MicrosoftProvider extends BaseProvider
{
    private const API = 'https://graph.microsoft.com/v1.0';

    private function token(): string
    {
        if ((int) ($this->creds['expires_at'] ?? 0) < time() + 60) {
            $this->creds = array_merge($this->creds, OAuth::refresh('microsoft', (string) $this->creds['refresh_token']));
            $this->saveCredentials();
        }
        return (string) $this->creds['access_token'];
    }

    private function api(string $method, string $pathOrUrl, ?array $payload = null): array
    {
        $url = str_starts_with($pathOrUrl, 'https://') ? $pathOrUrl : self::API . $pathOrUrl;
        return HttpClient::json($method, $url, [
            'Authorization' => 'Bearer ' . $this->token(),
            'Prefer' => 'outlook.timezone="UTC"',
        ], $payload);
    }

    public function busy(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $out = [];
        foreach ($this->calendarsToCheck('') as $calId) {
            $base = $calId === '' ? '/me/calendarView' : '/me/calendars/' . rawurlencode($calId) . '/calendarView';
            $url = $base . '?' . http_build_query([
                'startDateTime' => iso_utc($from),
                'endDateTime' => iso_utc($to),
                '$select' => 'start,end,showAs,isCancelled',
                '$top' => 250,
            ]);
            for ($page = 0; $url && $page < 10; $page++) {
                $data = $this->api('GET', $url);
                foreach ($data['value'] ?? [] as $ev) {
                    if (!empty($ev['isCancelled']) || in_array($ev['showAs'] ?? 'busy', ['free', 'workingElsewhere'], true)) {
                        continue;
                    }
                    $out[] = [strtotime($ev['start']['dateTime'] . 'Z'), strtotime($ev['end']['dateTime'] . 'Z')];
                }
                $url = $data['@odata.nextLink'] ?? null;
            }
        }
        return $out;
    }

    public function listCalendars(): array
    {
        $data = $this->api('GET', '/me/calendars?$select=id,name,canEdit,isDefaultCalendar&$top=100');
        $out = [];
        foreach ($data['value'] ?? [] as $c) {
            $out[] = [
                'id' => (string) $c['id'],
                'name' => (string) $c['name'],
                'primary' => !empty($c['isDefaultCalendar']),
                'writable' => !empty($c['canEdit']),
            ];
        }
        return $out;
    }

    public function createEvent(array $event): array
    {
        $cal = (string) ($this->account['calendar_ref'] ?? '');
        $path = $cal === '' ? '/me/events' : '/me/calendars/' . rawurlencode($cal) . '/events';
        $body = [
            'subject' => $event['summary'],
            'body' => ['contentType' => 'text', 'content' => $event['description']],
            'start' => ['dateTime' => gmdate('Y-m-d\TH:i:s', $event['start']->getTimestamp()), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => gmdate('Y-m-d\TH:i:s', $event['end']->getTimestamp()), 'timeZone' => 'UTC'],
            'location' => ['displayName' => $event['location']],
            'attendees' => [[
                'emailAddress' => ['address' => $event['attendee_email'], 'name' => $event['attendee_name']],
                'type' => 'required',
            ]],
            'transactionId' => $event['uid'],
        ];
        if ($event['conference'] === 'teams') {
            $body['isOnlineMeeting'] = true;
            $body['onlineMeetingProvider'] = 'teamsForBusiness';
        }
        $res = $this->api('POST', $path, $body);
        return [
            'id' => (string) $res['id'],
            'meeting_url' => $res['onlineMeeting']['joinUrl'] ?? null,
            'invites_sent' => true,
        ];
    }

    public function deleteEvent(string $externalId): void
    {
        $id = rawurlencode($externalId);
        try {
            // "cancel" notifies attendees; plain DELETE would remove it silently.
            $this->api('POST', "/me/events/$id/cancel", ['comment' => 'This booking was cancelled.']);
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'HTTP 404')) {
                return;
            }
            $this->api('DELETE', "/me/events/$id");
        }
    }
}
