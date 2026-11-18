<?php

declare(strict_types=1);

namespace SyncCal;

use SyncCal\Booking\Availability;

/**
 * A workspace is one booking calendar owner: your travel agency, each client website, or a family.
 */
final class Workspaces
{
    public const RESERVED = ['admin', 'api', 'oauth', 'install', 'b', 'cron', 'assets', 'widget.js', 'favicon.ico', 'robots.txt'];

    public static function uniqueSlug(Database $db, string $wanted, ?int $ignoreId = null): string
    {
        $base = slugify($wanted);
        if (in_array($base, self::RESERVED, true)) {
            $base .= '-cal';
        }
        $slug = $base;
        for ($i = 2; ; $i++) {
            $row = $db->one('SELECT id FROM workspaces WHERE slug = ?', [$slug]);
            if (!$row || (int) $row['id'] === $ignoreId) {
                return $slug;
            }
            $slug = "$base-$i";
        }
    }

    /** @return array<string,mixed> the new workspace row */
    public static function create(Database $db, string $name, string $timezone, ?string $slug = null, ?string $notifyEmail = null): array
    {
        $row = [
            'slug' => self::uniqueSlug($db, $slug ?: $name),
            'name' => $name,
            'timezone' => valid_timezone($timezone) ? $timezone : 'UTC',
            'brand_color' => '#2563eb',
            'notify_email' => $notifyEmail,
            'created_at' => db_time(utc_now()),
        ];
        $row['id'] = $db->insert('workspaces', $row);

        self::createEventType($db, (int) $row['id'], [
            'title' => '30 Minute Meeting',
            'slug' => '30min',
            'description' => 'A quick call to talk through what you need.',
            'duration_min' => 30,
            'timezone' => $row['timezone'],
        ]);
        return $row;
    }

    /** @param array<string,mixed> $data */
    public static function createEventType(Database $db, int $workspaceId, array $data): int
    {
        return $db->insert('event_types', $data + [
            'workspace_id' => $workspaceId,
            'slot_interval_min' => $data['duration_min'] ?? 30,
            'buffer_before_min' => 0,
            'buffer_after_min' => 0,
            'min_notice_min' => 240,
            'max_days_ahead' => 60,
            'daily_limit' => 0,
            'weekly_hours' => json_encode(Availability::DEFAULT_HOURS),
            'location_type' => 'none',
            'questions' => json_encode([['label' => 'Anything we should know before we meet?', 'required' => false]]),
            'active' => 1,
            'created_at' => db_time(utc_now()),
        ]);
    }

    public static function createUser(Database $db, ?int $workspaceId, string $email, string $name, string $password, string $role = 'owner'): int
    {
        return $db->insert('users', [
            'workspace_id' => $workspaceId,
            'email' => strtolower(trim($email)),
            'name' => $name,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role,
            'created_at' => db_time(utc_now()),
        ]);
    }
}
