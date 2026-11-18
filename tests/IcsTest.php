<?php

declare(strict_types=1);

use SyncCal\Calendar\IcsBuilder;
use SyncCal\Calendar\IcsParser;

$utc = new DateTimeZone('UTC');
$ny = new DateTimeZone('America/New_York');

$feed = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n"
    . "BEGIN:VEVENT\r\nUID:a\r\nDTSTART:20261120T150000Z\r\nDTEND:20261120T160000Z\r\nSUMMARY:UTC meeting\r\nEND:VEVENT\r\n"
    . "BEGIN:VEVENT\r\nUID:b\r\nDTSTART;TZID=Eastern Standard Time:20261120T090000\r\nDURATION:PT30M\r\nSUMMARY:Windows TZ\r\nEND:VEVENT\r\n"
    . "BEGIN:VEVENT\r\nUID:c\r\nDTSTART;VALUE=DATE:20261121\r\nDTEND;VALUE=DATE:20261122\r\nSUMMARY:All day\r\nEND:VEVENT\r\n"
    . "BEGIN:VEVENT\r\nUID:d\r\nDTSTART:20261120T200000Z\r\nDTEND:20261120T210000Z\r\nTRANSP:TRANSPARENT\r\nSUMMARY:Free\r\nEND:VEVENT\r\n"
    . "BEGIN:VEVENT\r\nUID:e\r\nDTSTART;TZID=\"America/New_York\":20261116T120000\r\nDTEND;TZID=America/New_York:20261116T130000\r\n"
    . "RRULE:FREQ=WEEKLY;COUNT=4\r\nEXDATE;TZID=America/New_York:20261123T120000\r\nSUMMARY:Weekly lunch\r\n"
    . "BEGIN:VALARM\r\nTRIGGER:-PT5M\r\nACTION:DISPLAY\r\nEND:VALARM\r\nEND:VEVENT\r\n"
    . "BEGIN:VEVENT\r\nUID:e\r\nRECURRENCE-ID;TZID=America/New_York:20261130T120000\r\nDTSTART;TZID=America/New_York:20261130T140000\r\n"
    . "DTEND;TZID=America/New_York:20261130T150000\r\nSUMMARY:Moved lunch\r\nEND:VEVENT\r\n"
    . "BEGIN:VEVENT\r\nUID:f\r\nDTSTART:20261120T220000Z\r\nDTEND:20261120T230000Z\r\nSTATUS:CANCELLED\r\nEND:VEVENT\r\n"
    . "END:VCALENDAR\r\n";

return [
    'busy intervals from a mixed feed' => function () use ($feed, $ny, $utc) {
        $busy = IcsParser::busyIntervals($feed, new DateTimeImmutable('2026-11-15', $utc), new DateTimeImmutable('2026-12-15', $utc), $ny);
        $fmt = array_map(static fn ($b) => gmdate('m-d H:i', $b[0]) . '/' . gmdate('m-d H:i', $b[1]), $busy);
        sort($fmt);
        assert_eq([
            '11-16 17:00/11-16 18:00',  // weekly lunch #1 (EST)
            '11-20 14:00/11-20 14:30',  // Windows TZ, 9am EST
            '11-20 15:00/11-20 16:00',  // UTC meeting
            '11-21 05:00/11-22 05:00',  // all-day, floating in host tz
            '11-30 19:00/11-30 20:00',  // moved instance
            '12-07 17:00/12-07 18:00',  // weekly lunch #4
        ], $fmt);
    },
    'folded lines are unfolded' => function () use ($ny, $utc) {
        $ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:x\r\nDTSTART:20261120T15\r\n 0000Z\r\nDTEND:20261120T160000Z\r\nEND:VEVENT\r\nEND:VCALENDAR";
        $busy = IcsParser::busyIntervals($ics, new DateTimeImmutable('2026-11-01', $utc), new DateTimeImmutable('2026-12-01', $utc), $ny);
        assert_eq(1, count($busy));
    },
    'builder escapes, folds and round-trips' => function () use ($ny, $utc) {
        $long = str_repeat('Planning a trip to Côte d’Ivoire; flights, hotels, tours. ', 4);
        $ics = IcsBuilder::event([
            'method' => 'REQUEST', 'uid' => 'abc@synccal',
            'start' => new DateTimeImmutable('2026-11-20 15:00', $utc), 'end' => new DateTimeImmutable('2026-11-20 15:30', $utc),
            'summary' => 'Consult, with Ana', 'description' => $long . "\nLine 2",
            'organizer_email' => 'host@agency.test', 'organizer_name' => 'Agency', 'attendee_email' => 'ana@example.com', 'attendee_name' => 'Ana',
        ]);
        foreach (explode("\r\n", $ics) as $line) {
            assert_true(strlen($line) <= 75, 'line too long: ' . $line);
            assert_true(mb_check_encoding($line, 'UTF-8'), 'broken UTF-8 after folding');
        }
        assert_true(str_contains($ics, 'SUMMARY:Consult\, with Ana'));
        assert_true(str_contains($ics, 'METHOD:REQUEST'));
        $busy = IcsParser::busyIntervals($ics, new DateTimeImmutable('2026-11-20', $utc), new DateTimeImmutable('2026-11-21', $utc), $ny);
        assert_eq([[strtotime('2026-11-20 15:00 UTC'), strtotime('2026-11-20 15:30 UTC')]], $busy);
        $events = IcsParser::events($ics);
        assert_true(str_contains($events[0]['DESCRIPTION'][0]['value'], 'Ivoire\;'));
    },
];
