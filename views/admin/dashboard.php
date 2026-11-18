<?php /** @var array $ws @var array $upcoming @var array $recent @var array $stats @var array $errors */ ?>
<h1>Bookings · <?= e($ws['name']) ?></h1>

<?php foreach ($errors as $acct): ?>
  <div class="flash error"><strong><?= e($acct['label']) ?></strong> has a sync problem: <?= e($acct['last_error']) ?> · <a href="<?= e(url('admin/calendars')) ?>">Fix it</a></div>
<?php endforeach; ?>

<div class="grid" style="margin-bottom:18px">
  <div class="stat"><b><?= $stats['week'] ?></b><span>Next 7 days</span></div>
  <div class="stat"><b><?= $stats['upcoming'] ?></b><span>Upcoming</span></div>
  <div class="stat"><b><?= $stats['calendars'] ?></b><span>Connected calendars</span></div>
  <div class="stat"><b><?= $stats['types'] ?></b><span>Active booking types</span></div>
</div>

<?php if ($stats['calendars'] === 0): ?>
  <div class="card">
    <h2>Get started</h2>
    <ol style="margin:0;padding-left:20px;line-height:1.9">
      <li><a href="<?= e(url('admin/calendars')) ?>">Connect your calendars</a> (Gmail, Outlook, Yahoo, iCloud…) so busy times are blocked.</li>
      <li><a href="<?= e(url('admin/event-types')) ?>">Set up a booking type</a> with your hours.</li>
      <li><a href="<?= e(url('admin/embed')) ?>">Copy the embed code</a> into your website.</li>
    </ol>
  </div>
<?php endif; ?>

<div class="card">
  <h2>Upcoming</h2>
  <?php if (!$upcoming): ?>
    <p class="muted">No upcoming bookings yet. Share your <a href="<?= e(url($ws['slug'])) ?>" target="_blank" rel="noopener">booking page</a>.</p>
  <?php else: ?>
  <div class="tbl-wrap"><table>
    <thead><tr><th>When (<?= e($ws['timezone']) ?>)</th><th>What</th><th>Who</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($upcoming as $b): ?>
      <tr>
        <td><?= e(fmt_local(from_db_time($b['start_utc']), $ws['timezone'], 'D M j, g:i A')) ?></td>
        <td><?= e($b['title']) ?><?php if ($b['location']): ?><div class="hint"><?= e($b['location']) ?></div><?php endif; ?>
          <?php foreach (json_decode((string) $b['answers'], true) ?: [] as $q => $a): if ($a === '') continue; ?>
            <div class="hint"><strong><?= e($q) ?>:</strong> <?= e($a) ?></div>
          <?php endforeach; ?>
        </td>
        <td><?= e($b['invitee_name']) ?><div class="hint"><a href="mailto:<?= e($b['invitee_email']) ?>"><?= e($b['invitee_email']) ?></a></div></td>
        <td>
          <form method="post" action="<?= e(url('admin/bookings/' . $b['id'] . '/cancel')) ?>" onsubmit="return confirm('Cancel this booking and email the invitee?')">
            <?= csrf_field() ?><input type="hidden" name="reason" value="Cancelled by <?= e($ws['name']) ?>">
            <button class="btn danger sm">Cancel</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<?php if ($recent): ?>
<div class="card">
  <h2>Past &amp; cancelled</h2>
  <div class="tbl-wrap"><table>
    <thead><tr><th>When</th><th>What</th><th>Who</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $b): ?>
      <tr>
        <td><?= e(fmt_local(from_db_time($b['start_utc']), $ws['timezone'], 'M j, Y g:i A')) ?></td>
        <td><?= e($b['title']) ?></td>
        <td><?= e($b['invitee_name']) ?></td>
        <td><span class="badge <?= $b['status'] === 'cancelled' ? 'err' : '' ?>"><?= $b['status'] === 'cancelled' ? 'Cancelled' : 'Completed' ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
