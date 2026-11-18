<?php /** @var array $ws @var array $et */ $pageTitle = $et['title'] . ' · ' . $ws['name']; require __DIR__ . '/_head.php'; ?>
<div class="wrap">
  <div data-synccal data-workspace="<?= e($ws['slug']) ?>" data-event="<?= e($et['slug']) ?>"></div>
  <div class="foot"><a href="<?= e(url($ws['slug'])) ?>">All booking options</a> · Powered by SyncCal</div>
</div>
<script src="<?= e(url('widget.js')) ?>" async></script>
</body></html>
