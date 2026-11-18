<?php

declare(strict_types=1);

use SyncCal\App;
use SyncCal\Calendar\ProviderFactory;
use SyncCal\Crypto;
use SyncCal\Database;
use SyncCal\Http\HttpClient;
use SyncCal\Mail\Mailer;
use SyncCal\Schema;

function fresh_app(): void
{
    App::boot([
        'app_url' => 'https://book.test',
        'app_key' => 'base64:' . base64_encode(str_repeat('k', 32)),
        'db' => ['driver' => 'sqlite', 'path' => ':memory:'],
        'mail' => ['transport' => 'array', 'from_email' => 'bookings@book.test'],
    ]);
    $db = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
    App::setDb($db);
    Schema::migrate($db);
    Mailer::$sent = [];
    ProviderFactory::$override = null;
    HttpClient::$fake = null;
}

function assert_true(bool $cond, string $msg = 'Expected true'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function assert_eq(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assert_throws(callable $fn, string $contains = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($contains !== '' && stripos($e->getMessage(), $contains) === false) {
            throw new RuntimeException("Exception message \"{$e->getMessage()}\" does not contain \"$contains\"");
        }
        return;
    }
    throw new RuntimeException('Expected an exception');
}

function utc(string $s): DateTimeImmutable
{
    return new DateTimeImmutable($s, new DateTimeZone('UTC'));
}

/** Seed a workspace + event type. Returns [ws, et]. */
function seed(array $et = [], array $ws = []): array
{
    $db = App::db();
    $w = SyncCal\Workspaces::create($db, $ws['name'] ?? 'Wanderlust Travel', $ws['timezone'] ?? 'America/New_York', null, $ws['notify_email'] ?? 'owner@agency.test');
    $id = (int) $db->value('SELECT id FROM event_types WHERE workspace_id = ?', [$w['id']]);
    if ($et) {
        $db->update('event_types', $et, 'id = ?', [$id]);
    }
    return [$db->one('SELECT * FROM workspaces WHERE id = ?', [$w['id']]), $db->one('SELECT * FROM event_types WHERE id = ?', [$id])];
}

/** Attach a fake calendar account whose busy blocks are given. */
function fake_account(int $wsId, array $busy, string $provider = 'google', bool $write = true): array
{
    $db = App::db();
    $id = $db->insert('calendar_accounts', [
        'workspace_id' => $wsId, 'provider' => $provider, 'label' => 'Fake', 'account_email' => 'host@example.com',
        'credentials_enc' => Crypto::encryptJson([]), 'check_busy' => 1, 'status' => 'ok', 'created_at' => db_time(utc_now()),
    ]);
    $fake = new FakeProvider($busy, $write);
    ProviderFactory::$override = static fn () => $fake;
    return [$db->one('SELECT * FROM calendar_accounts WHERE id = ?', [$id]), $fake];
}

class FakeProviderBase implements SyncCal\Calendar\CalendarProvider
{
    public array $created = [];
    public array $deleted = [];
    public int $busyCalls = 0;

    public function __construct(public array $busyBlocks, private bool $write = true)
    {
    }

    public function busy(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $this->busyCalls++;
        return array_map(static fn ($b) => [utc($b[0])->getTimestamp(), utc($b[1])->getTimestamp()], $this->busyBlocks);
    }

    public function listCalendars(): array
    {
        return [['id' => 'primary', 'name' => 'Primary', 'primary' => true, 'writable' => true]];
    }

    public function canWrite(): bool
    {
        return $this->write;
    }

    public function createEvent(array $event): array
    {
        $this->created[] = $event;
        return ['id' => 'evt_' . count($this->created), 'meeting_url' => $event['conference'] ? 'https://meet.example/abc' : null, 'invites_sent' => true];
    }

    public function deleteEvent(string $externalId): void
    {
        $this->deleted[] = $externalId;
    }
}

final class FakeProvider extends FakeProviderBase
{
}
