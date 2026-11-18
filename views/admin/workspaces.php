<?php /** @var array $list @var array $owners */ ?>
<h1>Client calendars</h1>
<p class="muted" style="margin-top:-8px">Each calendar is fully separate: its own connected accounts, hours, branding, email settings and embed code. Create one for your agency, one for each client website, or one for a family.</p>

<div class="card">
  <div class="tbl-wrap"><table>
    <thead><tr><th>Name</th><th>Booking page</th><th>Calendars</th><th>Bookings</th><th>Client login</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $w):
        $logins = array_filter($owners, static fn ($o) => (int) $o['workspace_id'] === (int) $w['id']); ?>
      <tr>
        <td><strong><?= e($w['name']) ?></strong><div class="hint"><?= e($w['timezone']) ?></div></td>
        <td><a href="<?= e(url($w['slug'])) ?>" target="_blank" rel="noopener">/<?= e($w['slug']) ?></a></td>
        <td><?= (int) $w['calendars'] ?></td>
        <td><?= (int) $w['bookings'] ?></td>
        <td><?= $logins ? e(implode(', ', array_column($logins, 'email'))) : '<span class="muted">none</span>' ?></td>
        <td class="actions">
          <form method="post" action="<?= e(url('admin/workspaces/' . $w['id'] . '/switch')) ?>"><?= csrf_field() ?><button class="btn ghost sm">Manage</button></form>
          <details><summary class="muted" style="font-weight:400;font-size:13px">Delete</summary>
            <form method="post" action="<?= e(url('admin/workspaces/' . $w['id'] . '/delete')) ?>" style="margin-top:6px">
              <?= csrf_field() ?><input type="text" name="confirm" placeholder="Type DELETE" style="width:120px"> <button class="btn danger sm">Delete</button>
            </form></details>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="card">
  <h2>New calendar</h2>
  <form method="post" action="<?= e(url('admin/workspaces')) ?>">
    <?= csrf_field() ?>
    <div class="row">
      <div class="field"><label for="name">Business or family name</label><input id="name" type="text" name="name" required placeholder="Sunrise Dental"></div>
      <div class="field"><label for="slug">Page address (optional)</label><input id="slug" type="text" name="slug" placeholder="sunrise-dental"></div>
      <div class="field"><label for="timezone">Timezone</label>
        <select id="timezone" name="timezone"><?php foreach (DateTimeZone::listIdentifiers() as $tz): ?><option <?= $tz === 'America/New_York' ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></div>
    </div>
    <p class="hint">Optional: give the client their own login so they can manage their bookings and connect their own calendars.</p>
    <div class="row">
      <div class="field"><label for="owner_name">Client name</label><input id="owner_name" type="text" name="owner_name"></div>
      <div class="field"><label for="owner_email">Client email</label><input id="owner_email" type="email" name="owner_email" autocomplete="off"></div>
      <div class="field"><label for="owner_password">Client password</label><input id="owner_password" type="password" name="owner_password" autocomplete="new-password" minlength="8"></div>
    </div>
    <button class="btn">Create calendar</button>
  </form>
</div>
