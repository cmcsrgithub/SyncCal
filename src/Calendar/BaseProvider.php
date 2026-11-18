<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use SyncCal\App;
use SyncCal\Crypto;

abstract class BaseProvider implements CalendarProvider
{
    /** @var array<string,mixed> */
    protected array $creds;

    /** @param array<string,mixed> $account row from calendar_accounts */
    public function __construct(protected array $account)
    {
        $this->creds = Crypto::decryptJson($account['credentials_enc'] ?? null);
    }

    protected function saveCredentials(): void
    {
        if (!empty($this->account['id'])) {
            App::db()->update('calendar_accounts', ['credentials_enc' => Crypto::encryptJson($this->creds)], 'id = ?', [$this->account['id']]);
        }
        $this->account['credentials_enc'] = Crypto::encryptJson($this->creds);
    }

    /** Calendars whose events block availability. */
    protected function calendarsToCheck(string $default): array
    {
        $list = json_decode((string) ($this->account['calendars_json'] ?? ''), true);
        return is_array($list) && $list ? array_values($list) : [$default];
    }

    protected function writeCalendar(string $default): string
    {
        $ref = (string) ($this->account['calendar_ref'] ?? '');
        return $ref !== '' ? $ref : $default;
    }

    public function canWrite(): bool
    {
        return true;
    }
}
