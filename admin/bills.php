<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");
require_once __DIR__ . "/../config/billing.php";

requireAdmin();
if (empty($_SESSION['bill_edit_token'])) $_SESSION['bill_edit_token'] = bin2hex(random_bytes(32));

$customers = $conn->query("SELECT id, full_name, account_no FROM customers WHERE status = 'active' ORDER BY full_name")->fetch_all(MYSQLI_ASSOC);


include_page_top('Bills', 'Generate and manage electricity bills', 'admin');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Bill Management</h1>
    <p class="page-sub">Generate bills, manage billing status, or <a href="customers.php">import monthly meter readings from CSV</a>.</p>
  </div>
  <button class="btn btn-primary-glow" id="addBillBtn">
    Generate Bill
  </button>
</div>

<div class="info-box info mb-3">Imported readings are not bills yet. Choose Generate Bill and select a customer to load available readings.</div>
<div class="search-bar">
  <input type="text" id="billSearch" class="form-control" placeholder="Search by bill no., customer, month, or due date...">
  <select id="billStatusFilter" class="form-select filter-select">
    <option value="">All Status</option>
    <option value="unpaid">Unpaid</option>
    <option value="paid">Paid</option>
    <option value="overdue">Overdue</option>
    <option value="pending">Pending verification</option>
  </select>

</div>

<div class="table-wrap">
  <table class="table-dark-custom" id="billTable">
    <thead>
      <tr>
        <th>Bill No.</th><th>Customer</th><th>Month</th><th>Consumption</th>
        <th>Total Amount</th><th>Due Date</th><th>Status</th><th>Actions</th>
      </tr>
    </thead>
    <tbody><tr><td colspan="8" class="text-center text-muted py-4">Loading...</td></tr></tbody>
  </table>
</div>

<div class="modal fade" id="billModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="billModalLabel">Generate Bill</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="billForm">
          <input type="hidden" id="billId">
          <input type="hidden" id="bEditToken" value="<?= htmlspecialchars($_SESSION['bill_edit_token'], ENT_QUOTES) ?>">
          <input type="hidden" id="bEditVersion">
          <input type="hidden" id="bBillSource" value="calculated">
          <input type="hidden" id="bOriginalCustomer">
          <div id="bEditInfo" class="info-box info mb-3 d-none"></div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Customer *</label>
              <select id="bCustomerId" class="form-select">
                <option value="">— Select Customer —</option>
                <?php foreach ($customers as $c): ?>
                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['full_name']) ?> (<?= htmlspecialchars($c['account_no']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Billing Month *</label>
              <div class="spinner-row">
                <select id="monthSpinner" class="form-select spinner-select">
                  <option value="">Month</option>
                  <?php
                    $months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
                    foreach($months as $i => $m):
                  ?>
                  <option value="<?= $i+1 ?>"><?= $m ?></option>
                  <?php endforeach; ?>
                </select>
                <select id="yearSpinner" class="form-select spinner-select">
                  <?php for($y = 2000; $y <= date('Y') + 5; $y++): ?>
                  <option value="<?= $y ?>" <?= $y == date('Y') ? 'selected' : '' ?>><?= $y ?></option>
                  <?php endfor; ?>
                </select>
              </div>
              <input type="hidden" id="bBillingMonth">
            </div>
            <div class="col-md-4">
              <label class="form-label" id="bPrevLabel">Previous Reading (kWh) *</label>
              <input type="number" id="bPrevReading" class="form-control" step="0.01">
            </div>
            <div class="col-md-4">
              <label class="form-label" id="bCurrLabel">Current Reading (kWh) *</label>
              <input type="number" id="bCurrReading" class="form-control" step="0.01">
            </div>
            <div class="col-md-4" id="bRateGroup">
              <label class="form-label">Rate per kWh (₱) *</label>
              <input type="number" id="bRate" class="form-control" step="0.01" min="0.01" data-default-rate="<?= htmlspecialchars(DEFAULT_BILL_RATE, ENT_QUOTES) ?>">
            </div>
            <div class="col-12">
              <div class="info-box info">
                <strong id="bComputeLabel">Calculated from meter readings and the entered rate.</strong>
              </div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Consumption</label>
              <input type="text" id="bConsumption" class="form-control" readonly>
            </div>
            <div class="col-md-3" id="bBaseGroup">
              <label class="form-label">Base Charge (₱)</label>
              <input type="text" id="bBase" class="form-control" readonly>
            </div>
            <div class="col-md-3" id="bVatGroup">
              <label class="form-label">VAT 12% (₱)</label>
              <input type="text" id="bVat" class="form-control" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label" id="bTotalLabel">Total Amount (₱)</label>
              <input type="number" step="0.01" min="0" id="bTotal" class="form-control total-amount-input" readonly>
            </div>
            <div class="col-md-12">
              <label class="form-label">Due Date *</label>
              <input type="date" id="bDueDate" class="form-control">
            </div>

            <div class="col-12 d-none" id="bReasonGroup">
              <label class="form-label">Correction reason *</label>
              <textarea id="bReason" class="form-control" maxlength="255" rows="2" placeholder="Explain what was incorrect"></textarea>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success-glow" id="saveBillBtn">
          Save Bill
        </button>
      </div>
    </div>
  </div>
</div>

<?php include_page_bottom(); ?>
