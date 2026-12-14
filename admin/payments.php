<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireAdmin();

$unpaidBills = $conn->query("SELECT b.id, b.bill_no, b.total_amount, b.status, c.full_name FROM bills b JOIN customers c ON b.customer_id = c.id WHERE b.status IN ('unpaid', 'overdue') ORDER BY b.due_date")->fetch_all(MYSQLI_ASSOC);

include_page_top('Payments', 'Record and manage bill payments', 'admin');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Payment Management</h1>
    <p class="page-sub">Record payments, print receipts, void transactions</p>
  </div>
  <button class="btn btn-primary-glow" id="addPaymentBtn">
    Record Payment
  </button>
</div>

<div class="search-bar">
  <input type="text" id="paymentSearch" class="form-control" placeholder="Search by OR no., bill no., customer, date, or method...">
  <select id="paymentMethodFilter" class="form-select" style="max-width:180px">
    <option value="">All Methods</option>
    <option value="Cash">Cash</option>
    <option value="GCash">GCash</option>
    <option value="Bank Transfer">Bank Transfer</option>
  </select>
</div>

<div class="table-wrap">
  <table class="table-dark-custom" id="paymentTable">
    <thead>
      <tr>
        <th>OR No.</th><th>Bill No.</th><th>Customer</th><th>Amount Paid</th>
        <th>Payment Date</th><th>Method</th><th>Recorded By</th><th>Actions</th>
      </tr>
    </thead>
    <tbody><tr><td colspan="8" class="text-center text-muted py-4">Loading...</td></tr></tbody>
  </table>
</div>

<div class="modal fade" id="paymentModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Record Payment</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="paymentForm">
          <input type="hidden" id="pCustomerId">
          <div class="mb-3">
            <label class="form-label">Select Unpaid Bill *</label>
            <select id="pBillId" class="form-select">
              <option value="">— Select Bill —</option>
              <?php foreach ($unpaidBills as $b): ?>
              <option value="<?= $b['id'] ?>"><?= $b['bill_no'] ?><?= $b['status'] === 'overdue' ? ' [OVERDUE]' : '' ?> — <?= htmlspecialchars($b['full_name']) ?> (₱<?= number_format($b['total_amount'], 2) ?>)</option>
              <?php endforeach; ?>
            </select>

          </div>
          <div class="mb-3">
            <label class="form-label">Customer</label>
            <input type="text" id="pCustomerName" class="form-control" readonly>
          </div>
          <div class="mb-3">
            <label class="form-label">Amount Due (₱)</label>
            <input type="text" id="pAmountDue" class="form-control" readonly>
          </div>
          <div class="mb-3">
            <label class="form-label">Amount Paid (₱) *</label>
            <input type="number" id="pAmountPaid" class="form-control" step="0.01">
          </div>
          <div class="mb-3">
            <label class="form-label">Payment Date *</label>
            <input type="date" id="pPaymentDate" class="form-control" value="<?= date('Y-m-d') ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Payment Method</label>
            <select id="pPaymentMethod" class="form-select">
              <option>Cash</option><option>GCash</option><option>Bank Transfer</option>
            </select>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success-glow" id="savePaymentBtn">
          Record Payment
        </button>
      </div>
    </div>
  </div>
</div>

<?php include_page_bottom(); ?>
