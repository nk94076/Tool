<div class="admin-breadcrumb"><a href="/admin/employees">Manage Employees</a> <i class="bi bi-chevron-right mx-1" style="font-size:.65rem"></i> <span class="current">Add Employee</span></div>

<div class="page-hero-title mb-3">
  <span class="bar"></span>
  <div>
    <h1 class="h4 fw-bold mb-1">Add Employee</h1>
    <p class="text-muted small mb-0">Create a login for someone directly &mdash; useful for people without an Adhook email.</p>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <form method="post" action="/admin/employees" class="card" autocomplete="off">
      <?= $csrfField ?>
      <div class="card-head-x"><i class="bi bi-person-plus text-primary"></i> Login Details</div>
      <div class="card-body-x p-3">
        <div class="mb-3">
          <label class="form-label small fw-semibold" for="fullName">Full Name</label>
          <input type="text" id="fullName" name="full_name" class="form-control" value="<?= old('full_name') ?>" required maxlength="150">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold" for="email">Email</label>
          <input type="email" id="email" name="email" class="form-control" value="<?= old('email') ?>" required maxlength="190" placeholder="name@gmail.com">
          <div class="form-text">Any email works &mdash; it doesn't have to be @adhookmedia.com. This is what they'll log in with.</div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold" for="password">Password</label>
          <div class="input-group">
            <input type="text" id="password" name="password" class="form-control" required minlength="8" autocomplete="new-password" spellcheck="false">
            <button type="button" class="btn btn-outline-secondary" id="genPassword"><i class="bi bi-shuffle me-1"></i>Generate</button>
            <button type="button" class="btn btn-outline-secondary" id="copyPassword" title="Copy"><i class="bi bi-clipboard"></i></button>
          </div>
          <div class="form-text">At least 8 characters. Copy it now &mdash; you'll need to share it with them.</div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4">
          <a href="/admin/employees" class="btn btn-outline-secondary">Cancel</a>
          <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i>Create Account</button>
        </div>
      </div>
    </form>
  </div>
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-head-x"><i class="bi bi-info-circle text-primary"></i> How it works</div>
      <div class="card-body-x p-3">
        <div class="profile-field">
          <span class="profile-field-ic"><i class="bi bi-lightning-charge"></i></span>
          <div><div class="profile-field-label">Active immediately</div><div class="profile-field-value">No signup or OTP step &mdash; the account works as soon as you create it.</div></div>
        </div>
        <div class="profile-field">
          <span class="profile-field-ic"><i class="bi bi-box-arrow-in-right"></i></span>
          <div><div class="profile-field-label">Share with them</div><div class="profile-field-value">The login page link, their email and this password.</div></div>
        </div>
        <div class="profile-field">
          <span class="profile-field-ic"><i class="bi bi-person-vcard"></i></span>
          <div><div class="profile-field-label">After login</div><div class="profile-field-value">They complete their profile like any other employee.</div></div>
        </div>
        <div class="profile-field">
          <span class="profile-field-ic"><i class="bi bi-key"></i></span>
          <div><div class="profile-field-label">Forgot password?</div><div class="profile-field-value">"Forgot password" on the login page sends a reset link to this email.</div></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  var input = document.getElementById('password');
  document.getElementById('genPassword').addEventListener('click', function () {
    var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789@#$%';
    var buf = new Uint32Array(12);
    window.crypto.getRandomValues(buf);
    var pw = '';
    for (var i = 0; i < buf.length; i++) pw += chars[buf[i] % chars.length];
    input.value = pw;
  });
  document.getElementById('copyPassword').addEventListener('click', function () {
    var btn = this;
    if (!input.value || !navigator.clipboard) return;
    navigator.clipboard.writeText(input.value).then(function () {
      btn.innerHTML = '<i class="bi bi-check2"></i>';
      setTimeout(function () { btn.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
    });
  });
})();
</script>
