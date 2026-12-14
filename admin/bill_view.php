<?php
require_once __DIR__ . '/../includes/session.php';
startPortalSession('admin');
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_top.php';

// This page only displays saved records. Never recalculate historical charges.
header('Cache-Control: no-store');
function viewEsc($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function viewText($value): string {
    return $value === null || $value === '' ? 'Not recorded' : viewEsc($value);
}
function viewNumber($value, string $prefix = '', string $suffix = ''): string {
    return $value === null || $value === '' || !is_numeric($value) ? 'Not recorded' : $prefix . number_format((float)$value, 2) . $suffix;
}
function viewRows($conn, string $sql, int $id): array {
    $stmt = $conn->prepare($sql);
    if (!$stmt || !$stmt->bind_param('i', $id) || !$stmt->execute()) throw new RuntimeException('Unable to load saved bill details.');
    $result = $stmt->get_result();
    if (!$result) throw new RuntimeException('Unable to load saved bill details.');
    $rows = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$bill = null; $payments = []; $submissions = []; $error = '';
try {
    if (!$id) { http_response_code(400); $error = 'Invalid bill number or link.'; }
    else {
        $bill = viewRows($conn, 'SELECT b.*, c.full_name AS customer_name, c.account_no, c.meter_no FROM bills b JOIN customers c ON c.id=b.customer_id WHERE b.id=?', $id)[0] ?? null;
        if (!$bill) { http_response_code(404); $error = 'Bill not found. It may have been deleted.'; }
        else {
            $payments = viewRows($conn, 'SELECT or_no, amount_paid, payment_date, payment_method FROM payments WHERE bill_id=? ORDER BY payment_date DESC,id DESC', $id);
            $submissions = viewRows($conn, 'SELECT amount_paid, payment_method, status, submitted_at, reviewed_at FROM online_payment_submissions WHERE bill_id=? ORDER BY submitted_at DESC,id DESC', $id);
        }
    }
} catch (Throwable $e) { http_response_code(500); $error = 'Unable to load bill details. Check the database connection and try again.'; }
include_page_top('Bills', 'View saved electricity bill details', 'admin');
?>
<div class="page-header">
  <div><h1 class="page-title">View Bill</h1><p class="page-sub">Read-only billing and payment information</p></div>
  <a class="btn btn-primary-glow" href="bills.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to Bills</a>
</div>
<?php if ($error !== ''): ?>
  <div class="info-box danger" role="alert"><?= viewEsc($error) ?></div>
<?php else:
  $status = $bill['status'] ?? '';
  $badge = ['paid'=>'badge-paid','unpaid'=>'badge-unpaid','overdue'=>'badge-overdue','pending'=>'badge-pending'][$status] ?? 'badge-unpaid';
  $fields = [
      'Bill Number'=>viewText($bill['bill_no']),
      'Customer'=>viewText($bill['customer_name']),
      'Account Number'=>viewText($bill['account_no']),
      'Meter Number'=>viewText($bill['meter_no']),
      'Billing Month'=>viewText($bill['billing_month']),
      'Due Date'=>viewText($bill['due_date']),
      'Previous Reading'=>viewNumber($bill['prev_reading'], '', ' kWh'),
      'Current Reading'=>viewNumber($bill['curr_reading'], '', ' kWh'),
      'Rate per kWh'=>viewNumber($bill['rate'], '₱', '/kWh'),
      'Consumption'=>viewNumber($bill['consumption'], '', ' kWh'),
      'Base Charge'=>viewNumber($bill['base_charge'], '₱'),
      'VAT (12%)'=>viewNumber($bill['vat'], '₱'),
  ];
?>
  <div class="card-dark mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
      <h5 class="mb-0"><?= viewText($bill['bill_no']) ?></h5>
      <span class="badge-pill <?= viewEsc($badge) ?>"><?= viewEsc($status === 'pending' ? 'Pending verification' : ucfirst($status)) ?></span>
    </div>
    <?php if (in_array($status, ['paid','pending'], true)): ?>
      <div class="info-box info mb-3"><i class="bi bi-lock" aria-hidden="true"></i> Locked: <?= $status === 'paid' ? 'Payment has been completed.' : 'Payment is awaiting verification.' ?> Saved billing information cannot be edited here.</div>
    <?php else: ?>
      <div class="info-box info mb-3">This page displays saved values only. Return to Bill Management to make an eligible correction.</div>
    <?php endif; ?>
    <?php if (($bill['bill_source'] ?? '') === 'csv'): ?>
      <div class="info-box warning mb-3">Legacy CSV bill: some charge components may not have been recorded. The original saved total is shown without recalculation.</div>
    <?php endif; ?>
    <div class="row g-3">
      <?php foreach ($fields as $label=>$value): ?>
        <div class="col-12 col-sm-6 col-lg-4">
          <div class="stat-card h-100"><div class="stat-label"><?= viewEsc($label) ?></div><div class="fw-semibold mt-1"><?= $value ?></div></div>
        </div>
      <?php endforeach; ?>
      <div class="col-12"><div class="stat-card"><div class="stat-label">Total Bill Amount</div><div class="stat-value tc-amount"><?= viewNumber($bill['total_amount'], '₱') ?></div></div></div>
    </div>
  </div>
  <div class="card-dark mb-3">
    <h5 class="mb-3">Recorded Payments</h5>
    <?php if (!$payments): ?><p class="text-muted mb-0">No recorded payments for this bill.</p><?php else: ?>
      <div class="table-wrap"><table class="table-dark-custom"><thead><tr><th>OR No.</th><th>Amount Paid</th><th>Payment Date</th><th>Method</th></tr></thead><tbody>
      <?php foreach ($payments as $p): ?><tr><td><?= viewText($p['or_no']) ?></td><td class="tc-amount"><?= viewNumber($p['amount_paid'], '₱') ?></td><td><?= viewText($p['payment_date']) ?></td><td><?= viewText($p['payment_method']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
  <div class="card-dark mb-3">
    <h5 class="mb-3">Online Payment Submissions</h5>
    <p class="page-sub">Submitted amounts are not confirmed payments until approved.</p>
    <?php if (!$submissions): ?><p class="text-muted mb-0">No online payment submissions for this bill.</p><?php else: ?>
      <div class="table-wrap"><table class="table-dark-custom"><thead><tr><th>Submitted Amount</th><th>Method</th><th>Status</th><th>Submitted At</th><th>Reviewed At</th></tr></thead><tbody>
      <?php foreach ($submissions as $p): ?><tr><td class="tc-amount"><?= viewNumber($p['amount_paid'], '₱') ?></td><td><?= viewText($p['payment_method']) ?></td><td><?= viewText(ucfirst($p['status'] ?? '')) ?></td><td><?= viewText($p['submitted_at']) ?></td><td><?= viewText($p['reviewed_at']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php include_page_bottom(); ?>
