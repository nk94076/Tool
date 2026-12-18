<div class="page-hero">
  <div class="page-hero-title">
    <span class="bar"></span>
    <div>
      <h1>Secret Santa <span aria-hidden="true">🎁</span></h1>
      <p>Spread some holiday cheer with your team.</p>
    </div>
  </div>
  <div class="dir-hero-deco">
    <span class="dir-hero-ic"><i class="bi bi-gift-fill"></i></span>
    <div class="dir-hero-script">Small<br>Gifts<br>Big Smiles</div>
  </div>
</div>

<?php if (!$event): ?>
  <div class="card">
    <div class="empty-state-lg">
      <i class="bi bi-gift mb-2" style="font-size:2rem;color:var(--brand-light)"></i>
      <p class="text-muted mb-0">There is no active Secret Santa event right now. Check back soon!</p>
    </div>
  </div>
<?php else: ?>
  <div class="card mb-3">
    <div class="card-head-x"><i class="bi bi-gift text-primary"></i> <?= e($event['name']) ?> (<?= e($event['event_year']) ?>)</div>
    <div class="card-body-x p-3">
      <div class="d-flex justify-content-between flex-wrap gap-2">
        <p class="text-muted small mb-0">
          Registration closes <?= format_date($event['registration_deadline']) ?> &middot;
          Gift exchange on <?= format_date($event['gift_exchange_date']) ?> &middot;
          Budget: ₹<?= number_format((float) $event['min_budget']) ?>
        </p>
        <div>
          <?php if ($event['status'] === 'active'): ?>
            <?php if ($participant && $participant['opted_in']): ?>
              <form method="post" action="/secret-santa/opt-out" class="d-inline">
                <?= $csrfField ?>
                <button class="btn btn-outline-danger btn-sm">Opt Out</button>
              </form>
            <?php else: ?>
              <form method="post" action="/secret-santa/opt-in" class="d-inline">
                <?= $csrfField ?>
                <button class="btn btn-primary btn-sm">Join Secret Santa</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($event['rules']): ?><p class="small text-muted mt-2 mb-0"><?= nl2br(e($event['rules'])) ?></p><?php endif; ?>
    </div>
  </div>

  <?php if ($myRecipient && !$revealed): ?>
    <div class="santa-banner santa-reveal-cta mb-3">
      <div class="d-flex align-items-center gap-3 position-relative" style="z-index:1">
        <span class="santa-ic"><i class="bi bi-gift-fill"></i></span>
        <div>
          <h3>Your Secret Santa match is ready!</h3>
          <p>Press reveal to find out who you'll be gifting. Only you can see it.</p>
        </div>
      </div>
      <form method="post" action="/secret-santa/reveal" class="m-0">
        <?= $csrfField ?>
        <button type="submit" class="btn-white"><i class="bi bi-stars me-1"></i>Reveal my Secret Santa</button>
      </form>
    </div>
  <?php elseif ($myRecipient): ?>
    <?php if ($playReveal): ?>
      <div class="santa-banner santa-spin mb-3" id="santaSpin"
           data-final="<?= e($myRecipient['recipient_name']) ?>"
           data-decoys="<?= e(json_encode(array_values($decoyNames))) ?>">
        <div class="w-100 text-center position-relative" style="z-index:1">
          <h3 class="mb-0" id="santaSpinTitle">Picking your Secret Santa match&hellip;</h3>
          <div class="santa-reel" aria-hidden="true"><div class="santa-reel-track" id="santaReelTrack"></div></div>
        </div>
      </div>
    <?php endif; ?>

    <?php $roleLine = implode(' · ', array_filter([$myRecipient['designation_name'] ?? null, $myRecipient['department_name'] ?? null])); ?>
    <div class="reveal-result<?= $playReveal ? ' is-hidden' : '' ?>" id="revealResult">
    <div class="card recipient-card mb-3">
      <div class="recipient-cover"></div>
      <div class="recipient-body">
        <?php if (!empty($myRecipient['profile_photo_path'])): ?>
          <img src="<?= e($myRecipient['profile_photo_path']) ?>" class="recipient-avatar" alt="">
        <?php else: ?>
          <span class="recipient-avatar"><?= e(initials($myRecipient['recipient_name'])) ?></span>
        <?php endif; ?>
        <div class="recipient-eyebrow">You're the Secret Santa for</div>
        <h3 class="recipient-name"><?= e($myRecipient['recipient_name']) ?></h3>
        <?php if ($roleLine !== ''): ?><div class="recipient-role"><?= e($roleLine) ?></div><?php endif; ?>
        <div class="recipient-meta">
          <?php if ((int) $matchEvent['id'] !== (int) $event['id']): ?><span><i class="bi bi-gift me-1"></i><?= e($matchEvent['name']) ?></span><?php endif; ?>
          <span><i class="bi bi-coin me-1"></i>Budget ₹<?= number_format((float) $matchEvent['min_budget']) ?></span>
          <span><i class="bi bi-calendar-heart me-1"></i>Exchange on <?= format_date($matchEvent['gift_exchange_date']) ?></span>
          <span><i class="bi bi-incognito me-1"></i>They'll never know it's you</span>
        </div>
        <div class="recipient-prefs">
          <div class="recipient-section-title"><i class="bi bi-gift"></i>Their gift preferences</div>
          <?php App\Core\View::partial('partials/santa_pref_tiles', [
            'prefs' => $recipientPrefs,
            'emptyText' => "They haven't shared any preferences yet — send them an anonymous message below to ask!",
          ]); ?>
        </div>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-head-x"><i class="bi bi-chat-heart text-primary"></i> Send an Anonymous Message</div>
      <div class="card-body-x p-3">
        <form method="post" action="/secret-santa/message">
          <?= $csrfField ?>
          <textarea name="message" class="form-control mb-2" rows="2" maxlength="1000" placeholder="e.g. What kind of books do you like?" required></textarea>
          <button class="btn btn-primary btn-sm">Send Anonymously</button>
        </form>
        <?php if (!empty($messages)): ?>
          <hr>
          <div class="small text-muted mb-2">Messages you've sent:</div>
          <?php foreach ($messages as $m): ?>
            <div class="border-bottom py-2 small"><?= e($m['message']) ?><div class="text-muted" style="font-size:.7rem"><?= format_date($m['created_at'], 'd M, h:i A') ?></div></div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
    </div>
  <?php elseif ($event['status'] === 'matched' && $participant && $participant['opted_in']): ?>
    <div class="alert alert-secondary small">Matching has been generated. Refresh shortly if your recipient isn't showing yet.</div>
  <?php elseif ($event['status'] === 'matched'): ?>
    <div class="santa-status-note"><i class="bi bi-info-circle"></i>Matching is done for this event. You didn't join this one &mdash; see you next time!</div>
  <?php elseif ($event['status'] === 'registration_closed'): ?>
    <div class="santa-status-note">
      <i class="bi bi-hourglass-split"></i>
      <?= $participant && $participant['opted_in'] ? "Registration is closed and you're in! Matching will be announced soon." : 'Registration for this event is closed.' ?>
    </div>
  <?php endif; ?>

  <?php if ($hasSecretSanta): ?>
    <div class="card santa-secret-card mb-3">
      <div class="card-body d-flex align-items-center gap-3 flex-wrap">
        <span class="santa-secret-ic" aria-hidden="true">🤫</span>
        <div class="flex-grow-1" style="min-width:200px">
          <h3 class="h6 fw-bold mb-1">Be Someone's Santa!</h3>
          <p class="text-muted small mb-0">A teammate is secretly gifting you too on <?= format_date($matchEvent['gift_exchange_date']) ?>. Keep your gift preferences up to date so they know what you'd love.</p>
        </div>
        <a href="/secret-santa/inbox" class="btn btn-sm btn-outline-primary text-nowrap">
          <i class="bi bi-envelope-heart me-1"></i>Messages from your Santa<?php if ($unreadFromSanta): ?> <span class="badge rounded-pill bg-danger ms-1"><?= $unreadFromSanta ?></span><?php endif; ?>
        </a>
      </div>
    </div>
  <?php else: ?>
    <div class="text-end mb-3">
      <a href="/secret-santa/inbox" class="small"><i class="bi bi-envelope me-1"></i>Check your Secret Santa inbox</a>
    </div>
  <?php endif; ?>

  <?php
  $prefKeys = ['things_i_like', 'things_i_dislike', 'favourite_categories', 'favourite_colours', 'preferred_brands', 'wishlist', 'budget_preference', 'additional_note'];
  $hasPrefs = $preferences && array_filter(array_map(fn($k) => trim((string) ($preferences[$k] ?? '')), $prefKeys)) !== [];
  ?>
  <div class="card">
    <div class="card-head-x">
      <i class="bi bi-list-check text-primary"></i> My Gift Preferences
      <?php if ($hasPrefs): ?>
        <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="editPrefsBtn"><i class="bi bi-pencil me-1"></i>Edit</button>
      <?php endif; ?>
    </div>
    <div class="card-body-x p-3">
      <p class="text-muted small">These are only shown to whoever is assigned as your Secret Santa.</p>
      <?php if ($hasPrefs): ?>
        <div id="prefsSummary">
          <?php App\Core\View::partial('partials/santa_pref_tiles', ['prefs' => $preferences]); ?>
        </div>
      <?php endif; ?>
      <form method="post" action="/secret-santa/preferences" id="prefsForm" class="<?= $hasPrefs ? 'd-none' : '' ?>">
        <?= $csrfField ?>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small">Things I Like</label>
            <textarea name="things_i_like" class="form-control" rows="2"><?= e($preferences['things_i_like'] ?? '') ?></textarea>
          </div>
          <div class="col-md-6">
            <label class="form-label small">Things I Don't Like</label>
            <textarea name="things_i_dislike" class="form-control" rows="2"><?= e($preferences['things_i_dislike'] ?? '') ?></textarea>
          </div>
          <div class="col-md-4">
            <label class="form-label small">Favourite Categories</label>
            <input type="text" name="favourite_categories" class="form-control" value="<?= e($preferences['favourite_categories'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small">Favourite Colours</label>
            <input type="text" name="favourite_colours" class="form-control" value="<?= e($preferences['favourite_colours'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small">Preferred Brands</label>
            <input type="text" name="preferred_brands" class="form-control" value="<?= e($preferences['preferred_brands'] ?? '') ?>">
          </div>
          <div class="col-md-8">
            <label class="form-label small">Wishlist</label>
            <textarea name="wishlist" class="form-control" rows="2"><?= e($preferences['wishlist'] ?? '') ?></textarea>
          </div>
          <div class="col-md-4">
            <label class="form-label small">Budget Preference</label>
            <input type="text" name="budget_preference" class="form-control" value="<?= e($preferences['budget_preference'] ?? '') ?>">
          </div>
          <div class="col-12">
            <label class="form-label small">Additional Note</label>
            <textarea name="additional_note" class="form-control" rows="2"><?= e($preferences['additional_note'] ?? '') ?></textarea>
          </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-3 form-sticky-actions">
          <?php if ($hasPrefs): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="cancelPrefsBtn">Cancel</button>
          <?php endif; ?>
          <button class="btn btn-primary btn-sm px-3">Save Preferences</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<script>
(function () {
  var form = document.getElementById('prefsForm');
  var summary = document.getElementById('prefsSummary');
  var editBtn = document.getElementById('editPrefsBtn');
  var cancelBtn = document.getElementById('cancelPrefsBtn');
  function setEditing(on) {
    form.classList.toggle('d-none', !on);
    if (summary) summary.classList.toggle('d-none', on);
    if (editBtn) editBtn.classList.toggle('d-none', on);
  }
  if (editBtn) editBtn.addEventListener('click', function () { setEditing(true); });
  if (cancelBtn) cancelBtn.addEventListener('click', function () { setEditing(false); });

  var spin = document.getElementById('santaSpin');
  if (!spin) return;

  var result = document.getElementById('revealResult');
  var track = document.getElementById('santaReelTrack');
  var finalName = spin.dataset.final;
  var decoys = [];
  try { decoys = JSON.parse(spin.dataset.decoys || '[]'); } catch (e) {}
  decoys = decoys.filter(function (n) { return n && n !== finalName; });
  if (!decoys.length) decoys = ['🎁', '🎄', '✨'];

  var names = [];
  for (var i = 0; i < 30; i++) names.push(decoys[Math.floor(Math.random() * decoys.length)]);
  names.push(finalName);
  names.forEach(function (n) {
    var el = document.createElement('div');
    el.className = 'santa-reel-item';
    el.textContent = n;
    track.appendChild(el);
  });

  var offset = (names.length - 1) * track.firstChild.getBoundingClientRect().height;
  var done = false;
  function finish() {
    if (done) return;
    done = true;
    spin.classList.add('is-done');
    document.getElementById('santaSpinTitle').textContent = 'Your Secret Santa match is';
    result.classList.remove('is-hidden');
    result.classList.add('is-revealed');
    // Drop ?reveal=1 so a refresh shows the result instead of replaying the spin.
    if (window.history.replaceState) window.history.replaceState(null, '', '/secret-santa');
  }

  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    track.style.transform = 'translateY(-' + offset + 'px)';
    finish();
    return;
  }
  track.addEventListener('transitionend', finish);
  requestAnimationFrame(function () {
    requestAnimationFrame(function () {
      track.style.transition = 'transform 4.2s cubic-bezier(.12, .8, .18, 1)';
      track.style.transform = 'translateY(-' + offset + 'px)';
    });
  });
})();
</script>
