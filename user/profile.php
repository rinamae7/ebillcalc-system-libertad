<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('user');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireUser();

$uid  = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $uid);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$stmt2 = $conn->prepare("SELECT * FROM customers WHERE user_id = ? LIMIT 1");
$stmt2->bind_param("i", $uid);
$stmt2->execute();
$customer = $stmt2->get_result()->fetch_assoc();

include_page_top('My Profile', 'Manage your account information', 'user');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">My Profile</h1>
    <p class="page-sub">Update your contact information and change your password</p>
  </div>
</div>

<!-- Profile Card -->
<div class="card-dark mb-4">
  <div class="d-flex align-items-center gap-3 flex-wrap">
    <div class="profile-photo-wrap">
      <div id="profilePhotoWrap" class="profile-photo-circle">
        <?php if (!empty($user['profile_photo']) && file_exists('../uploads/photos/' . $user['profile_photo'])): ?>
          <img src="../uploads/photos/<?= htmlspecialchars($user['profile_photo']) ?>" alt="Photo" style="width:100%;height:100%;object-fit:cover">
        <?php else: ?>
          <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
        <?php endif; ?>
      </div>
      <label for="photoInput" title="Change photo" class="photo-upload-btn">+</label>
      <input type="file" id="photoInput" accept="image/jpeg,image/png,image/gif,image/webp" class="photo-input-hidden">
    </div>
    <div class="flex-grow-1">
      <h5 class="mb-1 fw-bold"><?= htmlspecialchars($user['full_name']) ?></h5>
      <div class="profile-meta">
        @<?= htmlspecialchars($user['username']) ?> &nbsp;·&nbsp;
        Member since <?= date('F Y', strtotime($user['created_at'])) ?>
      </div>
      <div class="mt-2 d-flex gap-2 flex-wrap">
        <span class="badge-pill badge-user">Customer</span>
        <span class="badge-pill badge-<?= $user['status'] ?>"><?= ucfirst($user['status']) ?></span>
        <?php if ($customer): ?>
        <span class="badge-pill badge-res"><?= $customer['service_type'] ?></span>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($customer): ?>
    <div class="profile-accounts">
      Account No: <span class="mono-link"><?= $customer['account_no'] ?></span><br>
      Meter No: <span class="mono-link"><?= $customer['meter_no'] ?></span>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($customer): ?>
<div class="card-dark mb-4">
  <h6 class="fw-bold mb-3">
    Account Details
    <small class="section-note">(Managed by Admin — read-only)</small>
  </h6>
  <div class="row g-3">
    <?php foreach ([
      ['Account No.',  $customer['account_no']],
      ['Meter No.',    $customer['meter_no']],
      ['Service Type', $customer['service_type']],
      ['Address',      $customer['address']],
    ] as [$lbl, $val]): ?>
    <div class="col-md-3">
      <label class="form-label"><?= $lbl ?></label>
      <input type="text" class="form-control" value="<?= htmlspecialchars($val) ?>" readonly>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="card-dark mb-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h6 class="fw-bold mb-0">Edit My Information</h6>
    
  </div>
  <form id="profileInfoForm">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">First Name *</label>
        <?php
          $suffixes   = ['Jr.', 'Sr.', 'II', 'III', 'IV'];
          $nameParts  = explode(' ', trim($user['full_name']));
          $pSuffix    = '';
          if (count($nameParts) > 1 && in_array(end($nameParts), $suffixes)) {
              $pSuffix = array_pop($nameParts);
          }
          $firstName  = array_shift($nameParts) ?? '';
          $lastName   = count($nameParts) ? array_pop($nameParts) : '';
          $middleName = implode(' ', $nameParts);
        ?>
        <input type="text" id="pFirstName" class="form-control" value="<?= htmlspecialchars($firstName) ?>" required placeholder="First name">
      </div>
      <div class="col-md-6">
        <label class="form-label">Middle Name</label>
        <input type="text" id="pMiddleName" class="form-control" value="<?= htmlspecialchars($middleName) ?>" placeholder="Middle name (optional)">
      </div>
      <div class="col-md-6">
        <label class="form-label">Last Name</label>
        <input type="text" id="pLastName" class="form-control" value="<?= htmlspecialchars($lastName) ?>" placeholder="Last name">
      </div>
      <div class="col-md-6">
        <label class="form-label">Suffix</label>
        <select id="pSuffix" class="form-select">
          <option value="">— None —</option>
          <?php foreach (['Jr.','Sr.','II','III','IV'] as $s): ?>
          <option value="<?= $s ?>"<?= $pSuffix === $s ? ' selected' : '' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6">
        <label class="form-label">Username</label>
        <input type="text" class="form-control" value="<?= htmlspecialchars($user['username']) ?>" readonly>
      </div>
      <div class="col-md-6">
        <label class="form-label">Email Address</label>
        <input type="email" id="pEmail" class="form-control" value="<?= htmlspecialchars($user['email'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Contact Number</label>
        <input type="text" id="pContact" class="form-control" maxlength="11" placeholder="09XXXXXXXXX" value="<?= htmlspecialchars($user['contact'] ?? '') ?>">
        <div style="color:var(--muted); font-size:0.82rem; margin-top:4px; font-weight:500;">✔ Must start with '09' and be exactly 11 digits (e.g., 09123456789)</div>
      </div>
    </div>
    <button type="button" id="saveInfoBtn" class="btn btn-success-glow mt-3">
      Save Changes
    </button>
  </form>
</div>

<div class="card-dark">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h6 class="fw-bold mb-0">Change Password</h6>
    
  </div>
  <form id="pwForm" class="pw-form">
    <div class="mb-3">
      <label class="form-label">Current Password *</label>
      <input type="password" id="currentPw" class="form-control" placeholder="Enter current password">
    </div>
    <div class="mb-3">
      <label class="form-label">New Password *</label>
      <input type="password" id="newPw" class="form-control" placeholder="Min. 8 chars, upper, lower, number, special">
    </div>
    <div class="mb-3">
      <label class="form-label">Confirm New Password *</label>
      <input type="password" id="confirmPw" class="form-control" placeholder="Re-enter new password">
    </div>
    <button type="button" id="savePwBtn" class="btn btn-primary-glow">
      Update Password
    </button>
  </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var photoInput = document.getElementById('photoInput');
    if (!photoInput) return;
    photoInput.addEventListener('change', function () {
        var file = this.files[0];
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) {
            alert('Photo must be under 2MB.');
            return;
        }
        var fd = new FormData();
        fd.append('action', 'upload_photo');
        fd.append('photo', file);
        fetch('../ajax/profile.php?portal=user', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res.status === 'success') {
                    var wrap = document.getElementById('profilePhotoWrap');
                    wrap.innerHTML = '<img src="../uploads/photos/' + res.filename + '?t=' + Date.now() + '" alt="Photo" style="width:100%;height:100%;object-fit:cover">';
                    var sideAvatar = document.getElementById('sidebarAvatarWrap');
                    if (sideAvatar) {
                        sideAvatar.innerHTML = '<img src="../uploads/photos/' + res.filename + '?t=' + Date.now() + '" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%">';
                    }
                } else {
                    alert(res.message || 'Upload failed.');
                }
            })
            .catch(function () { alert('Upload failed. Please try again.'); });
    });
});
</script>

<?php include_page_bottom(); ?>
