<?php /** @var array $ws @var array $smtp @var array $presets */ ?>
<h1>Settings</h1>
<form method="post" action="<?= e(url('admin/settings')) ?>">
  <?= csrf_field() ?>
  <div class="card">
    <h2>Business &amp; branding</h2>
    <div class="row">
      <div class="field"><label for="name">Business name</label><input id="name" type="text" name="name" value="<?= e($ws['name']) ?>" required></div>
      <div class="field"><label for="slug">Booking page address</label><input id="slug" type="text" name="slug" value="<?= e($ws['slug']) ?>">
        <div class="hint"><?= e(url($ws['slug'])) ?></div></div>
    </div>
    <div class="row">
      <div class="field"><label for="timezone">Timezone</label>
        <select id="timezone" name="timezone"><?php foreach (DateTimeZone::listIdentifiers() as $tz): ?><option <?= $tz === $ws['timezone'] ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="brand_color">Brand color</label><input id="brand_color" type="color" name="brand_color" value="<?= e($ws['brand_color']) ?>" style="height:40px;width:80px;padding:2px"></div>
      <div class="field"><label for="logo_url">Logo URL</label><input id="logo_url" type="url" name="logo_url" value="<?= e($ws['logo_url']) ?>" placeholder="https://example.com/logo.png"></div>
    </div>
    <div class="field"><label for="notify_email">Send booking notifications to</label><input id="notify_email" type="email" name="notify_email" value="<?= e($ws['notify_email']) ?>">
      <div class="hint">Also used as the reply-to address on emails to your guests.</div></div>
    <div class="field"><label for="allowed_origins">Websites allowed to embed this calendar</label>
      <textarea id="allowed_origins" name="allowed_origins" placeholder="https://www.mytravelagency.com&#10;https://mytravelagency.com"><?= e($ws['allowed_origins']) ?></textarea>
      <div class="hint">One per line. Leave empty to allow any website.</div></div>
  </div>

  <div class="card">
    <h2>Email (SMTP)</h2>
    <p class="hint" style="margin-top:-6px">Send confirmations from your own mailbox: Gmail, Outlook, Yahoo, iCloud, Zoho or your cPanel email. Leave the server empty to use the server's default mail. Gmail and Yahoo need an <strong>app password</strong>, not your normal password.</p>
    <div class="field"><label for="smtp_preset">Quick setup</label>
      <select id="smtp_preset" onchange="var p=this.options[this.selectedIndex].dataset;if(p.host){smtp_host.value=p.host;smtp_port.value=p.port;smtp_encryption.value=p.enc}">
        <option value="">Choose a provider…</option>
        <?php foreach ($presets as $k => $p): ?><option data-host="<?= e($p['host']) ?>" data-port="<?= (int) $p['port'] ?>" data-enc="<?= e($p['encryption']) ?>"><?= e($p['label']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="row">
      <div class="field"><label for="smtp_host">SMTP server</label><input id="smtp_host" type="text" name="smtp_host" value="<?= e($smtp['host'] ?? '') ?>" placeholder="smtp.gmail.com"></div>
      <div class="field"><label for="smtp_port">Port</label><input id="smtp_port" type="number" name="smtp_port" value="<?= e($smtp['port'] ?? 587) ?>"></div>
      <div class="field"><label for="smtp_encryption">Security</label>
        <select id="smtp_encryption" name="smtp_encryption"><?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None (25)'] as $k => $l): ?><option value="<?= $k ?>" <?= ($smtp['encryption'] ?? 'tls') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="row">
      <div class="field"><label for="smtp_username">Username</label><input id="smtp_username" type="text" name="smtp_username" value="<?= e($smtp['username'] ?? '') ?>" autocomplete="off"></div>
      <div class="field"><label for="smtp_password">Password</label><input id="smtp_password" type="password" name="smtp_password" placeholder="<?= !empty($ws['smtp_enc']) ? '(unchanged)' : '' ?>" autocomplete="new-password"></div>
    </div>
    <div class="row">
      <div class="field"><label for="smtp_from_email">From email</label><input id="smtp_from_email" type="email" name="smtp_from_email" value="<?= e($smtp['from_email'] ?? '') ?>" placeholder="bookings@yourdomain.com"></div>
      <div class="field"><label for="smtp_from_name">From name</label><input id="smtp_from_name" type="text" name="smtp_from_name" value="<?= e($smtp['from_name'] ?? '') ?>" placeholder="<?= e($ws['name']) ?>"></div>
    </div>
  </div>
  <div class="actions">
    <button class="btn">Save settings</button>
    <button class="btn ghost" formaction="<?= e(url('admin/settings/test-email')) ?>">Send test email</button>
  </div>
</form>
