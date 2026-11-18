<?php /** @var array $ws @var array $types */ $pageTitle = 'Book with ' . $ws['name']; require __DIR__ . '/_head.php'; ?>
<div class="wrap">
  <div style="text-align:center;margin-bottom:24px">
    <?php if ($ws['logo_url']): ?><img src="<?= e($ws['logo_url']) ?>" alt="" style="max-height:56px;margin-bottom:10px"><?php endif; ?>
    <h1><?= e($ws['name']) ?></h1>
    <p class="muted">Choose a time that works for you.</p>
  </div>
  <?php if (!$types): ?><div class="card muted" style="text-align:center">No booking types are available right now.</div><?php endif; ?>
  <?php foreach ($types as $t): ?>
    <a class="card type" href="<?= e(url($ws['slug'] . '/' . $t['slug'])) ?>">
      <div><strong style="font-size:18px"><?= e($t['title']) ?></strong>
        <div class="muted"><?= (int) $t['duration_min'] ?> minutes<?= $t['description'] ? ' · ' . e(mb_strimwidth($t['description'], 0, 120, '…')) : '' ?></div></div>
      <span class="btn">Book</span>
    </a>
  <?php endforeach; ?>
  <div class="foot">Powered by SyncCal</div>
</div>
</body></html>
