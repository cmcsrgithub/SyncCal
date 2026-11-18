<?php /** @var array $values @var ?string $error @var array $problems @var ?string $manualConfig */
$v = static fn (string $k, string $d = '') => e($values[$k] ?? $d);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install SyncCal</title>
<link rel="stylesheet" href="<?= e(url('assets/admin.css')) ?>">
</head>
<body>
<div class="auth-wrap">
  <div class="auth" style="max-width:640px">
    <div class="logo" style="text-align:center;font-size:28px">Sync<span>Cal</span></div>
    <?php if ($manualConfig !== null): ?>
      <div class="card">
        <h1>Almost done</h1>
        <p>The database is ready, but this server wouldn't let SyncCal write <code>config.php</code>. In cPanel File Manager, create <code>config.php</code> in the SyncCal folder (next to <code>src/</code>) and paste this in:</p>
        <pre><?= e($manualConfig) ?></pre>
        <p><a class="btn" href="<?= e(url('admin/login?installed=1')) ?>">I've saved it, continue</a></p>
      </div>
    <?php else: ?>
    <div class="card">
      <h1>Set up SyncCal</h1>
      <?php foreach ($problems as $p): ?><div class="flash warning"><?= e($p) ?></div><?php endforeach; ?>
      <?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('install')) ?>">
        <div class="field"><label for="app_url">Site address</label><input id="app_url" type="url" name="app_url" value="<?= $v('app_url') ?>" required>
          <div class="hint">Where SyncCal lives, e.g. https://book.youragency.com</div></div>

        <h2 style="margin-top:20px">Database</h2>
        <div class="field"><label for="driver">Type</label>
          <select id="driver" name="driver" onchange="document.getElementById('mysql').style.display=this.value==='mysql'?'':'none'">
            <option value="mysql" <?= ($values['driver'] ?? '') === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB (recommended on cPanel)</option>
            <option value="sqlite" <?= ($values['driver'] ?? '') === 'sqlite' ? 'selected' : '' ?>>SQLite file (testing / very small sites)</option>
          </select></div>
        <div id="mysql" style="<?= ($values['driver'] ?? 'mysql') === 'sqlite' ? 'display:none' : '' ?>">
          <p class="hint">Create these in cPanel → MySQL® Database Wizard, and give the user ALL PRIVILEGES.</p>
          <div class="row">
            <div class="field"><label for="host">Host</label><input id="host" type="text" name="host" value="<?= $v('host', 'localhost') ?>"></div>
            <div class="field"><label for="port">Port</label><input id="port" type="number" name="port" value="<?= $v('port', '3306') ?>"></div>
          </div>
          <div class="row">
            <div class="field"><label for="database">Database name</label><input id="database" type="text" name="database" value="<?= $v('database') ?>"></div>
            <div class="field"><label for="username">Database user</label><input id="username" type="text" name="username" value="<?= $v('username') ?>" autocomplete="off"></div>
            <div class="field"><label for="password">Database password</label><input id="password" type="password" name="password" autocomplete="new-password"></div>
          </div>
        </div>

        <h2 style="margin-top:20px">Your business</h2>
        <div class="row">
          <div class="field"><label for="business">Business name</label><input id="business" type="text" name="business" value="<?= $v('business') ?>" required placeholder="Wanderlust Travel"></div>
          <div class="field"><label for="timezone">Timezone</label>
            <select id="timezone" name="timezone"><?php foreach (DateTimeZone::listIdentifiers() as $tz): ?><option <?= $tz === ($values['timezone'] ?? '') ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></div>
        </div>

        <h2 style="margin-top:20px">Admin login</h2>
        <div class="row">
          <div class="field"><label for="admin_name">Your name</label><input id="admin_name" type="text" name="admin_name" value="<?= $v('admin_name') ?>" required></div>
          <div class="field"><label for="admin_email">Email</label><input id="admin_email" type="email" name="admin_email" value="<?= $v('admin_email') ?>" required></div>
          <div class="field"><label for="admin_password">Password</label><input id="admin_password" type="password" name="admin_password" required minlength="8" autocomplete="new-password"></div>
        </div>
        <button class="btn" style="width:100%;justify-content:center;margin-top:8px">Install</button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
