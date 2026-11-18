<?php /** @var array $ws @var array $types */ ?>
<div class="actions" style="justify-content:space-between;margin-bottom:18px">
  <h1 style="margin:0">Booking types</h1>
  <a class="btn" href="<?= e(url('admin/event-types/new')) ?>">+ New booking type</a>
</div>
<div class="card">
  <?php if (!$types): ?><p class="muted">No booking types yet.</p><?php else: ?>
  <div class="tbl-wrap"><table>
    <thead><tr><th>Title</th><th>Length</th><th>Link</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($types as $t): ?>
      <tr>
        <td><strong><?= e($t['title']) ?></strong><div class="hint"><?= e(mb_strimwidth((string) $t['description'], 0, 90, '…')) ?></div></td>
        <td><?= (int) $t['duration_min'] ?> min</td>
        <td><a href="<?= e(url($ws['slug'] . '/' . $t['slug'])) ?>" target="_blank" rel="noopener">/<?= e($ws['slug'] . '/' . $t['slug']) ?></a></td>
        <td><span class="badge <?= $t['active'] ? 'ok' : '' ?>"><?= $t['active'] ? 'Active' : 'Hidden' ?></span></td>
        <td class="actions">
          <a class="btn ghost sm" href="<?= e(url('admin/event-types/' . $t['id'])) ?>">Edit</a>
          <form method="post" action="<?= e(url('admin/event-types/' . $t['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this booking type? Existing bookings are kept.')">
            <?= csrf_field() ?><button class="btn danger sm">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
