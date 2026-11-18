<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateTimeInterface;

/**
 * Builds RFC 5545 VCALENDAR documents for email invites (REQUEST/CANCEL) and CalDAV PUTs.
 */
final class IcsBuilder
{
    /**
     * @param array{
     *   uid:string, start:DateTimeInterface, end:DateTimeInterface, summary:string,
     *   method?:string|null, description?:string, location?:string, url?:string,
     *   organizer_name?:string, organizer_email?:string, attendee_name?:string, attendee_email?:string,
     *   sequence?:int, status?:string
     * } $o
     */
    public static function event(array $o): string
    {
        $method = $o['method'] ?? null;
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//SyncCal//Booking Calendar//EN',
            'CALSCALE:GREGORIAN',
        ];
        if ($method) {
            $lines[] = 'METHOD:' . $method;
        }
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:' . $o['uid'];
        $lines[] = 'DTSTAMP:' . self::utc(new \DateTimeImmutable());
        $lines[] = 'DTSTART:' . self::utc($o['start']);
        $lines[] = 'DTEND:' . self::utc($o['end']);
        $lines[] = 'SUMMARY:' . self::text($o['summary']);
        if (!empty($o['description'])) {
            $lines[] = 'DESCRIPTION:' . self::text($o['description']);
        }
        if (!empty($o['location'])) {
            $lines[] = 'LOCATION:' . self::text($o['location']);
        }
        if (!empty($o['url'])) {
            $lines[] = 'URL:' . $o['url'];
        }
        if (!empty($o['organizer_email'])) {
            $lines[] = 'ORGANIZER;CN=' . self::param($o['organizer_name'] ?? $o['organizer_email']) . ':mailto:' . $o['organizer_email'];
        }
        if (!empty($o['attendee_email'])) {
            $lines[] = 'ATTENDEE;CN=' . self::param($o['attendee_name'] ?? $o['attendee_email'])
                . ';ROLE=REQ-PARTICIPANT;PARTSTAT=' . ($method === 'CANCEL' ? 'DECLINED' : 'NEEDS-ACTION')
                . ';RSVP=TRUE:mailto:' . $o['attendee_email'];
        }
        $lines[] = 'SEQUENCE:' . (int) ($o['sequence'] ?? 0);
        $lines[] = 'STATUS:' . ($o['status'] ?? ($method === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED'));
        $lines[] = 'TRANSP:OPAQUE';
        if ($method !== 'CANCEL') {
            $lines[] = 'BEGIN:VALARM';
            $lines[] = 'TRIGGER:-PT15M';
            $lines[] = 'ACTION:DISPLAY';
            $lines[] = 'DESCRIPTION:Reminder';
            $lines[] = 'END:VALARM';
        }
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    public static function utc(DateTimeInterface $dt): string
    {
        return gmdate('Ymd\THis\Z', $dt->getTimestamp());
    }

    public static function text(string $s): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $s);
    }

    private static function param(string $s): string
    {
        return '"' . str_replace('"', "'", $s) . '"';
    }

    /** Fold to 75 octets without splitting multibyte characters. */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $ch) {
            $limit = $out === '' ? 75 : 74;
            if (strlen($current . $ch) > $limit) {
                $out .= ($out === '' ? '' : "\r\n ") . $current;
                $current = '';
            }
            $current .= $ch;
        }
        return $out . "\r\n " . $current;
    }
}
