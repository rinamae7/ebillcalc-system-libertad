<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('user');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireUser();

$uid  = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM customers WHERE user_id = ? LIMIT 1");
$stmt->bind_param("i", $uid);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();

$payments  = [];
$totalPaid = 0;
$unpaidAmt = 0;
$payCount  = 0;

if ($customer) {
    $cid = $customer['id'];

    $stmt = $conn->prepare("SELECT py.*, b.bill_no, b.billing_month, u.full_name AS recorded_by FROM payments py JOIN bills b ON py.bill_id = b.id LEFT JOIN users u ON py.created_by = u.id WHERE py.customer_id = ? ORDER BY py.payment_date DESC");
    $stmt->bind_param("i", $cid);
    $stmt->execute();
    $payments  = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $totalPaid = array_sum(array_column($payments, 'amount_paid'));
    $payCount  = count($payments);

    $stmt2 = $conn->prepare("SELECT COALESCE(SUM(total_amount), 0) AS c FROM bills WHERE customer_id = ? AND status IN ('unpaid','overdue')");
    $stmt2->bind_param("i", $cid);
    $stmt2->execute();
    $unpaidAmt = $stmt2->get_result()->fetch_assoc()['c'];
}

include_page_top('Payment History', 'Your payment records', 'user');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Payment History</h1>
    <p class="page-sub">Your complete payment records.</p>
  </div>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Paid (All Time)', '₱' . number_format($totalPaid, 2),  'var(--success)', ''],
    ['Payments Made',         $payCount . ' record' . ($payCount != 1 ? 's' : ''), 'var(--primary)', ''],
    ['Outstanding Balance',   '₱' . number_format($unpaidAmt, 2),  'var(--warning)', ''],
  ] as [$lbl, $val, $col, $ic]): ?>
  <div class="col-md-4">
    <div class="stat-card">
      <div class="d-flex justify-content-between">
        <div>
          <div class="stat-label"><?= $lbl ?></div>
          <div class="stat-value mt-1" style="color:<?= $col ?>"><?= $val ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php if (!$customer): ?>
  <div class="info-box warning">Your account is not linked to a customer record.</div>
<?php elseif (empty($payments)): ?>
  <div class="info-box info">No payment records found for your account yet.</div>
<?php else: ?>

<div class="search-bar">
  <input type="text" id="paySearch" class="form-control" placeholder="Search by OR no. or bill no...">
  
</div>

<div class="table-wrap" id="payTable">
  <table class="table-dark-custom">
    <thead>
      <tr>
        <th>OR No.</th><th>Bill No.</th><th>Billing Month</th>
        <th>Amount Paid</th><th>Payment Date</th><th>Method</th><th>Recorded By</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($payments as $py): ?>
    <tr data-or="<?= strtolower($py['or_no']) ?>" data-bill="<?= strtolower($py['bill_no']) ?>">
      <td class="tc-account"><?= $py['or_no'] ?></td>
      <td class="tc-bill-no"><?= $py['bill_no'] ?></td>
      <td><?= $py['billing_month'] ?></td>
      <td class="tc-amount">₱<?= number_format($py['amount_paid'], 2) ?></td>
      <td><?= $py['payment_date'] ?></td>
      <td><span class="badge-pill badge-res"><?= $py['payment_method'] ?></span></td>
      <td class="tc-dim"><?= htmlspecialchars($py['recorded_by'] ?? 'System') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="info-box mt-3"> 
  For discrepancies, contact the billing office and reference your OR number.
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var s = document.getElementById('paySearch');
    if (!s) return;
    s.addEventListener('keyup', function () {
        var q = s.value.toLowerCase();
        document.querySelectorAll('#payTable tbody tr').forEach(function (row) {
            row.style.display = (!q || row.dataset.or.includes(q) || row.dataset.bill.includes(q)) ? '' : 'none';
        });
    });
});
</script>

<?php endif; ?>
<?php include_page_bottom(); ?>
