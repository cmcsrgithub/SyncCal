<?php

declare(strict_types=1);

namespace SyncCal;

/**
 * Portable schema. Placeholders are swapped per driver so one definition serves MySQL and SQLite.
 */
final class Schema
{
    public const VERSION = 1;

    /** @return list<string> */
    public static function statements(string $driver): array
    {
        $map = $driver === 'sqlite'
            ? ['{pk}' => 'INTEGER PRIMARY KEY AUTOINCREMENT', '{fk}' => 'INTEGER', '{text}' => 'TEXT', '{engine}' => '']
            : ['{pk}' => 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY', '{fk}' => 'INT UNSIGNED', '{text}' => 'MEDIUMTEXT', '{engine}' => ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'];

        $sql = [
            "CREATE TABLE IF NOT EXISTS settings (
                k VARCHAR(64) NOT NULL PRIMARY KEY,
                v {text}
            ){engine}",

            "CREATE TABLE IF NOT EXISTS workspaces (
                id {pk},
                slug VARCHAR(64) NOT NULL UNIQUE,
                name VARCHAR(190) NOT NULL,
                timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
                brand_color VARCHAR(16) NOT NULL DEFAULT '#2563eb',
                logo_url VARCHAR(500) NULL,
                notify_email VARCHAR(190) NULL,
                allowed_origins {text} NULL,
                smtp_enc {text} NULL,
                created_at DATETIME NOT NULL
            ){engine}",

            "CREATE TABLE IF NOT EXISTS users (
                id {pk},
                workspace_id {fk} NULL,
                email VARCHAR(190) NOT NULL UNIQUE,
                name VARCHAR(190) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(16) NOT NULL DEFAULT 'owner',
                created_at DATETIME NOT NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
            ){engine}",

            "CREATE TABLE IF NOT EXISTS calendar_accounts (
                id {pk},
                workspace_id {fk} NOT NULL,
                provider VARCHAR(20) NOT NULL,
                label VARCHAR(190) NOT NULL,
                account_email VARCHAR(190) NULL,
                credentials_enc {text} NOT NULL,
                calendar_ref VARCHAR(500) NULL,
                calendars_json {text} NULL,
                available_json {text} NULL,
                check_busy SMALLINT NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'ok',
                last_error {text} NULL,
                last_synced_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
            ){engine}",

            "CREATE TABLE IF NOT EXISTS event_types (
                id {pk},
                workspace_id {fk} NOT NULL,
                slug VARCHAR(64) NOT NULL,
                title VARCHAR(190) NOT NULL,
                description {text} NULL,
                duration_min INT NOT NULL DEFAULT 30,
                slot_interval_min INT NOT NULL DEFAULT 30,
                buffer_before_min INT NOT NULL DEFAULT 0,
                buffer_after_min INT NOT NULL DEFAULT 0,
                min_notice_min INT NOT NULL DEFAULT 240,
                max_days_ahead INT NOT NULL DEFAULT 60,
                daily_limit INT NOT NULL DEFAULT 0,
                timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
                weekly_hours {text} NOT NULL,
                location_type VARCHAR(30) NOT NULL DEFAULT 'none',
                location_value VARCHAR(500) NULL,
                write_account_id {fk} NULL,
                questions {text} NULL,
                active SMALLINT NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                UNIQUE (workspace_id, slug),
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (write_account_id) REFERENCES calendar_accounts(id) ON DELETE SET NULL
            ){engine}",

            "CREATE TABLE IF NOT EXISTS date_overrides (
                id {pk},
                event_type_id {fk} NOT NULL,
                date VARCHAR(10) NOT NULL,
                intervals {text} NOT NULL,
                UNIQUE (event_type_id, date),
                FOREIGN KEY (event_type_id) REFERENCES event_types(id) ON DELETE CASCADE
            ){engine}",

            "CREATE TABLE IF NOT EXISTS bookings (
                id {pk},
                uid VARCHAR(40) NOT NULL UNIQUE,
                workspace_id {fk} NOT NULL,
                event_type_id {fk} NULL,
                title VARCHAR(190) NOT NULL,
                start_utc DATETIME NOT NULL,
                end_utc DATETIME NOT NULL,
                invitee_name VARCHAR(190) NOT NULL,
                invitee_email VARCHAR(190) NOT NULL,
                invitee_tz VARCHAR(64) NOT NULL DEFAULT 'UTC',
                answers {text} NULL,
                location {text} NULL,
                meeting_url VARCHAR(500) NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'confirmed',
                cancel_token VARCHAR(64) NOT NULL,
                cancel_reason {text} NULL,
                external_account_id {fk} NULL,
                external_event_id VARCHAR(500) NULL,
                invite_sent_by_provider SMALLINT NOT NULL DEFAULT 0,
                reminder_sent SMALLINT NOT NULL DEFAULT 0,
                ip VARCHAR(45) NULL,
                created_at DATETIME NOT NULL,
                cancelled_at DATETIME NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (event_type_id) REFERENCES event_types(id) ON DELETE SET NULL
            ){engine}",

            "CREATE TABLE IF NOT EXISTS busy_cache (
                cache_key VARCHAR(64) NOT NULL PRIMARY KEY,
                account_id {fk} NOT NULL,
                data {text} NOT NULL,
                fetched_at INT NOT NULL
            ){engine}",

            'CREATE INDEX idx_bookings_ws_start ON bookings (workspace_id, start_utc)',
            'CREATE INDEX idx_bookings_status_start ON bookings (status, start_utc)',
            'CREATE INDEX idx_busy_account ON busy_cache (account_id)',
        ];

        return array_map(static fn (string $s) => strtr($s, $map), $sql);
    }

    public static function migrate(Database $db): void
    {
        foreach (self::statements($db->driver) as $stmt) {
            try {
                $db->pdo->exec($stmt);
            } catch (\PDOException $e) {
                // CREATE INDEX has no portable IF NOT EXISTS; ignore "already exists".
                if (!str_starts_with($stmt, 'CREATE INDEX')) {
                    throw $e;
                }
            }
        }
        $db->run('DELETE FROM settings WHERE k = ?', ['schema_version']);
        $db->insert('settings', ['k' => 'schema_version', 'v' => (string) self::VERSION]);
    }
}
