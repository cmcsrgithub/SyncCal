<?php /** @var array $ws @var array $b @var string $done */
$pageTitle = $b['title'] . ' · ' . $ws['name']; require __DIR__ . '/_head.php';
$start = from_db_time($b['start_utc']);
$past = $start <= utc_now();
$query = 'token=' . rawurlencode($b['cancel_token']);
?>
<div class="wrap" style="max-width:560px">
  <div class="card">
    <?php if ($b['status'] === 'cancelled'): ?>
      <h1>Booking cancelled</h1>
      <p class="muted"><?= $done ? 'Done. We\'ve let ' . e($ws['name']) . ' know.' : 'This booking was cancelled.' ?></p>
      <p><a class="btn" href="<?= e(url($ws['slug'])) ?>">Book a new time</a></p>
    <?php else: ?>
      <h1><?= e($b['title']) ?></h1>
      <p class="muted">with <?= e($ws['name']) ?></p>
      <p><strong><?= e(fmt_local($start, $b['invitee_tz'])) ?></strong><br>
        <?php if ($b['location']): ?><?= e($b['location']) ?><br><?php endif; ?>
        <?php if ($b['meeting_url']): ?><a href="<?= e($b['meeting_url']) ?>"><?= e($b['meeting_url']) ?></a><?php endif; ?></p>
      <p><a class="btn ghost" href="<?= e(url('api/v1/booking/' . $b['uid'] . '/ics?' . $query)) ?>">Download calendar file (.ics)</a></p>
      <?php if (!$past): ?>
        <form method="post" action="<?= e(url('b/' . $b['uid'] . '/cancel?' . $query)) ?>" onsubmit="return confirm('Cancel this booking?')" style="margin-top:20px;border-top:1px solid var(--line);padding-top:20px">
          <label for="reason" class="muted">Reason (optional)</label>
          <textarea id="reason" name="reason" rows="3"></textarea>
          <p><button class="btn" style="background:#b91c1c">Cancel booking</button>
            <a class="btn ghost" href="<?= e(url($ws['slug'])) ?>">Book another time</a></p>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
</body></html>
