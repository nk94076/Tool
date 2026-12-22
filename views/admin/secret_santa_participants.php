<?php
$prefKeys = ['things_i_like', 'things_i_dislike', 'favourite_categories', 'favourite_colours', 'preferred_brands', 'wishlist', 'budget_preference', 'additional_note'];
$hasPrefs = fn(array $p) => array_filter(array_map(fn($k) => trim((string) ($p[$k] ?? '')), $prefKeys)) !== [];
$joined = array_values(array_filter($participants, fn($p) => (int) $p['opted_in'] === 1));
$optedOutCount = count($participants) - count($joined);
$withPrefsCount = count(array_filter($joined, $hasPrefs));
$isSuperAdmin = !empty($currentUser['is_super_admin']);
$isMatched = in_array($event['status'], ['matched', 'completed'], true);
?>
<div class="admin-breadcrumb"><a href="/admin/secret-santa">Secret Santa Events</a> <i class="bi bi-chevron-right mx-1" style="font-size:.65rem"></i> <span class="current">Participants</span></div>

<div class="page-hero">
  <div class="page-hero-title">
    <span class="bar"></span>
    <div>
      <h1><?= e($event['name']) ?> <span aria-hidden="true">🎁</span></h1>
      <p>Everyone who joined, and the gift preferences they've shared.</p>
    </div>
  </div>
  <div class="dir-hero-deco">
    <span class="dir-hero-ic"><i class="bi bi-people-fill"></i></span>
    <div class="dir-hero-script">Who's<br>In<br>This Year</div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-12 col-md-4">
    <div class="stat-card-h">
      <div class="stat-ic bg-green"><i class="bi bi-person-check"></i></div>
      <div><div class="stat-value"><?= count($joined) ?></div><div class="stat-label">Joined</div></div>
    </div>
  </div>
  <div class="col-6 col-md-4">
    <div class="stat-card-h">
      <div class="stat-ic bg-brand"><i class="bi bi-list-check"></i></div>
      <div><div class="stat-value"><?= $withPrefsCount ?></div><div class="stat-label">Shared Preferences</div></div>
    </div>
  </div>
  <div class="col-6 col-md-4">
    <div class="stat-card-h">
      <div class="stat-ic bg-red"><i class="bi bi-person-dash"></i></div>
      <div><div class="stat-value"><?= $optedOutCount ?></div><div class="stat-label">Opted Out</div></div>
    </div>
  </div>
</div>

<div class="alert alert-secondary small d-flex align-items-center gap-3 flex-wrap flex-md-nowrap">
  <?php if ($isSuperAdmin && $isMatched): ?>
    <span><i class="bi bi-shield-lock me-1"></i>Who is matched with whom is kept private here. As Super Admin you can view it via Emergency Reveal (password required, audit-logged).</span>
    <a href="/admin/secret-santa/<?= $event['id'] ?>/reveal" class="btn btn-sm btn-outline-danger ms-md-auto text-nowrap">Emergency Reveal</a>
  <?php elseif ($isMatched): ?>
    <span><i class="bi bi-shield-lock me-1"></i>Who is matched with whom is visible only to the Super Admin.</span>
  <?php else: ?>
    <span><i class="bi bi-shield-lock me-1"></i>Matching hasn't been generated yet. Once it is, who is matched with whom stays visible only to the Super Admin.</span>
  <?php endif; ?>
</div>

<?php
$neverJoined = $notJoined['never_joined'] ?? [];
$optedOut = $notJoined['opted_out'] ?? [];
?>
<?php if (in_array($event['status'], ['draft', 'active', 'registration_closed'], true) && ($neverJoined || $optedOut)): ?>
  <div class="card mb-3 add-all-card">
    <div class="card-body-x p-3">
     <div class="d-flex gap-3 align-items-center flex-wrap">
      <span class="stat-ic bg-brand flex-shrink-0"><i class="bi bi-people"></i></span>
      <div style="flex:1 1 260px;min-width:0">
        <div class="fw-semibold"><?= count($neverJoined) ?> employee<?= count($neverJoined) === 1 ? '' : 's' ?> haven't joined yet</div>
        <div class="small text-muted">
          <?php if ($neverJoined): ?><?= e(implode(', ', array_map(fn($u) => $u['full_name'], array_slice($neverJoined, 0, 8)))) ?><?= count($neverJoined) > 8 ? ' and ' . (count($neverJoined) - 8) . ' more' : '' ?>.<?php endif; ?>
          Add them all in one go; they'll get a notification and can still opt out while registration is open.
        </div>
      </div>
      <form method="post" action="/admin/secret-santa/<?= $event['id'] ?>/opt-in-all" class="m-0 d-flex align-items-center gap-3 flex-wrap"
            onsubmit="return confirm('Add these employees to this Secret Santa event?');">
        <?= $csrfField ?>
        <?php if ($optedOut): ?>
          <label class="small d-flex align-items-center gap-1 mb-0">
            <input type="checkbox" name="include_opted_out" value="1" class="form-check-input mt-0">
            Also add <?= count($optedOut) ?> who opted out
          </label>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary btn-sm text-nowrap"><i class="bi bi-person-plus me-1"></i>Add all employees</button>
      </form>
     </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($isSuperAdmin && in_array($event['status'], ['draft', 'active', 'registration_closed', 'matched'], true)): ?>
  <div class="card mb-3" id="fixed-pairs">
    <div class="card-head-x d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span><i class="bi bi-link-45deg text-primary"></i> Fixed Pairs <span class="badge text-bg-light border ms-1">Super Admin only</span></span>
      <?php if ($event['status'] === 'matched'): ?>
        <form method="post" action="/admin/secret-santa/<?= $event['id'] ?>/regenerate-matching" class="m-0"
              onsubmit="return confirm('Redo the whole matching with the fixed pairs? Everyone gets a new recipient, anonymous messages sent so far are deleted, and everyone has to press Reveal again.');">
          <?= $csrfField ?>
          <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-shuffle me-1"></i>Redo matching</button>
        </form>
      <?php endif; ?>
    </div>
    <div class="card-body-x p-3">
      <p class="small text-muted mb-3">Decide in advance that someone must be a particular person's Secret Santa. Everyone else is matched at random. Only you can see this list.</p>

      <?php if (!empty($fixedPairs)): ?>
        <div class="fixed-pair-list mb-3">
          <?php foreach ($fixedPairs as $fp): ?>
            <?php $applied = ($currentPairs[(int) $fp['santa_user_id']] ?? null) === (int) $fp['recipient_user_id']; ?>
            <div class="fixed-pair-row">
              <span class="fw-semibold"><?= e($fp['santa_name']) ?></span>
              <span class="text-muted small">is Secret Santa for</span>
              <i class="bi bi-arrow-right text-primary"></i>
              <span class="fw-semibold"><?= e($fp['recipient_name']) ?></span>
              <?php if ($currentPairs !== []): ?>
                <?php if ($applied): ?>
                  <span class="badge text-bg-success"><i class="bi bi-check2 me-1"></i>In current matching</span>
                <?php else: ?>
                  <span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle me-1"></i>Not applied yet. Redo matching</span>
                <?php endif; ?>
              <?php endif; ?>
              <form method="post" action="/admin/secret-santa/<?= $event['id'] ?>/fixed-pairs/<?= (int) $fp['id'] ?>/delete" class="ms-auto m-0">
                <?= $csrfField ?>
                <button type="submit" class="btn btn-sm btn-link text-danger p-0" title="Remove"><i class="bi bi-x-circle"></i></button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if (count($joined) >= 2): ?>
        <form method="post" action="/admin/secret-santa/<?= $event['id'] ?>/fixed-pairs" class="row g-2 align-items-end">
          <?= $csrfField ?>
          <div class="col-md-5">
            <label class="form-label small mb-1">Secret Santa</label>
            <select name="santa_user_id" class="form-select form-select-sm" required>
              <option value="">Choose who gives the gift</option>
              <?php foreach ($joined as $p): ?><option value="<?= (int) $p['user_id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-5">
            <label class="form-label small mb-1">Gifts to</label>
            <select name="recipient_user_id" class="form-select form-select-sm" required>
              <option value="">Choose who receives it</option>
              <?php foreach ($joined as $p): ?><option value="<?= (int) $p['user_id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2 d-grid">
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>Add pair</button>
          </div>
        </form>
      <?php else: ?>
        <p class="small text-muted mb-0">At least two people need to join before you can fix a pair.</p>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php if ($isSuperAdmin && $event['status'] === 'matched' && !empty($matchedUsers)): ?>
  <div class="card mb-3" id="replace-participant">
    <div class="card-head-x">
      <span><i class="bi bi-arrow-left-right text-primary"></i> Replace a Participant <span class="badge text-bg-light border ms-1">Super Admin only</span></span>
    </div>
    <div class="card-body-x p-3">
      <p class="small text-muted mb-3">Someone can't take part after all? Put another employee in their place. The newcomer gifts whoever they were gifting, and their Santa now gifts the newcomer. Nobody else's match changes. Their Santa and the newcomer are asked to press Reveal again.</p>
      <p class="small text-muted mb-3"><i class="bi bi-info-circle me-1"></i>The new person's name isn't in the list? Then they are already in the matching. Choose <strong>Nobody</strong>: the leaver is removed and their Santa takes over the person the leaver was gifting.</p>
      <?php if (!empty($lastChange)): ?>
        <div class="undo-change-box mb-3">
          <div class="small">
            <div class="fw-semibold"><i class="bi bi-clock-history me-1"></i>Last change (<?= e($lastChange['when']) ?>)</div>
            <div class="text-muted"><?= e($lastChange['text']) ?>.</div>
          </div>
          <form method="post" action="/admin/secret-santa/<?= $event['id'] ?>/undo-change" class="m-0" onsubmit="return confirm('Undo this change and put the matching back the way it was before it?');">
            <?= $csrfField ?>
            <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap"><i class="bi bi-arrow-counterclockwise me-1"></i>Undo this change</button>
          </form>
        </div>
      <?php endif; ?>
      <form method="post" action="/admin/secret-santa/<?= $event['id'] ?>/replace-participant" class="row g-2 align-items-end"
            onsubmit="return confirm('Change the matching for this person? Messages that were sent to them will be deleted.');">
        <?= $csrfField ?>
        <div class="col-md-5">
          <label class="form-label small mb-1">Not taking part</label>
          <select name="leaving_user_id" class="form-select form-select-sm" required>
            <option value="">Choose who is dropping out</option>
            <?php foreach ($matchedUsers as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-5">
          <label class="form-label small mb-1">Replace with</label>
          <select name="replacement_user_id" class="form-select form-select-sm" required>
            <option value="">Choose the new person</option>
            <?php foreach ($outsideMatching as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?>
            <option value="none">Nobody: their Santa gifts their recipient instead</option>
          </select>
        </div>
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-arrow-left-right me-1"></i>Replace</button>
        </div>
      </form>

      <hr class="my-3">
      <div class="fw-semibold small mb-1"><i class="bi bi-shuffle me-1"></i>Swap recipients</div>
      <p class="small text-muted mb-2">Exchange who two Santas are gifting. Use Emergency Reveal to see the current matching first.</p>
      <form method="post" action="/admin/secret-santa/<?= $event['id'] ?>/swap-recipients" class="row g-2 align-items-end"
            onsubmit="return confirm('Swap the recipients of these two Santas? Messages they already sent will be deleted.');">
        <?= $csrfField ?>
        <div class="col-md-5">
          <label class="form-label small mb-1">Santa 1</label>
          <select name="santa_a" class="form-select form-select-sm" required>
            <option value="">Choose a Santa</option>
            <?php foreach ($matchedUsers as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-5">
          <label class="form-label small mb-1">Santa 2</label>
          <select name="santa_b" class="form-select form-select-sm" required>
            <option value="">Choose a Santa</option>
            <?php foreach ($matchedUsers as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-shuffle me-1"></i>Swap</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php if (empty($participants)): ?>
  <div class="card">
    <div class="empty-state-lg">
      <i class="bi bi-people mb-2" style="font-size:2rem;color:var(--brand-light)"></i>
      <p class="text-muted mb-0">Nobody has joined this event yet.</p>
    </div>
  </div>
<?php else: ?>
  <div class="filterbar d-flex mb-3">
    <div class="flex-grow-1 field-ic">
      <i class="bi bi-search"></i>
      <input type="text" id="participantSearch" class="form-control" placeholder="Search by name, email or department...">
    </div>
  </div>

  <div class="row g-3" id="participantList">
    <?php foreach ($participants as $p):
      $roleLine = implode(' · ', array_filter([$p['designation_name'] ?? null, $p['department_name'] ?? null]));
      $searchText = mb_strtolower($p['full_name'] . ' ' . $p['official_email'] . ' ' . $roleLine);
    ?>
      <div class="col-lg-6" data-search="<?= e($searchText) ?>">
        <div class="card ss-participant">
          <div class="card-body">
            <div class="ss-participant-head">
              <?php if (!empty($p['profile_photo_path'])): ?>
                <img src="<?= e($p['profile_photo_path']) ?>" class="avatar-sm" alt="">
              <?php else: ?>
                <span class="avatar-sm"><?= e(initials($p['full_name'])) ?></span>
              <?php endif; ?>
              <div class="flex-grow-1" style="min-width:0">
                <div class="emp-row-name"><?= e($p['full_name']) ?></div>
                <div class="emp-row-email text-truncate"><?= e($roleLine !== '' ? $roleLine : $p['official_email']) ?></div>
              </div>
              <?php if ((int) $p['opted_in'] === 1): ?>
                <span class="status-dot-pill badge-status-active" title="Joined <?= e(format_date($p['opted_in_at'], 'd M Y, h:i A')) ?>"><span class="dot"></span>Joined <?= format_date($p['opted_in_at'], 'd M') ?></span>
              <?php else: ?>
                <span class="status-dot-pill badge-status-inactive"><span class="dot"></span>Opted out</span>
              <?php endif; ?>
            </div>
            <?php App\Core\View::partial('partials/santa_pref_tiles', ['prefs' => $p]); ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <script>
  (function () {
    var input = document.getElementById('participantSearch');
    var items = document.querySelectorAll('#participantList > [data-search]');
    input.addEventListener('input', function () {
      var q = input.value.toLowerCase().trim();
      items.forEach(function (el) {
        el.style.display = !q || el.dataset.search.indexOf(q) !== -1 ? '' : 'none';
      });
    });
  })();
  </script>
<?php endif; ?>

<a href="/admin/secret-santa" class="btn btn-outline-secondary btn-sm mt-3"><i class="bi bi-arrow-left me-1"></i>Back to Events</a>
