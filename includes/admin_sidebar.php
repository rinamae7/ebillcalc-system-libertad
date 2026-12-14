<?php
$current = basename($_SERVER['PHP_SELF']);
if ($current === 'bill_view.php') $current = 'bills.php';
$links = [
    ['dashboard.php',       'Dashboard'],
    ['customers.php',       'Customers'],
    ['bills.php',           'Bills'],
    ['email_notifications.php', 'Email Notifications'],
    ['payments.php',        'Payments'],
    ['online_payments.php', 'Online Submissions'],
    ['reports.php',         'Reports'],
    ['users.php',           'Users'],
];

$adminPhoto = '';
if (isset($_SESSION['user_id'])) {
    global $conn;
    $sid = $_SESSION['user_id'];
    $sq  = $conn->prepare("SELECT profile_photo FROM users WHERE id = ?");
    $sq->bind_param("i", $sid);
    $sq->execute();
    $sr = $sq->get_result()->fetch_assoc();
    if (!empty($sr['profile_photo']) && file_exists('../uploads/photos/' . $sr['profile_photo'])) {
        $adminPhoto = '../uploads/photos/' . htmlspecialchars($sr['profile_photo']);
    }
}
?>
<div class="sidebar d-flex flex-column">
  <div class="sidebar-brand">
    <div class="brand-icon"><i class="bi bi-lightning-charge-fill"></i></div>
    <div>
      <div class="brand-name">E-BillCalc</div>
      <div class="brand-sub">Admin Panel</div>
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
        <div id="sidebarAvatarWrap" class="sidebar-avatar admin-avatar">
          <?php if ($adminPhoto): ?>
            <img src="<?= $adminPhoto ?>" alt="">
          <?php else: ?>
            <?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?>
          <?php endif; ?>
        </div>
        <div>
          <div class="user-name"><?= htmlspecialchars($_SESSION['full_name']) ?></div>
          <div class="user-role">Admin</div>
        </div>
      </div>
    </a>
    <a href="#" class="btn btn-sm btn-outline-secondary w-100 mt-2" id="logoutBtn">
      Logout
    </a>
  </div>
</div>
