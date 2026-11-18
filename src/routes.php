<?php

declare(strict_types=1);

use SyncCal\App;
use SyncCal\Booking\BookingService;
use SyncCal\Controllers\AdminController;
use SyncCal\Controllers\InstallController;
use SyncCal\Controllers\PublicController;
use SyncCal\Http\Request;
use SyncCal\Http\Response;
use SyncCal\Http\Router;

return static function (Router $router): void {
    $install = new InstallController();
    $router->get('/install', [$install, 'form']);
    $router->post('/install', [$install, 'submit']);

    $router->get('/', static fn () => Response::redirect(url('admin')));

    // ----- Admin -----
    $a = new AdminController();
    $router->get('/admin/login', [$a, 'loginForm']);
    $router->post('/admin/login', [$a, 'login']);
    $router->get('/admin/logout', [$a, 'logout']);
    $router->post('/admin/logout', [$a, 'logout']);
    $router->get('/admin', [$a, 'dashboard']);
    $router->post('/admin/bookings/{id}/cancel', [$a, 'cancelBooking']);

    $router->get('/admin/event-types', [$a, 'eventTypes']);
    $router->get('/admin/event-types/{id}', [$a, 'editEventType']);
    $router->post('/admin/event-types/save', [$a, 'saveEventType']);
    $router->post('/admin/event-types/{id}/delete', [$a, 'deleteEventType']);

    $router->get('/admin/calendars', [$a, 'calendars']);
    $router->post('/admin/calendars/caldav', [$a, 'addCaldav']);
    $router->post('/admin/calendars/ics', [$a, 'addIcs']);
    $router->post('/admin/calendars/{id}/update', [$a, 'updateAccount']);
    $router->post('/admin/calendars/{id}/test', [$a, 'testAccount']);
    $router->post('/admin/calendars/{id}/delete', [$a, 'deleteAccount']);
    $router->get('/oauth/{provider}/start', [$a, 'oauthStart']);
    $router->get('/oauth/{provider}/callback', [$a, 'oauthCallback']);

    $router->get('/admin/settings', [$a, 'settings']);
    $router->post('/admin/settings', [$a, 'saveSettings']);
    $router->post('/admin/settings/test-email', [$a, 'testEmail']);
    $router->get('/admin/embed', [$a, 'embed']);

    $router->get('/admin/workspaces', [$a, 'workspacesList']);
    $router->post('/admin/workspaces', [$a, 'createWorkspace']);
    $router->post('/admin/workspaces/{id}/switch', [$a, 'switchWorkspace']);
    $router->post('/admin/workspaces/{id}/delete', [$a, 'deleteWorkspace']);

    $router->get('/admin/account', [$a, 'accountPage']);
    $router->post('/admin/account', [$a, 'saveAccount']);

    // ----- Public API (used by widget.js) -----
    $p = new PublicController();
    $router->add('OPTIONS', '/api/v1/booking/{uid}/cancel', [$p, 'preflight']);
    $router->add('OPTIONS', '/api/v1/{ws}', [$p, 'preflight']);
    $router->add('OPTIONS', '/api/v1/{ws}/{type}', [$p, 'preflight']);
    $router->add('OPTIONS', '/api/v1/{ws}/{type}/slots', [$p, 'preflight']);
    $router->add('OPTIONS', '/api/v1/{ws}/{type}/book', [$p, 'preflight']);
    $router->get('/api/v1/booking/{uid}/ics', [$p, 'apiIcs']);
    $router->post('/api/v1/booking/{uid}/cancel', [$p, 'apiCancel']);
    $router->get('/api/v1/{ws}', [$p, 'apiWorkspace']);
    $router->get('/api/v1/{ws}/{type}', [$p, 'apiEventType']);
    $router->get('/api/v1/{ws}/{type}/slots', [$p, 'apiSlots']);
    $router->post('/api/v1/{ws}/{type}/book', [$p, 'apiBook']);

    // ----- Web cron fallback for hosts without cron access -----
    $router->get('/cron', static function (Request $r): Response {
        $key = (string) App::config('cron_key', '');
        if ($key === '' || !hash_equals($key, $r->str('key'))) {
            return Response::text('Forbidden', 403);
        }
        $sent = (new BookingService(App::db()))->sendReminders();
        App::db()->run('DELETE FROM busy_cache WHERE fetched_at < ?', [time() - 86400]);
        return Response::text("ok reminders=$sent");
    });

    // ----- Hosted booking pages -----
    $router->get('/b/{uid}', [$p, 'managePage']);
    $router->post('/b/{uid}/cancel', [$p, 'manageCancel']);
    $router->get('/{ws}', [$p, 'workspacePage']);
    $router->get('/{ws}/{type}', [$p, 'bookingPage']);
};
