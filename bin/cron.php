<?php

/**
 * Run every 5–15 minutes from cPanel → Cron Jobs:
 *   php /home/USER/synccal/bin/cron.php >/dev/null 2>&1
 * Sends 24-hour reminders and prunes the busy-time cache.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use SyncCal\App;
use SyncCal\Booking\BookingService;

if (PHP_SAPI !== 'cli') {
    exit('CLI only. Use /cron?key=... for web cron.');
}

App::boot();
if (!App::installed()) {
    fwrite(STDERR, "SyncCal is not installed yet.\n");
    exit(1);
}

$sent = (new BookingService(App::db()))->sendReminders();
App::db()->run('DELETE FROM busy_cache WHERE fetched_at < ?', [time() - 86400]);
echo gmdate('c') . " reminders sent: $sent\n";
