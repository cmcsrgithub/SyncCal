<?php
/** @var array $ws @var array $et @var array $overrides @var array $accounts */
use SyncCal\Booking\Availability;
use SyncCal\Booking\BookingService;
use SyncCal\Calendar\ProviderFactory;

$weekly = json_decode((string) $et['weekly_hours'], true) ?: Availability::DEFAULT_HOURS;
$dayNames = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$overrideText = implode("\n", array_map(
    static fn ($o) => $o['date'] . ': ' . (($i = json_decode($o['intervals'], true)) ? Availability::formatIntervals($i) : 'closed'),
    $overrides
));
$questionText = implode("\n", array_map(
    static fn ($q) => $q['label'] . (!empty($q['required']) ? '*' : ''),
    json_decode((string) $et['questions'], true) ?: []
));
?>
<p><a href="<?= e(url('admin/event-types')) ?>">← Booking types</a></p>
<h1><?= $et['id'] ? 'Edit: ' . e($et['title']) : 'New booking type' ?></h1>

<form method="post" action="<?= e(url('admin/event-types/save')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $et['id'] ?>">

  <div class="card">
    <h2>Details</h2>
    <div class="row">
      <div class="field"><label for="title">Title</label><input id="title" type="text" name="title" value="<?= e($et['title']) ?>" placeholder="Trip planning consultation" required></div>
      <div class="field"><label for="slug">Link</label><input id="slug" type="text" name="slug" value="<?= e($et['slug']) ?>" placeholder="consultation">
        <div class="hint"><?= e(url($ws['slug'] . '/')) ?><b><?= e($et['slug'] ?: '…') ?></b></div></div>
    </div>
    <div class="field"><label for="description">Description</label><textarea id="description" name="description" placeholder="What will you cover in this meeting?"><?= e($et['description']) ?></textarea></div>
    <div class="row">
      <div class="field"><label for="duration_min">Length (minutes)</label><input id="duration_min" type="number" min="5" max="720" name="duration_min" value="<?= (int) $et['duration_min'] ?>"></div>
      <div class="field"><label for="slot_interval_min">Start times every (minutes)</label><input id="slot_interval_min" type="number" min="5" max="720" name="slot_interval_min" value="<?= (int) $et['slot_interval_min'] ?>"></div>
      <div class="field"><label for="tz">Timezone for these hours</label>
        <select id="tz" name="timezone"><?php foreach (DateTimeZone::listIdentifiers() as $tz): ?><option <?= $tz === $et['timezone'] ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></div>
    </div>
    <label class="check"><input type="checkbox" name="active" value="1" <?= $et['active'] ? 'checked' : '' ?>> Accept bookings</label>
  </div>

  <div class="card">
    <h2>Weekly hours</h2>
    <p class="hint" style="margin-top:-6px">Use ranges like <code>09:00-12:00, 13:00-17:00</code>. Busy time on every connected calendar is removed automatically.</p>
    <div class="days">
      <?php foreach ($dayNames as $d => $name): $intervals = $weekly[(string) $d] ?? []; ?>
        <div class="day">
          <label><input type="checkbox" name="day_on_<?= $d ?>" value="1" <?= $intervals ? 'checked' : '' ?>> <?= $name ?></label>
          <input type="text" name="hours_<?= $d ?>" value="<?= e($intervals ? Availability::formatIntervals($intervals) : '09:00-17:00') ?>" aria-label="<?= $name ?> hours">
        </div>
      <?php endforeach; ?>
    </div>
    <div class="field" style="margin-top:16px"><label for="overrides">Date overrides (holidays, special hours)</label>
      <textarea id="overrides" name="overrides" placeholder="2026-12-25: closed&#10;2026-12-24: 09:00-12:00"><?= e($overrideText) ?></textarea>
      <div class="hint">One per line: <code>YYYY-MM-DD: closed</code> or <code>YYYY-MM-DD: 10:00-14:00</code></div></div>
  </div>

  <div class="card">
    <h2>Scheduling rules</h2>
    <div class="row">
      <div class="field"><label for="min_notice_hours">Minimum notice (hours)</label><input id="min_notice_hours" type="number" step="0.5" min="0" name="min_notice_hours" value="<?= e(round($et['min_notice_min'] / 60, 1)) ?>"></div>
      <div class="field"><label for="max_days_ahead">Book up to (days ahead)</label><input id="max_days_ahead" type="number" min="1" max="730" name="max_days_ahead" value="<?= (int) $et['max_days_ahead'] ?>"></div>
      <div class="field"><label for="buffer_before_min">Buffer before (min)</label><input id="buffer_before_min" type="number" min="0" name="buffer_before_min" value="<?= (int) $et['buffer_before_min'] ?>"></div>
      <div class="field"><label for="buffer_after_min">Buffer after (min)</label><input id="buffer_after_min" type="number" min="0" name="buffer_after_min" value="<?= (int) $et['buffer_after_min'] ?>"></div>
      <div class="field"><label for="daily_limit">Max per day (0 = no limit)</label><input id="daily_limit" type="number" min="0" name="daily_limit" value="<?= (int) $et['daily_limit'] ?>"></div>
    </div>
  </div>

  <div class="card">
    <h2>Location &amp; calendar</h2>
    <div class="row">
      <div class="field"><label for="location_type">Where</label>
        <select id="location_type" name="location_type">
          <?php foreach (BookingService::LOCATION_TYPES as $k => $label): ?><option value="<?= e($k) ?>" <?= $k === $et['location_type'] ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="location_value">Address or link</label><input id="location_value" type="text" name="location_value" value="<?= e($et['location_value']) ?>" placeholder="123 Main St, or https://zoom.us/j/…">
        <div class="hint">Used for "In person" and "Video link".</div></div>
    </div>
    <div class="field"><label for="write_account_id">Add bookings to</label>
      <select id="write_account_id" name="write_account_id">
        <option value="">Don't add to a calendar (just email an invite)</option>
        <?php foreach ($accounts as $a): ?>
          <option value="<?= (int) $a['id'] ?>" <?= (int) $a['id'] === (int) $et['write_account_id'] ? 'selected' : '' ?>><?= e($a['label']) ?> · <?= e(ProviderFactory::LABELS[$a['provider']] ?? $a['provider']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="hint">Google and Outlook also send the invitee a native calendar invite. Choose which calendar under <a href="<?= e(url('admin/calendars')) ?>">Calendars</a>.</div></div>
  </div>

  <div class="card">
    <h2>Questions for the invitee</h2>
    <div class="field"><label for="questions">One question per line. End with * to make it required.</label>
      <textarea id="questions" name="questions" placeholder="Where would you like to travel?*&#10;How many travelers?"><?= e($questionText) ?></textarea>
      <div class="hint">Name and email are always asked. Phone is asked automatically for phone-call bookings.</div></div>
  </div>

  <div class="actions"><button class="btn">Save booking type</button>
    <?php if ($et['id']): ?><a class="btn ghost" href="<?= e(url($ws['slug'] . '/' . $et['slug'])) ?>" target="_blank" rel="noopener">Preview ↗</a><?php endif; ?></div>
</form>
