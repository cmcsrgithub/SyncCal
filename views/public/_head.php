<?php /** @var string $pageTitle @var array|null $ws */ $brand = $ws['brand_color'] ?? '#2563eb'; ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<style>
:root { --brand: <?= e($brand) ?>; --bg: #f6f7fb; --panel: #fff; --text: #0f172a; --muted: #64748b; --line: #e2e8f0; color-scheme: light; }
@media (prefers-color-scheme: dark) { :root { --bg: #0b1120; --panel: #111827; --text: #e5e7eb; --muted: #94a3b8; --line: #1f2937; color-scheme: dark; } }
* { box-sizing: border-box; }
body { margin: 0; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--text); }
.wrap { max-width: 880px; margin: 0 auto; padding: 32px 16px; }
.card { background: var(--panel); border: 1px solid var(--line); border-radius: 14px; padding: 24px; margin-bottom: 16px; }
h1 { font-size: 26px; margin: 0 0 6px; } .muted { color: var(--muted); }
a { color: var(--brand); }
.btn { display: inline-block; background: var(--brand); color: #fff; border: 0; border-radius: 8px; padding: 10px 18px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
.btn.ghost { background: transparent; color: var(--text); border: 1px solid var(--line); }
.type { display: flex; justify-content: space-between; gap: 16px; align-items: center; text-decoration: none; color: inherit; border-left: 4px solid var(--brand); }
.type:hover { border-color: var(--brand); }
textarea, input { width: 100%; padding: 10px; border: 1px solid var(--line); border-radius: 8px; font: inherit; background: var(--panel); color: var(--text); }
.foot { text-align: center; color: var(--muted); font-size: 13px; margin-top: 24px; }
</style>
</head>
<body>
