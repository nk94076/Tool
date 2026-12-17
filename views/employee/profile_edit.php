<?php
$isLocked = $locked ?? false;
$fieldLocked = fn(string $field): bool => $isLocked && ($profile[$field] ?? null) !== null && $profile[$field] !== '';
?>
<div class="admin-breadcrumb"><a href="/profile">My Profile</a> <i class="bi bi-chevron-right mx-1" style="font-size:.65rem"></i> <span class="current">Edit</span></div>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div class="page-hero-title">
    <span class="bar"></span>
    <div>
      <h1 class="h4 fw-bold mb-1">Complete Your Profile</h1>
      <p class="text-muted small mb-0">Keep your details up to date.</p>
    </div>
  </div>
  <a href="/profile/preview" class="btn btn-outline-primary btn-sm">Preview</a>
</div>

<?php if ($isLocked): ?>
  <div class="alert alert-secondary small">
    <i class="bi bi-lock me-1"></i>
    Your profile is submitted and locked. You can still change your <strong>profile photo</strong>, update your <strong>designation / role</strong> (e.g. after a promotion), and fill in anything still missing below. For anything else already on file, ask the Super Admin to unlock your profile.
  </div>
<?php endif; ?>

<form method="post" action="/profile/edit" enctype="multipart/form-data" novalidate>
  <?= $csrfField ?>

  <div class="card mb-3">
    <div class="card-head-x"><i class="bi bi-person text-primary"></i> Personal Information</div>
    <div class="card-body-x p-3">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label small">Profile Photo</label>
          <input type="file" name="profile_photo" class="form-control" accept="image/jpeg,image/png,image/webp">
          <?php if (!empty($profile['profile_photo_path'])): ?>
            <img src="<?= e($profile['profile_photo_path']) ?>" class="rounded mt-2" style="width:64px;height:64px;object-fit:cover">
          <?php endif; ?>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Date of Birth</label>
          <input type="date" name="date_of_birth" class="form-control" value="<?= e($profile['date_of_birth'] ?? '') ?>" <?= $fieldLocked('date_of_birth') ? 'disabled' : '' ?>>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Gender</label>
          <select name="gender" class="form-select" <?= $fieldLocked('gender') ? 'disabled' : '' ?>>
            <option value="">Select</option>
            <?php foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other', 'prefer_not_to_say' => 'Prefer not to say'] as $val => $label): ?>
              <option value="<?= $val ?>" <?= ($profile['gender'] ?? '') === $val ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Mobile Number</label>
          <input type="text" name="mobile_number" class="form-control" value="<?= e($profile['mobile_number'] ?? '') ?>" <?= $fieldLocked('mobile_number') ? 'disabled' : '' ?>>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Personal Email (optional)</label>
          <input type="email" name="personal_email" class="form-control" value="<?= e($profile['personal_email'] ?? '') ?>" <?= $fieldLocked('personal_email') ? 'disabled' : '' ?>>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Emergency Contact Name</label>
          <input type="text" name="emergency_contact_name" class="form-control" value="<?= e($profile['emergency_contact_name'] ?? '') ?>" <?= $fieldLocked('emergency_contact_name') ? 'disabled' : '' ?>>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Emergency Contact Number</label>
          <input type="text" name="emergency_contact_number" class="form-control" value="<?= e($profile['emergency_contact_number'] ?? '') ?>" <?= $fieldLocked('emergency_contact_number') ? 'disabled' : '' ?>>
        </div>
        <div class="col-md-8">
          <label class="form-label small">Current Address</label>
          <textarea name="current_address" class="form-control" rows="2" <?= $fieldLocked('current_address') ? 'disabled' : '' ?>><?= e($profile['current_address'] ?? '') ?></textarea>
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-head-x"><i class="bi bi-briefcase text-primary"></i> Employment Information</div>
    <div class="card-body-x p-3">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label small">Employee ID</label>
          <input type="text" name="employee_code" class="form-control" value="<?= e($profile['employee_code'] ?? '') ?>" <?= $fieldLocked('employee_code') ? 'disabled' : '' ?>>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Date of Joining</label>
          <input type="date" name="date_of_joining" class="form-control" value="<?= e($profile['date_of_joining'] ?? '') ?>" <?= $fieldLocked('date_of_joining') ? 'disabled' : '' ?>>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Work Location</label>
          <input type="text" name="work_location" class="form-control" value="<?= e($profile['work_location'] ?? '') ?>" <?= $fieldLocked('work_location') ? 'disabled' : '' ?>>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Department</label>
          <select name="department_id" class="form-select" <?= $fieldLocked('department_id') ? 'disabled' : '' ?>>
            <option value="">Select</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= $d['id'] ?>" <?= (int) ($profile['department_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Designation <?php if ($isLocked): ?><span class="text-muted">(always editable &mdash; promotions)</span><?php endif; ?></label>
          <select name="designation_id" class="form-select">
            <option value="">Select</option>
            <?php foreach ($designations as $d): ?>
              <option value="<?= $d['id'] ?>" <?= (int) ($profile['designation_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Reporting Manager</label>
          <select name="reporting_manager_id" class="form-select" <?= $fieldLocked('reporting_manager_id') ? 'disabled' : '' ?>>
            <option value="">Select</option>
            <?php foreach ($managers as $m): ?>
              <option value="<?= (int) $m['id'] ?>" <?= (int) ($profile['reporting_manager_id'] ?? 0) === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['full_name']) ?><?= !empty($m['designation_name']) ? ' — ' . e($m['designation_name']) : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Employment Type</label>
          <select name="employment_type" class="form-select" <?= $fieldLocked('employment_type') ? 'disabled' : '' ?>>
            <option value="">Select</option>
            <?php foreach (['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract', 'intern' => 'Intern'] as $val => $label): ?>
              <option value="<?= $val ?>" <?= ($profile['employment_type'] ?? '') === $val ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-head-x"><i class="bi bi-gift text-primary"></i> Secret Santa Preferences</div>
    <div class="card-body-x p-3">
      <p class="text-muted small">Optional. Only visible to whoever gets assigned as your Secret Santa.</p>
      <div class="mb-3 form-check">
        <input type="checkbox" class="form-check-input" name="secret_santa_participate" value="1" id="ssParticipate" <?= !empty($preferences) ? 'checked' : '' ?>>
        <label class="form-check-label small" for="ssParticipate">Save these Secret Santa preferences</label>
      </div>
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
    </div>
  </div>

  <div class="d-flex gap-2 justify-content-end form-sticky-actions">
    <button type="submit" class="btn btn-primary px-4"><?= $isLocked ? 'Save Changes' : 'Save &amp; Continue' ?></button>
  </div>
</form>
