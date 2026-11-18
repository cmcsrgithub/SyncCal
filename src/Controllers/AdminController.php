<?php

declare(strict_types=1);

namespace SyncCal\Controllers;

use SyncCal\App;
use SyncCal\Auth;
use SyncCal\Booking\Availability;
use SyncCal\Booking\BookingService;
use SyncCal\Calendar\BusyService;
use SyncCal\Calendar\CalDavProvider;
use SyncCal\Calendar\IcsFeedProvider;
use SyncCal\Calendar\OAuth;
use SyncCal\Calendar\ProviderFactory;
use SyncCal\Crypto;
use SyncCal\Http\Request;
use SyncCal\Http\Response;
use SyncCal\Mail\Mailer;
use SyncCal\View;
use SyncCal\Workspaces;

final class AdminController
{
    private ?array $ws = null;

    // ---------- plumbing ----------

    /** Returns a redirect when not allowed, otherwise null. */
    private function guard(Request $r, bool $superOnly = false): ?Response
    {
        if (!Auth::user()) {
            return Response::redirect(url('admin/login'));
        }
        if ($r->method === 'POST' && !Auth::checkCsrf($r)) {
            Auth::flash('error', 'Your session expired. Please try again.');
            return Response::redirect(url('admin'));
        }
        if ($superOnly && !Auth::isSuper()) {
            return Response::redirect(url('admin'));
        }
        $this->ws = Auth::workspace();
        if (!$this->ws && !$superOnly) {
            return Response::redirect(url(Auth::isSuper() ? 'admin/workspaces' : 'admin/logout'));
        }
        return null;
    }

    private function page(string $view, string $title, array $vars = []): Response
    {
        $workspaces = Auth::isSuper() ? App::db()->all('SELECT id, name, slug FROM workspaces ORDER BY name') : [];
        return new Response(View::render('admin/' . $view, $vars + [
            'title' => $title,
            'ws' => $this->ws,
            'user' => Auth::user(),
            'workspaces' => $workspaces,
            'flashes' => Auth::takeFlashes(),
        ], 'admin/layout'));
    }

    private function back(string $path, string $type = '', string $msg = ''): Response
    {
        if ($msg !== '') {
            Auth::flash($type, $msg);
        }
        return Response::redirect(url($path), 303);
    }

    private function account(string $id): ?array
    {
        return App::db()->one('SELECT * FROM calendar_accounts WHERE id = ? AND workspace_id = ?', [(int) $id, $this->ws['id']]);
    }

    // ---------- auth ----------

    public function loginForm(Request $r): Response
    {
        if (Auth::user()) {
            return Response::redirect(url('admin'));
        }
        return new Response(View::render('admin/login', ['error' => null, 'email' => '']));
    }

    public function login(Request $r): Response
    {
        if (!Auth::checkCsrf($r)) {
            return new Response(View::render('admin/login', ['error' => 'Session expired, please try again.', 'email' => $r->str('email')]), 419);
        }
        if (Auth::attempt($r->str('email'), (string) $r->input('password', ''))) {
            return Response::redirect(url('admin'), 303);
        }
        return new Response(View::render('admin/login', ['error' => 'Incorrect email or password.', 'email' => $r->str('email')]), 401);
    }

    public function logout(Request $r): Response
    {
        Auth::logout();
        return Response::redirect(url('admin/login'), 303);
    }

    // ---------- dashboard & bookings ----------

    public function dashboard(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $db = App::db();
        $wsId = $this->ws['id'];
        $now = db_time(utc_now());
        $upcoming = $db->all("SELECT * FROM bookings WHERE workspace_id = ? AND status = 'confirmed' AND end_utc >= ? ORDER BY start_utc LIMIT 100", [$wsId, $now]);
        $recent = $db->all("SELECT * FROM bookings WHERE workspace_id = ? AND (status = 'cancelled' OR end_utc < ?) ORDER BY start_utc DESC LIMIT 20", [$wsId, $now]);
        $stats = [
            'upcoming' => count($upcoming),
            'week' => (int) $db->value("SELECT COUNT(*) FROM bookings WHERE workspace_id = ? AND status = 'confirmed' AND start_utc >= ? AND start_utc < ?", [$wsId, $now, db_time(utc_now()->modify('+7 days'))]),
            'calendars' => (int) $db->value('SELECT COUNT(*) FROM calendar_accounts WHERE workspace_id = ?', [$wsId]),
            'types' => (int) $db->value('SELECT COUNT(*) FROM event_types WHERE workspace_id = ? AND active = 1', [$wsId]),
        ];
        $errors = $db->all("SELECT * FROM calendar_accounts WHERE workspace_id = ? AND status = 'error'", [$wsId]);
        return $this->page('dashboard', 'Bookings', compact('upcoming', 'recent', 'stats', 'errors'));
    }

    public function cancelBooking(Request $r, string $id): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $b = App::db()->one('SELECT * FROM bookings WHERE id = ? AND workspace_id = ?', [(int) $id, $this->ws['id']]);
        if ($b) {
            (new BookingService(App::db()))->cancel($b, $r->str('reason'), $r->input('notify') !== '0');
        }
        return $this->back('admin', 'success', 'Booking cancelled.');
    }

    // ---------- event types ----------

    public function eventTypes(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $types = App::db()->all('SELECT * FROM event_types WHERE workspace_id = ? ORDER BY id', [$this->ws['id']]);
        return $this->page('event-types', 'Booking types', ['types' => $types]);
    }

    public function editEventType(Request $r, string $id = 'new'): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        if ($id === 'new') {
            $et = [
                'id' => null, 'title' => '', 'slug' => '', 'description' => '', 'duration_min' => 30, 'slot_interval_min' => 30,
                'buffer_before_min' => 0, 'buffer_after_min' => 0, 'min_notice_min' => 240, 'max_days_ahead' => 60, 'daily_limit' => 0,
                'timezone' => $this->ws['timezone'], 'weekly_hours' => json_encode(Availability::DEFAULT_HOURS),
                'location_type' => 'none', 'location_value' => '', 'write_account_id' => null,
                'questions' => json_encode([['label' => 'Anything we should know before we meet?', 'required' => false]]), 'active' => 1,
            ];
            $overrides = [];
        } else {
            $et = App::db()->one('SELECT * FROM event_types WHERE id = ? AND workspace_id = ?', [(int) $id, $this->ws['id']]);
            if (!$et) {
                return $this->back('admin/event-types');
            }
            $overrides = App::db()->all('SELECT * FROM date_overrides WHERE event_type_id = ? ORDER BY date', [$et['id']]);
        }
        $accounts = App::db()->all("SELECT * FROM calendar_accounts WHERE workspace_id = ? AND provider <> 'ics' ORDER BY id", [$this->ws['id']]);
        return $this->page('event-type-edit', $et['id'] ? 'Edit booking type' : 'New booking type', compact('et', 'overrides', 'accounts'));
    }

    public function saveEventType(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $db = App::db();
        $id = (int) $r->input('id', 0);
        $existing = $id ? $db->one('SELECT * FROM event_types WHERE id = ? AND workspace_id = ?', [$id, $this->ws['id']]) : null;
        $back = 'admin/event-types/' . ($existing ? $existing['id'] : 'new');

        $title = $r->str('title');
        if ($title === '') {
            return $this->back($back, 'error', 'Title is required.');
        }
        $slug = slugify($r->str('slug') ?: $title);
        $clash = $db->one('SELECT id FROM event_types WHERE workspace_id = ? AND slug = ?', [$this->ws['id'], $slug]);
        if ($clash && (int) $clash['id'] !== $id) {
            return $this->back($back, 'error', "The link \"$slug\" is already used by another booking type.");
        }

        try {
            $weekly = [];
            for ($d = 1; $d <= 7; $d++) {
                $weekly[(string) $d] = $r->input("day_on_$d") ? Availability::parseIntervals($r->str("hours_$d")) : [];
            }
            $overrides = [];
            foreach (preg_split('/\R/', $r->str('overrides')) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (!preg_match('/^(\d{4}-\d{2}-\d{2})\s*[:=]?\s*(.*)$/', $line, $m)) {
                    throw new \InvalidArgumentException("Date override \"$line\" should look like 2026-12-24: 09:00-12:00 (or \"closed\").");
                }
                $overrides[$m[1]] = Availability::parseIntervals($m[2]);
            }
        } catch (\InvalidArgumentException $e) {
            return $this->back($back, 'error', $e->getMessage());
        }

        $questions = [];
        foreach (preg_split('/\R/', $r->str('questions')) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $required = str_ends_with($line, '*');
                $questions[] = ['label' => rtrim($line, '* '), 'required' => $required];
            }
        }

        $locationType = array_key_exists($r->str('location_type'), BookingService::LOCATION_TYPES) ? $r->str('location_type') : 'none';
        $writeId = (int) $r->input('write_account_id', 0) ?: null;
        if ($writeId && !$this->account((string) $writeId)) {
            $writeId = null;
        }
        $duration = max(5, min(720, (int) $r->input('duration_min', 30)));
        $data = [
            'title' => mb_substr($title, 0, 190),
            'slug' => $slug,
            'description' => $r->str('description'),
            'duration_min' => $duration,
            'slot_interval_min' => max(5, min(720, (int) $r->input('slot_interval_min', $duration))),
            'buffer_before_min' => max(0, (int) $r->input('buffer_before_min', 0)),
            'buffer_after_min' => max(0, (int) $r->input('buffer_after_min', 0)),
            'min_notice_min' => (int) round(max(0, (float) $r->input('min_notice_hours', 4)) * 60),
            'max_days_ahead' => max(1, min(730, (int) $r->input('max_days_ahead', 60))),
            'daily_limit' => max(0, (int) $r->input('daily_limit', 0)),
            'timezone' => valid_timezone($r->str('timezone')) ? $r->str('timezone') : $this->ws['timezone'],
            'weekly_hours' => json_encode($weekly),
            'location_type' => $locationType,
            'location_value' => $r->str('location_value'),
            'write_account_id' => $writeId,
            'questions' => json_encode($questions, JSON_UNESCAPED_UNICODE),
            'active' => $r->input('active') ? 1 : 0,
        ];

        $db->transaction(function ($db) use (&$id, $existing, $data, $overrides) {
            if ($existing) {
                $db->update('event_types', $data, 'id = ?', [$id]);
            } else {
                $id = Workspaces::createEventType($db, (int) $this->ws['id'], $data);
            }
            $db->run('DELETE FROM date_overrides WHERE event_type_id = ?', [$id]);
            foreach ($overrides as $date => $intervals) {
                $db->insert('date_overrides', ['event_type_id' => $id, 'date' => $date, 'intervals' => json_encode($intervals)]);
            }
        });

        $warn = '';
        if (in_array($locationType, ['google_meet', 'teams'], true)) {
            $acct = $writeId ? $this->account((string) $writeId) : null;
            $need = $locationType === 'google_meet' ? 'google' : 'microsoft';
            if (!$acct || $acct['provider'] !== $need) {
                $warn = ' Note: ' . BookingService::LOCATION_TYPES[$locationType] . ' needs a connected ' . ProviderFactory::LABELS[$need] . ' account selected under "Add bookings to".';
            }
        }
        return $this->back("admin/event-types/$id", $warn ? 'warning' : 'success', 'Saved.' . $warn);
    }

    public function deleteEventType(Request $r, string $id): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        App::db()->run('DELETE FROM event_types WHERE id = ? AND workspace_id = ?', [(int) $id, $this->ws['id']]);
        return $this->back('admin/event-types', 'success', 'Booking type deleted.');
    }

    // ---------- calendars ----------

    public function calendars(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $accounts = App::db()->all('SELECT * FROM calendar_accounts WHERE workspace_id = ? ORDER BY id', [$this->ws['id']]);
        return $this->page('calendars', 'Connected calendars', [
            'accounts' => $accounts,
            'googleReady' => OAuth::configured('google'),
            'microsoftReady' => OAuth::configured('microsoft'),
            'presets' => CalDavProvider::PRESETS,
        ]);
    }

    /** @param array<string,mixed> $row */
    private function storeAccount(array $row): int
    {
        $row += ['workspace_id' => $this->ws['id'], 'check_busy' => 1, 'status' => 'ok', 'created_at' => db_time(utc_now())];
        $id = App::db()->insert('calendar_accounts', $row);
        $this->refreshCalendarList(App::db()->one('SELECT * FROM calendar_accounts WHERE id = ?', [$id]));
        return $id;
    }

    /** Fetch the account's calendars and pick sensible defaults (primary for writes, all for busy). */
    private function refreshCalendarList(array $account): ?string
    {
        try {
            $list = ProviderFactory::make($account)->listCalendars();
        } catch (\Throwable $e) {
            App::db()->update('calendar_accounts', ['status' => 'error', 'last_error' => $e->getMessage()], 'id = ?', [$account['id']]);
            return $e->getMessage();
        }
        $update = ['available_json' => json_encode($list), 'status' => 'ok', 'last_error' => null];
        if (empty($account['calendar_ref']) && $account['provider'] !== 'ics') {
            $primary = array_values(array_filter($list, static fn ($c) => !empty($c['primary']) && ($c['writable'] ?? true)));
            $writable = array_values(array_filter($list, static fn ($c) => $c['writable'] ?? true));
            $update['calendar_ref'] = ($primary[0] ?? $writable[0] ?? null)['id'] ?? null;
        }
        if (empty($account['calendars_json']) && $account['provider'] === 'caldav') {
            $update['calendars_json'] = json_encode(array_column($list, 'id'));
        }
        App::db()->update('calendar_accounts', $update, 'id = ?', [$account['id']]);
        return null;
    }

    private static function safeUrl(string $url): bool
    {
        $parts = parse_url($url);
        return in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) && !empty($parts['host']);
    }

    public function addCaldav(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $preset = $r->str('preset');
        $server = $r->str('server_url') ?: (CalDavProvider::PRESETS[$preset]['url'] ?? '');
        $username = $r->str('username');
        $password = (string) $r->input('password', '');
        if (!self::safeUrl($server) || $username === '' || $password === '') {
            return $this->back('admin/calendars', 'error', 'Server URL, username and password are required.');
        }
        $creds = ['server_url' => $server, 'username' => $username, 'password' => $password, 'timezone' => $this->ws['timezone']];
        $probe = ProviderFactory::make(['provider' => 'caldav', 'credentials_enc' => Crypto::encryptJson($creds)]);
        try {
            $probe->listCalendars();
        } catch (\Throwable $e) {
            return $this->back('admin/calendars', 'error', 'Could not connect: ' . $e->getMessage());
        }
        $label = CalDavProvider::PRESETS[$preset]['label'] ?? 'CalDAV';
        $this->storeAccount([
            'provider' => 'caldav',
            'label' => $r->str('label') ?: $label,
            'account_email' => $username,
            'credentials_enc' => Crypto::encryptJson($creds),
        ]);
        return $this->back('admin/calendars', 'success', "$label connected.");
    }

    public function addIcs(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $feed = IcsFeedProvider::normaliseUrl($r->str('url'));
        if (!self::safeUrl($feed)) {
            return $this->back('admin/calendars', 'error', 'Enter a valid https:// or webcal:// calendar address.');
        }
        $creds = ['url' => $feed, 'timezone' => $this->ws['timezone']];
        try {
            ProviderFactory::make(['provider' => 'ics', 'credentials_enc' => Crypto::encryptJson($creds)])
                ->busy(utc_now(), utc_now()->modify('+1 day'));
        } catch (\Throwable $e) {
            return $this->back('admin/calendars', 'error', 'Could not read that feed: ' . $e->getMessage());
        }
        $this->storeAccount([
            'provider' => 'ics',
            'label' => $r->str('label') ?: ((string) parse_url($feed, PHP_URL_HOST) . ' feed'),
            'credentials_enc' => Crypto::encryptJson($creds),
        ]);
        return $this->back('admin/calendars', 'success', 'Calendar feed added. Its events will now block availability.');
    }

    public function updateAccount(Request $r, string $id): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $acct = $this->account($id);
        if (!$acct) {
            return $this->back('admin/calendars');
        }
        if ($r->input('refresh')) {
            $err = $this->refreshCalendarList($acct);
            return $this->back('admin/calendars', $err ? 'error' : 'success', $err ? "Refresh failed: $err" : 'Calendar list refreshed.');
        }
        $available = array_column(json_decode((string) $acct['available_json'], true) ?: [], 'id');
        $check = array_values(array_intersect((array) $r->input('check', []), $available));
        $write = $r->str('calendar_ref');
        App::db()->update('calendar_accounts', [
            'label' => $r->str('label') ?: $acct['label'],
            'check_busy' => $r->input('check_busy') ? 1 : 0,
            'calendars_json' => $check ? json_encode($check) : null,
            'calendar_ref' => in_array($write, $available, true) ? $write : null,
        ], 'id = ?', [$acct['id']]);
        (new BusyService(App::db()))->forget((int) $acct['id']);
        return $this->back('admin/calendars', 'success', 'Calendar settings saved.');
    }

    public function testAccount(Request $r, string $id): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $acct = $this->account($id);
        if (!$acct) {
            return $this->back('admin/calendars');
        }
        try {
            $busy = ProviderFactory::make($acct)->busy(utc_now(), utc_now()->modify('+7 days'));
            App::db()->update('calendar_accounts', ['status' => 'ok', 'last_error' => null, 'last_synced_at' => db_time(utc_now())], 'id = ?', [$acct['id']]);
            return $this->back('admin/calendars', 'success', sprintf('"%s" is working: %d busy block(s) found in the next 7 days.', $acct['label'], count($busy)));
        } catch (\Throwable $e) {
            App::db()->update('calendar_accounts', ['status' => 'error', 'last_error' => $e->getMessage()], 'id = ?', [$acct['id']]);
            return $this->back('admin/calendars', 'error', 'Test failed: ' . $e->getMessage());
        }
    }

    public function deleteAccount(Request $r, string $id): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        App::db()->run('DELETE FROM busy_cache WHERE account_id = ?', [(int) $id]);
        App::db()->run('DELETE FROM calendar_accounts WHERE id = ? AND workspace_id = ?', [(int) $id, $this->ws['id']]);
        return $this->back('admin/calendars', 'success', 'Calendar disconnected.');
    }

    // ---------- OAuth (Google / Microsoft) ----------

    public function oauthStart(Request $r, string $provider): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        if (!OAuth::configured($provider)) {
            return $this->back('admin/calendars', 'error', ucfirst($provider) . ' is not configured yet. Add its client ID and secret to config.php (see docs/OAUTH-SETUP.md).');
        }
        $state = Crypto::token();
        $_SESSION['oauth'] = ['state' => $state, 'provider' => $provider, 'workspace_id' => $this->ws['id']];
        return Response::redirect(OAuth::authorizeUrl($provider, $state));
    }

    public function oauthCallback(Request $r, string $provider): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $pending = $_SESSION['oauth'] ?? null;
        unset($_SESSION['oauth']);
        if (!$pending || $pending['provider'] !== $provider || !hash_equals($pending['state'], $r->str('state'))) {
            return $this->back('admin/calendars', 'error', 'The sign-in link expired. Please try connecting again.');
        }
        if ($r->str('error') !== '') {
            return $this->back('admin/calendars', 'error', 'Connection cancelled: ' . ($r->str('error_description') ?: $r->str('error')));
        }
        $this->ws = App::db()->one('SELECT * FROM workspaces WHERE id = ?', [$pending['workspace_id']]);
        try {
            $tokens = OAuth::exchange($provider, $r->str('code'));
        } catch (\Throwable $e) {
            return $this->back('admin/calendars', 'error', 'Could not finish connecting: ' . $e->getMessage());
        }
        $email = $tokens['email'];
        unset($tokens['email']);

        $existing = App::db()->one('SELECT * FROM calendar_accounts WHERE workspace_id = ? AND provider = ? AND account_email = ?', [$this->ws['id'], $provider, $email]);
        if ($existing) {
            App::db()->update('calendar_accounts', ['credentials_enc' => Crypto::encryptJson($tokens), 'status' => 'ok', 'last_error' => null], 'id = ?', [$existing['id']]);
            $this->refreshCalendarList(App::db()->one('SELECT * FROM calendar_accounts WHERE id = ?', [$existing['id']]));
            return $this->back('admin/calendars', 'success', "Reconnected $email.");
        }
        $this->storeAccount([
            'provider' => $provider,
            'label' => ProviderFactory::LABELS[$provider] . ($email ? " ($email)" : ''),
            'account_email' => $email,
            'credentials_enc' => Crypto::encryptJson($tokens),
        ]);
        return $this->back('admin/calendars', 'success', "Connected $email.");
    }

    // ---------- settings / embed ----------

    public function settings(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $smtp = Crypto::decryptJson($this->ws['smtp_enc']);
        unset($smtp['password']);
        return $this->page('settings', 'Settings', ['smtp' => $smtp, 'presets' => Mailer::SMTP_PRESETS]);
    }

    public function saveSettings(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $name = $r->str('name');
        if ($name === '') {
            return $this->back('admin/settings', 'error', 'Business name is required.');
        }
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $r->str('brand_color')) ? $r->str('brand_color') : '#2563eb';
        $notify = $r->str('notify_email');
        if ($notify !== '' && !filter_var($notify, FILTER_VALIDATE_EMAIL)) {
            return $this->back('admin/settings', 'error', 'Notification email is not valid.');
        }
        $logo = $r->str('logo_url');
        $update = [
            'name' => mb_substr($name, 0, 190),
            'slug' => Workspaces::uniqueSlug(App::db(), $r->str('slug') ?: $name, (int) $this->ws['id']),
            'timezone' => valid_timezone($r->str('timezone')) ? $r->str('timezone') : $this->ws['timezone'],
            'brand_color' => $color,
            'logo_url' => $logo !== '' && self::safeUrl($logo) ? $logo : null,
            'notify_email' => $notify ?: null,
            'allowed_origins' => $r->str('allowed_origins') ?: null,
        ];

        $old = Crypto::decryptJson($this->ws['smtp_enc']);
        if ($r->str('smtp_host') === '') {
            $update['smtp_enc'] = null;
        } else {
            $update['smtp_enc'] = Crypto::encryptJson([
                'host' => $r->str('smtp_host'),
                'port' => (int) $r->input('smtp_port', 587),
                'encryption' => in_array($r->str('smtp_encryption'), ['ssl', 'tls', 'none'], true) ? $r->str('smtp_encryption') : 'tls',
                'username' => $r->str('smtp_username'),
                'password' => (string) $r->input('smtp_password', '') !== '' ? (string) $r->input('smtp_password') : ($old['password'] ?? ''),
                'from_email' => $r->str('smtp_from_email'),
                'from_name' => $r->str('smtp_from_name'),
            ]);
        }
        App::db()->update('workspaces', $update, 'id = ?', [$this->ws['id']]);
        return $this->back('admin/settings', 'success', 'Settings saved.');
    }

    public function testEmail(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $to = $this->ws['notify_email'] ?: Auth::user()['email'];
        try {
            Mailer::forWorkspace($this->ws)->send($to, $this->ws['name'], 'SyncCal test email', '<p>Your SyncCal email settings work.</p>', 'Your SyncCal email settings work.');
            return $this->back('admin/settings', 'success', "Test email sent to $to.");
        } catch (\Throwable $e) {
            return $this->back('admin/settings', 'error', 'Email failed: ' . $e->getMessage());
        }
    }

    public function embed(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $types = App::db()->all('SELECT * FROM event_types WHERE workspace_id = ? AND active = 1 ORDER BY id', [$this->ws['id']]);
        return $this->page('embed', 'Add to your website', ['types' => $types]);
    }

    // ---------- workspaces (agency / multi-client) ----------

    public function workspacesList(Request $r): Response
    {
        if ($g = $this->guard($r, true)) {
            return $g;
        }
        $list = App::db()->all(
            "SELECT w.*, (SELECT COUNT(*) FROM bookings b WHERE b.workspace_id = w.id AND b.status = 'confirmed') AS bookings,
                    (SELECT COUNT(*) FROM calendar_accounts c WHERE c.workspace_id = w.id) AS calendars
             FROM workspaces w ORDER BY w.name"
        );
        $owners = App::db()->all("SELECT id, email, name, workspace_id FROM users WHERE role <> 'super' ORDER BY email");
        return $this->page('workspaces', 'Client calendars', ['list' => $list, 'owners' => $owners]);
    }

    public function createWorkspace(Request $r): Response
    {
        if ($g = $this->guard($r, true)) {
            return $g;
        }
        $name = $r->str('name');
        if ($name === '') {
            return $this->back('admin/workspaces', 'error', 'Name is required.');
        }
        $email = strtolower($r->str('owner_email'));
        $password = (string) $r->input('owner_password', '');
        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
                return $this->back('admin/workspaces', 'error', 'Client login needs a valid email and a password of at least 8 characters.');
            }
            if (App::db()->one('SELECT id FROM users WHERE email = ?', [$email])) {
                return $this->back('admin/workspaces', 'error', 'A user with that email already exists.');
            }
        }
        $ws = App::db()->transaction(function ($db) use ($r, $name, $email, $password) {
            $ws = Workspaces::create($db, $name, $r->str('timezone'), $r->str('slug') ?: null, $email ?: null);
            if ($email !== '') {
                Workspaces::createUser($db, (int) $ws['id'], $email, $r->str('owner_name') ?: $name, $password, 'owner');
            }
            return $ws;
        });
        $_SESSION['workspace_id'] = $ws['id'];
        return $this->back('admin/calendars', 'success', "Created \"{$ws['name']}\". Connect its calendars next.");
    }

    public function switchWorkspace(Request $r, string $id): Response
    {
        if ($g = $this->guard($r, true)) {
            return $g;
        }
        if (App::db()->one('SELECT id FROM workspaces WHERE id = ?', [(int) $id])) {
            $_SESSION['workspace_id'] = (int) $id;
        }
        return $this->back('admin');
    }

    public function deleteWorkspace(Request $r, string $id): Response
    {
        if ($g = $this->guard($r, true)) {
            return $g;
        }
        if ((int) App::db()->value('SELECT COUNT(*) FROM workspaces') <= 1) {
            return $this->back('admin/workspaces', 'error', 'You need at least one calendar.');
        }
        if ($r->str('confirm') !== 'DELETE') {
            return $this->back('admin/workspaces', 'error', 'Type DELETE to confirm.');
        }
        App::db()->run('DELETE FROM workspaces WHERE id = ?', [(int) $id]);
        unset($_SESSION['workspace_id']);
        return $this->back('admin/workspaces', 'success', 'Calendar deleted.');
    }

    // ---------- account ----------

    public function accountPage(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        return $this->page('account', 'Your account');
    }

    public function saveAccount(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $user = Auth::user();
        if (!password_verify((string) $r->input('current_password', ''), $user['password_hash'])) {
            return $this->back('admin/account', 'error', 'Current password is incorrect.');
        }
        $new = (string) $r->input('new_password', '');
        if (strlen($new) < 8) {
            return $this->back('admin/account', 'error', 'New password must be at least 8 characters.');
        }
        App::db()->update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        return $this->back('admin/account', 'success', 'Password updated.');
    }
}
