<?php
/** @var string $title @var string $content @var array|null $ws @var array $user @var array $workspaces @var array $flashes */
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
$nav = [
    'admin' => 'Bookings',
    'admin/event-types' => 'Booking types',
    'admin/calendars' => 'Calendars',
    'admin/embed' => 'Add to website',
    'admin/settings' => 'Settings',
];
$isOn = static function (string $p) use ($path): bool {
    $full = rtrim(base_path() . '/' . $p, '/');
    return $p === 'admin' ? rtrim($path, '/') === $full : str_starts_with($path, $full);
};
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · SyncCal</title>
<link rel="stylesheet" href="<?= e(url('assets/admin.css')) ?>">
<?php if ($ws): ?><style>:root{--brand: <?= e($ws['brand_color']) ?>}</style><?php endif; ?>
</head>
<body>
<div class="topbar"><div class="logo">Sync<span>Cal</span></div><button class="btn ghost sm" onclick="document.querySelector('.side').classList.toggle('open')">Menu</button></div>
<div class="shell">
  <aside class="side">
    <div class="logo">Sync<span>Cal</span></div>
    <?php if ($workspaces): ?>
      <form method="post" id="ws-switch" style="margin:0 0 10px">
        <?= csrf_field() ?>
        <label for="ws-select" class="muted" style="font-weight:500">Managing</label>
        <select id="ws-select" onchange="this.form.action='<?= e(url('admin/workspaces')) ?>/'+this.value+'/switch';this.form.submit()">
          <?php foreach ($workspaces as $w): ?>
            <option value="<?= (int) $w['id'] ?>" <?= $ws && (int) $w['id'] === (int) $ws['id'] ? 'selected' : '' ?>><?= e($w['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    <?php endif; ?>
    <?php foreach ($nav as $p => $label): ?>
      <a class="nav <?= $isOn($p) ? 'on' : '' ?>" href="<?= e(url($p)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <div class="sep"></div>
    <?php if (($user['role'] ?? '') === 'super'): ?>
      <a class="nav <?= $isOn('admin/workspaces') ? 'on' : '' ?>" href="<?= e(url('admin/workspaces')) ?>">Client calendars</a>
    <?php endif; ?>
    <a class="nav <?= $isOn('admin/account') ? 'on' : '' ?>" href="<?= e(url('admin/account')) ?>">Your account</a>
    <?php if ($ws): ?><a class="nav" href="<?= e(url($ws['slug'])) ?>" target="_blank" rel="noopener">View booking page ↗</a><?php endif; ?>
    <div class="foot">
      <?= e($user['email'] ?? '') ?><br>
      <form method="post" action="<?= e(url('admin/logout')) ?>" style="margin-top:6px"><?= csrf_field() ?><button class="btn ghost sm">Sign out</button></form>
    </div>
  </aside>
  <main class="main">
    <?php foreach ($flashes as [$type, $msg]): ?>
      <div class="flash <?= e($type) ?>"><?= e($msg) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
  </main>
</div>
</body>
</html>
