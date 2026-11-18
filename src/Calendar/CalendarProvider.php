<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateTimeImmutable;

/**
 * Every calendar connector (Google, Microsoft, CalDAV, ICS feed) implements this.
 * Adding a new provider = one class + one line in ProviderFactory.
 */
interface CalendarProvider
{
    /**
     * Busy intervals as [startTs, endTs] pairs overlapping the range.
     * @return list<array{int,int}>
     */
    public function busy(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /** @return list<array{id:string,name:string,primary?:bool,writable?:bool}> */
    public function listCalendars(): array;

    public function canWrite(): bool;

    /**
     * Create the booked event on the host calendar.
     * @param array{uid:string,start:DateTimeImmutable,end:DateTimeImmutable,summary:string,description:string,
     *              location:string,attendee_name:string,attendee_email:string,conference:?string} $event
     * @return array{id:string,meeting_url:?string,invites_sent:bool}
     */
    public function createEvent(array $event): array;

    public function deleteEvent(string $externalId): void;
}
