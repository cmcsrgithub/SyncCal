<?php /** @var array $user */ ?>
<h1>Your account</h1>
<div class="card" style="max-width:520px">
  <p><strong><?= e($user['name']) ?></strong><br><span class="muted"><?= e($user['email']) ?> · <?= $user['role'] === 'super' ? 'Administrator (all calendars)' : 'Calendar owner' ?></span></p>
  <form method="post" action="<?= e(url('admin/account')) ?>">
    <?= csrf_field() ?>
    <div class="field"><label for="cp">Current password</label><input id="cp" type="password" name="current_password" required autocomplete="current-password"></div>
    <div class="field"><label for="np">New password</label><input id="np" type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
    <button class="btn">Change password</button>
  </form>
</div>
