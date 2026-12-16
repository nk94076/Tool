<?php
$__fields = [
    'things_i_like' => ['Likes', 'bi-hand-thumbs-up'],
    'things_i_dislike' => ['Dislikes', 'bi-hand-thumbs-down'],
    'favourite_categories' => ['Favourite Categories', 'bi-tags'],
    'favourite_colours' => ['Favourite Colours', 'bi-palette'],
    'preferred_brands' => ['Preferred Brands', 'bi-bag-heart'],
    'budget_preference' => ['Budget Preference', 'bi-coin'],
    'wishlist' => ['Wishlist', 'bi-stars'],
    'additional_note' => ['Note', 'bi-chat-heart'],
];
$__filled = array_filter($__fields, fn($meta, $key) => trim((string) ($prefs[$key] ?? '')) !== '', ARRAY_FILTER_USE_BOTH);
?>
<?php if (empty($__filled)): ?>
  <p class="text-muted small mb-0"><?= e($emptyText ?? 'No gift preferences shared yet.') ?></p>
<?php else: ?>
  <div class="pref-tiles">
    <?php foreach ($__filled as $__key => [$__label, $__icon]): ?>
      <div class="pref-tile<?= in_array($__key, ['wishlist', 'additional_note'], true) ? ' pref-tile-wide' : '' ?>">
        <div class="pref-tile-label"><i class="bi <?= $__icon ?>"></i><?= e($__label) ?></div>
        <div class="pref-tile-value"><?= nl2br(e($prefs[$__key])) ?></div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
