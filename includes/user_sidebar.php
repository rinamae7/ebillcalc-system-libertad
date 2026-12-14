<?php
$current = basename($_SERVER['PHP_SELF']);
$links = [
    ['dashboard.php', 'My Dashboard'],
    ['bills.php',     'My Bills'],
    ['pay.php',       'Pay Bill Online'],
    ['payments.php',  'Payment History'],
    ['profile.php',   'My Profile'],
];

$userPhoto = '';
if (isset($_SESSION['user_id'])) {
    global $conn;
    $sid = $_SESSION['user_id'];
    $sq  = $conn->prepare("SELECT profile_photo FROM users WHERE id = ?");
    $sq->bind_param("i", $sid);
    $sq->execute();
    $sr = $sq->get_result()->fetch_assoc();
    if (!empty($sr['profile_photo']) && file_exists('../uploads/photos/' . $sr['profile_photo'])) {
        $userPhoto = '../uploads/photos/' . htmlspecialchars($sr['profile_photo']);
    }
}
?>
<div class="sidebar d-flex flex-column">
  <div class="sidebar-brand">
    <div class="brand-icon"><i class="bi bi-lightning-charge-fill"></i></div>
    <div>
      <div class="brand-name">E-BillCalc</div>
      <div class="brand-sub">Customer Portal</div>
    </div>
  </div>
  <nav class="sidebar-nav flex-grow-1">
    <?php foreach ($links as [$file, $label]): ?>
    <a href="<?= $file ?>" class="nav-link <?= $current === $file ? 'active' : '' ?>">
      <?= $label ?>
    </a>
    <?php endforeach; ?>
  </nav>
  <div class="sidebar-footer">
    <a href="profile.php" class="sidebar-avatar-link">
      <div class="user-chip user-chip-clickable">
        <div id="sidebarAvatarWrap" class="sidebar-avatar">
          <?php if ($userPhoto): ?>
            <img src="<?= $userPhoto ?>" alt="">
          <?php else: ?>
            <?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?>
          <?php endif; ?>
        </div>
        <div>
          <div class="user-name"><?= htmlspecialchars($_SESSION['full_name']) ?></div>
          <div class="user-role text-info">Customer</div>
        </div>
      </div>
    </a>
    <a href="#" class="btn btn-sm btn-outline-secondary w-100 mt-2" id="logoutBtn">
      Logout
    </a>
  </div>
</div>
