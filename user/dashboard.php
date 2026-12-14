<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('user');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireUser();

$uid   = $_SESSION['user_id'];
$stmt  = $conn->prepare("SELECT * FROM customers WHERE user_id = ? LIMIT 1");
$stmt->bind_param("i", $uid);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();

include_page_top('My Dashboard', 'Your electricity billing overview', 'user');

if (!$customer): ?>
  <div class="info-box warning">
    
    Your account is not yet linked to a customer record. Please contact the admin.
  </div>
<?php include_page_bottom(); exit(); endif;

$cid = $customer['id'];

$stmt = $conn->prepare("SELECT * FROM bills WHERE customer_id = ? AND status IN ('unpaid', 'overdue') ORDER BY due_date ASC LIMIT 1");
$stmt->bind_param("i", $cid);
$stmt->execute();
$unpaid = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM bills WHERE customer_id = ? AND status IN ('unpaid','overdue')");
$stmt->bind_param("i", $cid);
$stmt->execute();
$unpaidCount = $stmt->get_result()->fetch_assoc()['c'];

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM bills WHERE customer_id = ? AND status = 'pending'");
$stmt->bind_param("i", $cid);
$stmt->execute();
$pendingCount = (int) $stmt->get_result()->fetch_assoc()['c'];

$stmt = $conn->prepare("SELECT * FROM bills WHERE customer_id = ? ORDER BY STR_TO_DATE(CONCAT('01 ', billing_month), '%d %M %Y') DESC, id DESC LIMIT 1");
$stmt->bind_param("i", $cid);
$stmt->execute();
$currentBill = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare("SELECT * FROM payments WHERE customer_id = ? ORDER BY payment_date DESC LIMIT 1");
$stmt->bind_param("i", $cid);
$stmt->execute();
$lastPayment = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare("SELECT billing_month, consumption, STR_TO_DATE(CONCAT('01 ', billing_month), '%d %M %Y') AS bill_date FROM bills WHERE customer_id = ? AND consumption IS NOT NULL ORDER BY STR_TO_DATE(CONCAT('01 ', billing_month), '%d %M %Y') ASC");
$stmt->bind_param("i", $cid);
$stmt->execute();
$chartData = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<div class="welcome-bar">
  Welcome back, <strong><?= htmlspecialchars($_SESSION['full_name']) ?></strong> &nbsp;·&nbsp;
  Account: <span class="mono-code"><?= htmlspecialchars($customer['account_no']) ?></span> &nbsp;·&nbsp;
  Meter: <span class="mono-code"><?= htmlspecialchars($customer['meter_no']) ?></span> &nbsp;·&nbsp;
  <?= $customer['service_type'] ?>
</div>

<?php
$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM bills WHERE customer_id = ?");
$stmt->bind_param("i", $cid);
$stmt->execute();
$totalBillCount = $stmt->get_result()->fetch_assoc()['c'];
?>

<?php if ($unpaid): 
    $isOverdue   = $unpaid['status'] === 'overdue';
    $label       = $isOverdue ? 'OVERDUE' : 'UNPAID';
    $bannerColor = $isOverdue ? 'var(--danger)' : 'var(--warning)';
?>
<div class="bill-banner <?= $isOverdue ? 'banner-overdue' : 'banner-unpaid' ?>">
  <div>
    <strong class="<?= $isOverdue ? 'bill-banner-title-overdue' : 'bill-banner-title-unpaid' ?>">
      You have <?= $unpaidCount ?> <?= strtolower($label) ?> bill<?= $unpaidCount > 1 ? 's' : '' ?>
    </strong><br>
    <small class="bill-banner-sub"><?= $unpaid['bill_no'] ?> — <?= $unpaid['billing_month'] ?> — Due: <?= $unpaid['due_date'] ?></small>
  </div>
  <div class="bill-banner-right">
    <div class="<?= $isOverdue ? 'bill-banner-amount-overdue' : 'bill-banner-amount-unpaid' ?>">₱<?= number_format($unpaid['total_amount'], 2) ?></div>
    <a href="bills.php" class="<?= $isOverdue ? 'bill-banner-btn-overdue' : 'bill-banner-btn-unpaid' ?>">
      View Bill
    </a>
  </div>
</div>
<?php elseif ($totalBillCount === 0): ?>
<div class="info-box info mb-4">
  
  No bills have been generated for your account yet. Your billing will appear here once the admin generates your first bill.
</div>
<?php elseif ($pendingCount > 0): ?>
<div class="info-box info mb-4">
  Your online payment for <?= $pendingCount ?> bill<?= $pendingCount > 1 ? 's' : '' ?> is waiting for the billing office to verify it.
</div>
<?php else: ?>
<div class="info-box success mb-4"> All your bills are paid. Great job!</div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <?php foreach ([
    ['Current Bill',   $currentBill  ? '₱' . number_format($currentBill['total_amount'], 2) : 'N/A',       $currentBill  ? $currentBill['billing_month']                           : '—', 'var(--warning)', ''],
    ['kWh This Month', $currentBill && $currentBill['consumption'] !== null ? number_format($currentBill['consumption'], 0) . ' kWh' : 'Not provided',        $currentBill && $currentBill['consumption'] !== null ? $currentBill['prev_reading'] . ' → ' . $currentBill['curr_reading'] : '—', 'var(--primary)', ''],
    ['Last Payment',   $lastPayment  ? '₱' . number_format($lastPayment['amount_paid'], 2) : 'None',        $lastPayment  ? $lastPayment['payment_date']                            : '—', 'var(--success)', ''],
  ] as [$lbl, $val, $sub, $col, $ic]): ?>
  <div class="col-md-4">
    <div class="stat-card">
      <div class="d-flex justify-content-between">
        <div>
          <div class="stat-label"><?= $lbl ?></div>
          <div class="stat-value mt-1" style="color:<?= $col ?>;font-size:19px"><?= $val ?></div>
          <div class="stat-sub mt-1"><?= $sub ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php if (!empty($chartData)): ?>
<div class="card-dark">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h6 class="mb-0 fw-bold">My Consumption History (kWh)</h6>
    
  </div>
  <?php $maxKwh = max(array_column($chartData, 'consumption')) ?: 1; ?>
  <div class="mini-bar-wrap">
    <?php foreach ($chartData as $b): ?>
    <div class="mini-bar-col">
      <div class="mini-bar-val" style="color:var(--primary)"><?= number_format($b['consumption'], 0) ?></div>
      <div class="mini-bar" style="height:<?= ($b['consumption'] / $maxKwh) * 65 ?>px;background:var(--primary);box-shadow:0 0 8px rgba(22,119,210,.4)"></div>
      <div class="mini-bar-label" style="font-size:11px;line-height:1.3;text-align:center"><?= htmlspecialchars($b['billing_month']) ?></div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>



<?php include_page_bottom(); ?>
