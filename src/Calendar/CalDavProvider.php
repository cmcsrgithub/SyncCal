<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMXPath;
use SyncCal\Http\HttpClient;

/**
 * CalDAV (RFC 4791): Yahoo Calendar, iCloud, Fastmail, Zoho, Nextcloud, Synology, etc.
 * Credentials: server_url, username, password (an app-specific password for Yahoo/iCloud).
 */
final class CalDavProvider extends BaseProvider
{
    public const PRESETS = [
        'yahoo' => ['label' => 'Yahoo Calendar', 'url' => 'https://caldav.calendar.yahoo.com', 'help' => 'Use your Yahoo email and an app password (Yahoo Account Security → Generate app password).'],
        'icloud' => ['label' => 'Apple iCloud', 'url' => 'https://caldav.icloud.com', 'help' => 'Use your Apple ID and an app-specific password from appleid.apple.com.'],
        'fastmail' => ['label' => 'Fastmail', 'url' => 'https://caldav.fastmail.com/dav/', 'help' => 'Use your Fastmail address and an app password with CalDAV access.'],
        'zoho' => ['label' => 'Zoho Calendar', 'url' => 'https://calendar.zoho.com/caldav/', 'help' => 'Use your Zoho email and an application-specific password.'],
        'gmx' => ['label' => 'GMX / Web.de', 'url' => 'https://caldav.gmx.net', 'help' => 'Use your GMX email and password.'],
        'custom' => ['label' => 'Other CalDAV server (Nextcloud, cPanel, Synology…)', 'url' => '', 'help' => 'Enter the CalDAV URL from your provider. For cPanel calendars it is usually https://yourdomain.com:2080.'],
    ];

    /** @return array{status:int,body:string,url:string} */
    private function dav(string $method, string $url, ?string $body = null, array $headers = []): array
    {
        $headers += [
            'Authorization' => 'Basic ' . base64_encode($this->creds['username'] . ':' . $this->creds['password']),
            'Content-Type' => 'application/xml; charset=utf-8',
        ];
        return HttpClient::request($method, $url, $headers, $body, 30);
    }

    private function xpath(string $xml): ?DOMXPath
    {
        if (trim($xml) === '') {
            return null;
        }
        $doc = new DOMDocument();
        // LIBXML_NONET blocks external entity fetches (XXE) from untrusted servers.
        if (!@$doc->loadXML($xml, LIBXML_NONET)) {
            return null;
        }
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('d', 'DAV:');
        $xp->registerNamespace('c', 'urn:ietf:params:xml:ns:caldav');
        return $xp;
    }

    private static function resolve(string $base, string $href): string
    {
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $p = parse_url($base);
        $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        return $origin . '/' . ltrim($href, '/');
    }

    private function propfindHref(string $url, string $prop, string $ns, int $depth = 0): array
    {
        $body = '<?xml version="1.0" encoding="utf-8"?><d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop><'
            . $ns . ':' . $prop . '/></d:prop></d:propfind>';
        $res = $this->dav('PROPFIND', $url, $body, ['Depth' => (string) $depth]);
        if ($res['status'] === 401) {
            throw new \RuntimeException('The CalDAV server rejected the username or password.');
        }
        $xp = $res['status'] === 207 ? $this->xpath($res['body']) : null;
        if (!$xp) {
            return [null, $res['url']];
        }
        $node = $xp->query("//d:response/d:propstat/d:prop/$ns:$prop/d:href")->item(0);
        return [$node ? trim($node->textContent) : null, $res['url']];
    }

    /** Discover calendars: principal → calendar-home-set → calendar collections. */
    public function listCalendars(): array
    {
        $server = rtrim((string) $this->creds['server_url'], '/') . '/';
        [$principal, $effective] = $this->propfindHref($server, 'current-user-principal', 'd');
        if ($principal === null) {
            [$principal, $effective] = $this->propfindHref(self::resolve($server, '/.well-known/caldav'), 'current-user-principal', 'd');
        }
        $home = null;
        if ($principal !== null) {
            [$home, $effective2] = $this->propfindHref(self::resolve($effective, $principal), 'calendar-home-set', 'c');
            $effective = $effective2;
        }
        $homeUrl = $home !== null ? self::resolve($effective, $home) : $server;

        $body = '<?xml version="1.0" encoding="utf-8"?><d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop>'
            . '<d:resourcetype/><d:displayname/><c:supported-calendar-component-set/><d:current-user-privilege-set/></d:prop></d:propfind>';
        $res = $this->dav('PROPFIND', $homeUrl, $body, ['Depth' => '1']);
        if ($res['status'] === 401) {
            throw new \RuntimeException('The CalDAV server rejected the username or password.');
        }
        $xp = $res['status'] === 207 ? $this->xpath($res['body']) : null;
        if (!$xp) {
            throw new \RuntimeException("Could not list calendars (HTTP {$res['status']}). Check the server URL.");
        }
        $out = [];
        foreach ($xp->query('//d:response') as $resp) {
            if ($xp->query('.//d:resourcetype/c:calendar', $resp)->length === 0) {
                continue;
            }
            $comps = $xp->query('.//c:supported-calendar-component-set/c:comp', $resp);
            $supportsEvents = $comps->length === 0;
            foreach ($comps as $comp) {
                if (strtoupper((string) $comp->getAttribute('name')) === 'VEVENT') {
                    $supportsEvents = true;
                }
            }
            if (!$supportsEvents) {
                continue;
            }
            $href = trim((string) $xp->query('d:href', $resp)->item(0)?->textContent);
            $name = trim((string) $xp->query('.//d:displayname', $resp)->item(0)?->textContent);
            $privs = $xp->query('.//d:current-user-privilege-set//d:write | .//d:current-user-privilege-set//d:all | .//d:current-user-privilege-set//d:write-content', $resp);
            $hasPrivSet = $xp->query('.//d:current-user-privilege-set', $resp)->length > 0;
            $out[] = [
                'id' => self::resolve($res['url'], $href),
                'name' => $name !== '' ? $name : basename(rtrim($href, '/')),
                'writable' => !$hasPrivSet || $privs->length > 0,
            ];
        }
        if (!$out) {
            throw new \RuntimeException('Connected, but no event calendars were found on this account.');
        }
        return $out;
    }

    public function busy(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $urls = json_decode((string) ($this->account['calendars_json'] ?? ''), true);
        if (!is_array($urls) || !$urls) {
            $urls = array_column($this->listCalendars(), 'id');
        }
        $floating = new DateTimeZone((string) ($this->creds['timezone'] ?? 'UTC'));
        $out = [];
        foreach ($urls as $url) {
            foreach ($this->calendarData((string) $url, $from, $to) as $ics) {
                array_push($out, ...IcsParser::busyIntervals($ics, $from, $to, $floating));
            }
        }
        return $out;
    }

    /** @return list<string> */
    private function calendarData(string $url, DateTimeImmutable $from, DateTimeImmutable $to, bool $expand = true): array
    {
        $s = IcsBuilder::utc($from);
        $e = IcsBuilder::utc($to);
        $calData = $expand ? "<c:calendar-data><c:expand start=\"$s\" end=\"$e\"/></c:calendar-data>" : '<c:calendar-data/>';
        $body = '<?xml version="1.0" encoding="utf-8"?><c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">'
            . "<d:prop><d:getetag/>$calData</d:prop>"
            . '<c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT">'
            . "<c:time-range start=\"$s\" end=\"$e\"/>"
            . '</c:comp-filter></c:comp-filter></c:filter></c:calendar-query>';
        $res = $this->dav('REPORT', $url, $body, ['Depth' => '1']);
        if ($res['status'] !== 207) {
            if ($expand && $res['status'] >= 400 && $res['status'] < 500 && $res['status'] !== 401) {
                return $this->calendarData($url, $from, $to, false); // server can't expand; we expand RRULEs ourselves
            }
            throw new \RuntimeException("CalDAV busy lookup failed (HTTP {$res['status']}).");
        }
        $xp = $this->xpath($res['body']);
        $out = [];
        foreach ($xp ? $xp->query('//c:calendar-data') : [] as $node) {
            $out[] = $node->textContent;
        }
        return $out;
    }

    public function canWrite(): bool
    {
        return (string) ($this->account['calendar_ref'] ?? '') !== '';
    }

    public function createEvent(array $event): array
    {
        $collection = rtrim((string) $this->account['calendar_ref'], '/') . '/';
        $href = $collection . rawurlencode($event['uid']) . '.ics';
        $ics = IcsBuilder::event([
            'uid' => $event['uid'],
            'start' => $event['start'],
            'end' => $event['end'],
            'summary' => $event['summary'],
            'description' => $event['description'],
            'location' => $event['location'],
        ]);
        $res = $this->dav('PUT', $href, $ics, ['Content-Type' => 'text/calendar; charset=utf-8', 'If-None-Match' => '*']);
        if ($res['status'] < 200 || $res['status'] >= 300) {
            throw new \RuntimeException("CalDAV event create failed (HTTP {$res['status']}).");
        }
        // CalDAV has no attendee mail; SyncCal sends the invite email itself.
        return ['id' => $href, 'meeting_url' => null, 'invites_sent' => false];
    }

    public function deleteEvent(string $externalId): void
    {
        $res = $this->dav('DELETE', $externalId);
        if ($res['status'] >= 300 && $res['status'] !== 404) {
            throw new \RuntimeException("CalDAV delete failed (HTTP {$res['status']}).");
        }
    }
}
