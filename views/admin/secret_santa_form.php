<div class="admin-breadcrumb"><a href="/admin/secret-santa">Secret Santa Events</a> <i class="bi bi-chevron-right mx-1" style="font-size:.65rem"></i> <span class="current"><?= $event ? 'Edit' : 'Create' ?> Event</span></div>

<div class="page-hero-title mb-3">
  <span class="bar"></span>
  <div>
    <h1 class="h4 fw-bold mb-1"><?= $event ? 'Edit' : 'Create' ?> Secret Santa Event</h1>
    <p class="text-muted small mb-0">Set the dates, budget, and rules for this event.</p>
  </div>
</div>

<form method="post" action="<?= $event ? '/admin/secret-santa/' . $event['id'] . '/edit' : '/admin/secret-santa' ?>">
  <?= $csrfField ?>
  <div class="card mb-3">
    <div class="card-head-x"><i class="bi bi-gift text-primary"></i> Event Details</div>
    <div class="card-body-x p-3 row g-3">
      <div class="col-md-6">
        <label class="form-label small">Event Name</label>
        <input type="text" name="name" class="form-control" value="<?= e($event['name'] ?? 'Secret Santa ' . date('Y')) ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label small">Year</label>
        <input type="number" name="event_year" class="form-control" value="<?= e((string) ($event['event_year'] ?? date('Y'))) ?>" required>
      </div>
      <div class="col-12">
        <label class="form-label small">Tagline (Optional)</label>
        <input type="text" name="description" class="form-control" maxlength="255" placeholder="e.g. Let's make this holiday season special!" value="<?= e($event['description'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label small">Registration Deadline</label>
        <input type="date" name="registration_deadline" class="form-control" value="<?= e($event['registration_deadline'] ?? '') ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label small">Gift Exchange Date</label>
        <input type="date" name="gift_exchange_date" class="form-control" value="<?= e($event['gift_exchange_date'] ?? '') ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label small">Minimum Budget</label>
        <input type="number" name="min_budget" class="form-control" value="<?= e((string) ($event['min_budget'] ?? setting('default_secret_santa_min_budget', 500))) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label small">Maximum Budget</label>
        <input type="number" name="max_budget" class="form-control" value="<?= e((string) ($event['max_budget'] ?? setting('default_secret_santa_max_budget', 1500))) ?>">
      </div>
      <div class="col-12">
        <label class="form-label small">Participant Rules</label>
        <textarea name="rules" class="form-control" rows="3"><?= e($event['rules'] ?? '') ?></textarea>
      </div>
      <div class="col-md-4">
        <label class="form-label small">Status</label>
        <select name="status" class="form-select">
          <?php foreach (['draft' => 'Draft', 'active' => 'Active (open for registration)', 'cancelled' => 'Cancelled'] as $val => $label): ?>
            <option value="<?= $val ?>" <?= ($event['status'] ?? 'draft') === $val ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4 form-check align-self-center mt-4">
        <input class="form-check-input" type="checkbox" name="allow_inactive_employees" value="1" id="allowInactive" <?= !empty($event['allow_inactive_employees']) ? 'checked' : '' ?>>
        <label class="form-check-label small" for="allowInactive">Allow inactive employees</label>
      </div>
      <div class="col-md-4 form-check align-self-center mt-4">
        <input class="form-check-input" type="checkbox" name="avoid_previous_year_pairing" value="1" id="avoidPrev" <?= ($event['avoid_previous_year_pairing'] ?? 1) ? 'checked' : '' ?>>
        <label class="form-check-label small" for="avoidPrev">Avoid repeating last year's pairing</label>
      </div>
      <div class="col-12">
        <div class="form-check p-3 rounded-3" style="background:var(--brand-tint);border:1px dashed #c9bdfb;">
          <input class="form-check-input" type="checkbox" name="notify_employees" value="1" id="notifyEmployees">
          <label class="form-check-label small fw-semibold" for="notifyEmployees"><i class="bi bi-envelope-paper me-1"></i>Email &amp; notify all active employees now</label>
          <p class="text-muted small mb-0 mt-1">Only sends when Status is <strong>Active</strong> &mdash; sends immediately on save, every time this box is checked (so routine edits won't re-send unless you tick it again).</p>
        </div>
      </div>
    </div>
  </div>
  <div class="text-end">
    <a href="/admin/secret-santa" class="btn btn-outline-secondary me-2">Cancel</a>
    <button class="btn btn-primary px-4">Save Event</button>
  </div>
</form>
