<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · SyncCal</title>
<link rel="stylesheet" href="<?= e(url('assets/admin.css')) ?>">
</head>
<body>
<div class="auth-wrap">
  <div class="auth">
    <div class="logo" style="text-align:center;font-size:28px">Sync<span>Cal</span></div>
    <div class="card">
      <h1 style="font-size:20px">Sign in</h1>
      <?php if (!empty($_GET['installed'])): ?><div class="flash success">SyncCal is installed. Sign in with the admin account you just created.</div><?php endif; ?>
      <?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('admin/login')) ?>">
        <?= csrf_field() ?>
        <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username"></div>
        <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
        <button class="btn" style="width:100%;justify-content:center">Sign in</button>
      </form>
    </div>
  </div>
</div>
</body>
</html>
