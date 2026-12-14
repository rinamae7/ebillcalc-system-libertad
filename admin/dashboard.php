<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireAdmin();

$totalCustomers = $conn->query("SELECT COUNT(*) AS c FROM customers WHERE status = 'active'")->fetch_assoc()['c'];
$totalBills     = $conn->query("SELECT COUNT(*) AS c FROM bills")->fetch_assoc()['c'];
$totalPaid      = $conn->query("SELECT COALESCE(SUM(amount_paid), 0) AS c FROM payments")->fetch_assoc()['c'];
$unpaid         = $conn->query("SELECT COUNT(*) AS c FROM bills WHERE status = 'unpaid'")->fetch_assoc()['c'];
$overdue        = $conn->query("SELECT COUNT(*) AS c FROM bills WHERE status = 'overdue'")->fetch_assoc()['c'];

$recentBills = $conn->query("SELECT b.*, c.full_name AS cname FROM bills b JOIN customers c ON b.customer_id = c.id ORDER BY b.created_at DESC, b.id DESC LIMIT 8")->fetch_all(MYSQLI_ASSOC);

$monthly = $conn->query("
    SELECT
        DATE_FORMAT(payment_date, '%b %Y') AS mo,
        DATE_FORMAT(payment_date, '%Y-%m') AS mo_sort,
        SUM(amount_paid) AS total
    FROM payments
    WHERE payment_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
      AND payment_date <  DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01')
    GROUP BY mo_sort, mo
    ORDER BY mo_sort ASC
")->fetch_all(MYSQLI_ASSOC);

include_page_top('Dashboard', 'System overview', 'admin');
?>

<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Customers', $totalCustomers,                      '',     'var(--primary)'],
    ['Total Bills',     $totalBills,                          '',     'var(--purple)'],
    ['Total Collections','₱' . number_format($totalPaid, 2), '',     'var(--success)'],
    ['Unpaid Bills',    $unpaid,                              '',     'var(--warning)'],
    ['Overdue Bills',   $overdue,                             '',     'var(--danger)'],
  ] as [$lbl, $val, $ic, $col]): ?>
  <div class="col-6 col-md-4 col-xl">
    <div class="stat-card">
      <div class="d-flex justify-content-between align-items-start">
        <div>
          <div class="stat-label"><?= $lbl ?></div>
          <div class="stat-value mt-1" style="color:<?= $col ?>"><?= $val ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card-dark">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="mb-0 fw-bold">Recent Bills</h6>

      </div>
      <div class="table-wrap">
        <table class="table-dark-custom">
          <thead><tr><th>Bill No.</th><th>Customer</th><th>Month</th><th>Amount</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($recentBills as $b):
            $sc = ['paid' => 'badge-paid', 'unpaid' => 'badge-unpaid', 'overdue' => 'badge-overdue', 'pending' => 'badge-pending'][$b['status']] ?? ''; ?>
            <tr>
              <td class="tc-bill-no"><?= htmlspecialchars($b['bill_no']) ?></td>
              <td><?= htmlspecialchars($b['cname']) ?></td>
              <td><?= htmlspecialchars($b['billing_month']) ?></td>
              <td class="tc-amount">₱<?= number_format($b['total_amount'], 2) ?></td>
              <td><span class="badge-pill <?= $sc ?>"><?= ucfirst($b['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card-dark">
      <h6 class="mb-3 fw-bold">Collections (Last 6 Months)</h6>
      <?php
      $maxVal = !empty($monthly) ? max(array_column($monthly, 'total')) : 1;
      if ($maxVal == 0) $maxVal = 1;
      ?>
      <div class="mini-bar-wrap">
        <?php foreach ($monthly as $m):
          $amt = (float)$m['total'];
          if ($amt >= 1000000)      $label = '₱' . number_format($amt / 1000000, 2) . 'M';
          elseif ($amt >= 1000)     $label = '₱' . number_format($amt / 1000, 1) . 'k';
          else                      $label = '₱' . number_format($amt, 0);
        ?>
        <div class="mini-bar-col">
          <div class="mini-bar-val" style="color:var(--primary)"><?= $label ?></div>
          <div class="mini-bar" style="height:<?= ($m['total'] / $maxVal) * 60 ?>px;background:var(--primary);box-shadow:0 0 8px rgba(22,119,210,.4)"></div>
          <div class="mini-bar-label"><?= $m['mo'] ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php include_page_bottom(); ?>
