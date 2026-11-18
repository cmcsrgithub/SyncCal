<?php /** @var array $ws @var array $types */
$widget = url('widget.js');
$first = $types[0]['slug'] ?? '30min';
?>
<h1>Add to your website</h1>
<p class="muted" style="margin-top:-8px">Paste one of these snippets into any site: WordPress (Custom HTML block), Wix (Embed code), Squarespace (Code block), Webflow (Embed), Shopify or plain HTML.</p>

<div class="card">
  <h2>1. Inline calendar</h2>
  <p class="hint">Shows the booking calendar right on the page.</p>
  <pre>&lt;div data-synccal data-workspace="<?= e($ws['slug']) ?>" data-event="<?= e($first) ?>"&gt;&lt;/div&gt;
&lt;script src="<?= e($widget) ?>" async&gt;&lt;/script&gt;</pre>
  <p class="hint">Remove <code>data-event</code> to let visitors choose between all your booking types.</p>
</div>

<div class="card">
  <h2>2. Popup button</h2>
  <p class="hint">A button that opens the calendar in a popup.</p>
  <pre>&lt;button data-synccal-popup data-workspace="<?= e($ws['slug']) ?>" data-event="<?= e($first) ?>"&gt;Book a consultation&lt;/button&gt;
&lt;script src="<?= e($widget) ?>" async&gt;&lt;/script&gt;</pre>
</div>

<div class="card">
  <h2>3. Direct links</h2>
  <p class="hint">Share in emails, social bios or QR codes.</p>
  <ul>
    <li><a href="<?= e(url($ws['slug'])) ?>" target="_blank" rel="noopener"><?= e(url($ws['slug'])) ?></a> (all booking types)</li>
    <?php foreach ($types as $t): ?>
      <li><a href="<?= e(url($ws['slug'] . '/' . $t['slug'])) ?>" target="_blank" rel="noopener"><?= e(url($ws['slug'] . '/' . $t['slug'])) ?></a> (<?= e($t['title']) ?>)</li>
    <?php endforeach; ?>
  </ul>
</div>

<div class="card">
  <h2>Options</h2>
  <div class="tbl-wrap"><table>
    <thead><tr><th>Attribute</th><th>What it does</th></tr></thead>
    <tbody>
      <tr><td><code>data-color="#0f766e"</code></td><td>Override the brand color</td></tr>
      <tr><td><code>data-hide-header</code></td><td>Hide the business name and logo</td></tr>
      <tr><td><code>data-prefill-name</code>, <code>data-prefill-email</code></td><td>Pre-fill the form (for logged-in members)</td></tr>
    </tbody>
  </table></div>
  <p class="hint">Listen for bookings on your page with <code>window.addEventListener('synccal:booked', e =&gt; console.log(e.detail))</code>, e.g. to fire a Google Analytics conversion.</p>
</div>
