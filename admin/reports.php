<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireAdmin();

$totalCollected = $conn->query("SELECT COALESCE(SUM(amount_paid), 0) AS c FROM payments")->fetch_assoc()['c'];
$totalUnpaid    = $conn->query("SELECT COUNT(*) AS c FROM bills WHERE status IN ('unpaid','pending')")->fetch_assoc()['c'];
$amtUnpaid      = $conn->query("SELECT COALESCE(SUM(total_amount), 0) AS c FROM bills WHERE status IN ('unpaid', 'pending', 'overdue')")->fetch_assoc()['c'];
$totalOverdue   = $conn->query("SELECT COUNT(*) AS c FROM bills WHERE status = 'overdue'")->fetch_assoc()['c'];

$monthly = $conn->query("SELECT DATE_FORMAT(MIN(payment_date),'%M %Y') AS mo, COUNT(*) AS count, SUM(amount_paid) AS total FROM payments GROUP BY DATE_FORMAT(payment_date,'%Y-%m') ORDER BY DATE_FORMAT(payment_date,'%Y-%m') DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);

$unpaidList = $conn->query("SELECT b.bill_no, b.billing_month, b.total_amount, b.due_date, b.status, c.full_name, c.account_no FROM bills b JOIN customers c ON b.customer_id = c.id WHERE b.status IN ('unpaid','pending','overdue') ORDER BY b.due_date ASC")->fetch_all(MYSQLI_ASSOC);

$topCustomers = $conn->query("SELECT c.full_name, c.account_no, SUM(b.consumption) AS total_kwh, SUM(b.total_amount) AS total_billed FROM bills b JOIN customers c ON b.customer_id = c.id GROUP BY c.id HAVING COUNT(b.consumption)>0 ORDER BY total_kwh DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);

include_page_top('Reports', 'Billing and collection summaries', 'admin');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Reports & Summary</h1>
    <p class="page-sub">Collection reports, unpaid bills, and customer analytics</p>
  </div>
  <button class="btn btn-primary-glow" onclick="window.print()">
    Print Report
  </button>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Collected',      '₱' . number_format($totalCollected, 2), '', 'var(--success)'],
    ['Unpaid Bills',         $totalUnpaid . ' bills',                  '', 'var(--warning)'],
    ['Uncollected Amount',   '₱' . number_format($amtUnpaid, 2),      '', 'var(--danger)'],
    ['Overdue Bills',        $totalOverdue . ' bills',                 '', 'var(--danger)'],
  ] as [$lbl, $val, $ic, $col]): ?>
  <div class="col-6 col-md-3">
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

<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="card-dark h-100">
      <h6 class="mb-3 fw-bold">Monthly Collections</h6>
      <div class="table-wrap">
        <table class="table-dark-custom">
          <thead><tr><th>Month</th><th>Payments</th><th>Total Collected</th></tr></thead>
          <tbody>
          <?php if (empty($monthly)): ?>
            <tr><td colspan="3" class="text-center text-muted py-3">No payment records yet.</td></tr>
          <?php else: foreach ($monthly as $m): ?>
            <tr>
              <td><?= $m['mo'] ?></td>
              <td class="tc-pay-count"><?= $m['count'] ?> payments</td>
              <td class="tc-amount">₱<?= number_format($m['total'], 2) ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card-dark h-100">
      <h6 class="mb-3 fw-bold">Top Customers by Recorded Consumption</h6>
      <div class="table-wrap">
        <table class="table-dark-custom">
          <thead><tr><th>#</th><th>Customer</th><th>Total kWh</th><th>Total Billed</th></tr></thead>
          <tbody>
          <?php if (empty($topCustomers)): ?>
            <tr><td colspan="4" class="text-center text-muted py-3">No data yet.</td></tr>
          <?php else: foreach ($topCustomers as $i => $c): ?>
            <tr>
              <td class="tc-rank">#<?= $i + 1 ?></td>
              <td><?= htmlspecialchars($c['full_name']) ?><br><small class="text-muted tc-amount-sm"><?= $c['account_no'] ?></small></td>
              <td class="tc-account"><?= number_format($c['total_kwh'], 2) ?> kWh</td>
              <td class="tc-amount">₱<?= number_format($c['total_billed'], 2) ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="card-dark">
  <h6 class="mb-3 fw-bold">Unpaid & Overdue Bills Report</h6>
  <div class="table-wrap">
    <table class="table-dark-custom">
      <thead><tr><th>Bill No.</th><th>Customer</th><th>Account No.</th><th>Month</th><th>Amount Due</th><th>Due Date</th><th>Status</th></tr></thead>
      <tbody>
      <?php if (empty($unpaidList)): ?>
        <tr><td colspan="7" class="text-center py-4 tc-all-paid">All bills are paid!</td></tr>
      <?php else: foreach ($unpaidList as $b):
        $sc = ['overdue' => 'badge-overdue', 'pending' => 'badge-pending'][$b['status']] ?? 'badge-unpaid'; ?>
        <tr>
          <td class="tc-bill-no"><?= $b['bill_no'] ?></td>
          <td><?= htmlspecialchars($b['full_name']) ?></td>
          <td class="tc-account"><?= $b['account_no'] ?></td>
          <td><?= $b['billing_month'] ?></td>
          <td class="tc-due">₱<?= number_format($b['total_amount'], 2) ?></td>
          <td><?= $b['due_date'] ?></td>
          <td><span class="badge-pill <?= $sc ?>"><?= ucfirst($b['status']) ?></span></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include_page_bottom(); ?>
