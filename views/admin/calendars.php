<?php
/** @var array $ws @var array $accounts @var bool $googleReady @var bool $microsoftReady @var array $presets */
use SyncCal\Calendar\ProviderFactory;
?>
<h1>Connected calendars</h1>
<p class="muted" style="margin-top:-8px">Every calendar you connect is checked for busy time, so guests only see slots when you're free everywhere.</p>

<?php foreach ($accounts as $a):
    $available = json_decode((string) $a['available_json'], true) ?: [];
    $checked = json_decode((string) $a['calendars_json'], true) ?: [];
    $defaultCheck = $a['provider'] === 'google' ? ['primary'] : [];
?>
<div class="card">
  <div class="actions" style="justify-content:space-between">
    <div>
      <h2 style="margin:0"><?= e($a['label']) ?></h2>
      <div class="hint"><?= e(ProviderFactory::LABELS[$a['provider']] ?? $a['provider']) ?><?= $a['account_email'] ? ' · ' . e($a['account_email']) : '' ?>
        <?= $a['last_synced_at'] ? ' · last checked ' . e(fmt_local(from_db_time($a['last_synced_at']), $ws['timezone'], 'M j g:i A')) : '' ?></div>
    </div>
    <span class="badge <?= $a['status'] === 'ok' ? 'ok' : 'err' ?>"><?= $a['status'] === 'ok' ? 'Connected' : 'Needs attention' ?></span>
  </div>
  <?php if ($a['status'] !== 'ok' && $a['last_error']): ?><div class="flash error" style="margin-top:12px"><?= e($a['last_error']) ?></div><?php endif; ?>

  <form method="post" action="<?= e(url('admin/calendars/' . $a['id'] . '/update')) ?>" style="margin-top:14px">
    <?= csrf_field() ?>
    <div class="row">
      <div class="field"><label>Name</label><input type="text" name="label" value="<?= e($a['label']) ?>"></div>
      <?php if ($a['provider'] !== 'ics'): ?>
      <div class="field"><label>Add new bookings to</label>
        <select name="calendar_ref">
          <option value="">(none)</option>
          <?php foreach ($available as $c): if (!($c['writable'] ?? true)) continue; ?>
            <option value="<?= e($c['id']) ?>" <?= $c['id'] === $a['calendar_ref'] ? 'selected' : '' ?>><?= e($c['name']) ?><?= !empty($c['primary']) ? ' (primary)' : '' ?></option>
          <?php endforeach; ?>
        </select></div>
      <?php endif; ?>
    </div>
    <label class="check"><input type="checkbox" name="check_busy" value="1" <?= $a['check_busy'] ? 'checked' : '' ?>> Block my availability when this account is busy</label>
    <?php if ($a['provider'] !== 'ics' && count($available) > 1): ?>
      <details style="margin-top:10px"><summary>Which calendars count as busy?</summary>
        <div style="margin-top:8px">
        <?php foreach ($available as $c): $on = $checked ? in_array($c['id'], $checked, true) : (in_array($c['id'], $defaultCheck, true) || !empty($c['primary']) || $a['provider'] === 'caldav'); ?>
          <label class="check"><input type="checkbox" name="check[]" value="<?= e($c['id']) ?>" <?= $on ? 'checked' : '' ?>> <?= e($c['name']) ?></label>
        <?php endforeach; ?>
        </div>
      </details>
    <?php endif; ?>
    <div class="actions" style="margin-top:14px">
      <button class="btn sm">Save</button>
      <button class="btn ghost sm" name="refresh" value="1">Refresh calendar list</button>
      <button class="btn ghost sm" formaction="<?= e(url('admin/calendars/' . $a['id'] . '/test')) ?>">Test connection</button>
      <?php if (in_array($a['provider'], ['google', 'microsoft'], true)): ?>
        <a class="btn ghost sm" href="<?= e(url('oauth/' . $a['provider'] . '/start')) ?>">Reconnect</a>
      <?php endif; ?>
      <button class="btn danger sm" formaction="<?= e(url('admin/calendars/' . $a['id'] . '/delete')) ?>" onclick="return confirm('Disconnect this calendar?')">Disconnect</button>
    </div>
  </form>
</div>
<?php endforeach; ?>

<div class="card">
  <h2>Connect a calendar</h2>
  <div class="provider-grid">
    <div class="provider">
      <h3>Gmail / Google Workspace</h3>
      <p class="hint">Reads busy times, adds bookings, can create Google Meet links.</p>
      <?php if ($googleReady): ?><a class="btn sm" href="<?= e(url('oauth/google/start')) ?>">Connect Google</a>
      <?php else: ?><p class="hint"><strong>Setup needed:</strong> add a Google OAuth client ID to config.php. See <code>docs/OAUTH-SETUP.md</code>.</p><?php endif; ?>
    </div>
    <div class="provider">
      <h3>Outlook / Hotmail / Microsoft 365</h3>
      <p class="hint">Reads busy times, adds bookings, can create Teams links on work accounts.</p>
      <?php if ($microsoftReady): ?><a class="btn sm" href="<?= e(url('oauth/microsoft/start')) ?>">Connect Microsoft</a>
      <?php else: ?><p class="hint"><strong>Setup needed:</strong> add a Microsoft app ID to config.php. See <code>docs/OAUTH-SETUP.md</code>.</p><?php endif; ?>
    </div>
  </div>

  <details style="margin-top:18px" open>
    <summary>Yahoo, iCloud, Fastmail, Zoho, Nextcloud, cPanel (CalDAV)</summary>
    <form method="post" action="<?= e(url('admin/calendars/caldav')) ?>" style="margin-top:12px">
      <?= csrf_field() ?>
      <div class="row">
        <div class="field"><label for="preset">Provider</label>
          <select id="preset" name="preset" onchange="var p=this.options[this.selectedIndex];document.getElementById('server_url').value=p.dataset.url;document.getElementById('preset-help').textContent=p.dataset.help">
            <?php foreach ($presets as $k => $p): ?><option value="<?= e($k) ?>" data-url="<?= e($p['url']) ?>" data-help="<?= e($p['help']) ?>"><?= e($p['label']) ?></option><?php endforeach; ?>
          </select>
          <div class="hint" id="preset-help"><?= e(reset($presets)['help']) ?></div></div>
        <div class="field"><label for="server_url">Server URL</label><input id="server_url" type="url" name="server_url" value="<?= e(reset($presets)['url']) ?>"></div>
      </div>
      <div class="row">
        <div class="field"><label for="cd_user">Username / email</label><input id="cd_user" type="text" name="username" autocomplete="off" required></div>
        <div class="field"><label for="cd_pass">App password</label><input id="cd_pass" type="password" name="password" autocomplete="new-password" required></div>
        <div class="field"><label for="cd_label">Name (optional)</label><input id="cd_label" type="text" name="label" placeholder="Personal Yahoo"></div>
      </div>
      <button class="btn sm">Connect</button>
    </form>
  </details>

  <details style="margin-top:18px">
    <summary>Any other calendar: paste an iCal / ICS link (read-only)</summary>
    <p class="hint">Works with any calendar that can share a "secret address in iCal format": Google, Outlook "Publish calendar", Apple, Airbnb, school or team calendars. Its events block your availability, but bookings can't be written back to it.</p>
    <form method="post" action="<?= e(url('admin/calendars/ics')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="field"><label for="ics_url">Calendar address</label><input id="ics_url" type="text" name="url" placeholder="https://… .ics or webcal://…" required></div>
        <div class="field"><label for="ics_label">Name (optional)</label><input id="ics_label" type="text" name="label" placeholder="Team calendar"></div>
      </div>
      <button class="btn sm">Add feed</button>
    </form>
  </details>

  <p class="hint" style="margin-top:18px"><strong>What about POP3, IMAP and SMTP accounts?</strong> These protocols only carry email, not calendars. SyncCal handles them two ways: set the account up as your outgoing mail under <a href="<?= e(url('admin/settings')) ?>">Settings → Email</a>, and every booking emails a standard calendar invite (.ics) that any mail app can add with one click.</p>
</div>
