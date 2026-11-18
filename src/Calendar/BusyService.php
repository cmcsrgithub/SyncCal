<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use DateTimeImmutable;
use SyncCal\Database;

/**
 * Consolidates busy time across every connected calendar in a workspace plus SyncCal's own bookings.
 * Provider results are cached briefly so a shared host isn't hammering Google/Microsoft on every widget view.
 */
final class BusyService
{
    public function __construct(private Database $db, private int $ttl = 300)
    {
    }

    /** @return list<array{int,int}> */
    public function forWorkspace(int $workspaceId, DateTimeImmutable $from, DateTimeImmutable $to, bool $fresh = false): array
    {
        $busy = [];
        $rows = $this->db->all(
            "SELECT start_utc, end_utc FROM bookings WHERE workspace_id = ? AND status = 'confirmed' AND start_utc < ? AND end_utc > ?",
            [$workspaceId, db_time($to), db_time($from)]
        );
        foreach ($rows as $r) {
            $busy[] = [from_db_time($r['start_utc'])->getTimestamp(), from_db_time($r['end_utc'])->getTimestamp()];
        }

        $accounts = $this->db->all('SELECT * FROM calendar_accounts WHERE workspace_id = ? AND check_busy = 1', [$workspaceId]);
        foreach ($accounts as $account) {
            array_push($busy, ...$this->forAccount($account, $from, $to, $fresh));
        }
        return $busy;
    }

    /**
     * @param array<string,mixed> $account
     * @return list<array{int,int}>
     */
    public function forAccount(array $account, DateTimeImmutable $from, DateTimeImmutable $to, bool $fresh = false): array
    {
        // Round to whole UTC days so repeated widget requests hit the same cache entry.
        $f = $from->setTime(0, 0);
        $t = $to->setTime(0, 0)->modify('+1 day');
        $key = hash('sha256', $account['id'] . '|' . $f->getTimestamp() . '|' . $t->getTimestamp() . '|' . ($account['calendars_json'] ?? ''));

        if (!$fresh) {
            $cached = $this->db->one('SELECT data, fetched_at FROM busy_cache WHERE cache_key = ?', [$key]);
            if ($cached && (int) $cached['fetched_at'] > time() - $this->ttl) {
                return json_decode($cached['data'], true) ?: [];
            }
        }

        try {
            $busy = ProviderFactory::make($account)->busy($f, $t);
            $this->db->run('DELETE FROM busy_cache WHERE cache_key = ?', [$key]);
            $this->db->insert('busy_cache', [
                'cache_key' => $key,
                'account_id' => $account['id'],
                'data' => json_encode($busy),
                'fetched_at' => time(),
            ]);
            if ($account['status'] !== 'ok') {
                $this->db->update('calendar_accounts', ['status' => 'ok', 'last_error' => null], 'id = ?', [$account['id']]);
            }
            $this->db->update('calendar_accounts', ['last_synced_at' => db_time(utc_now())], 'id = ?', [$account['id']]);
            return $busy;
        } catch (\Throwable $e) {
            // Fail open but loudly: the admin dashboard shows the error so the owner can reconnect.
            $this->db->update('calendar_accounts', ['status' => 'error', 'last_error' => substr($e->getMessage(), 0, 1000)], 'id = ?', [$account['id']]);
            log_line('calendar.log', "Account {$account['id']} ({$account['provider']}): " . $e->getMessage());
            $stale = $this->db->one('SELECT data FROM busy_cache WHERE cache_key = ?', [$key]);
            return $stale ? (json_decode($stale['data'], true) ?: []) : [];
        }
    }

    public function forget(int $accountId): void
    {
        $this->db->run('DELETE FROM busy_cache WHERE account_id = ?', [$accountId]);
    }
}
