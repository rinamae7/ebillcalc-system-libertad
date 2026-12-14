<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireAdmin();

include_page_top('Customers', 'Manage customer records', 'admin');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Customer Management</h1>
    <p class="page-sub">Add, edit, delete and search customers. CSV imports save meter readings; generate bills in Bill Management.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap"><button type="button" class="btn btn-outline-secondary" id="importCsvBtn">Import CSV</button>
  <input type="file" id="customerCsv" accept=".csv,text/csv" hidden>
  <button class="btn btn-primary-glow" id="addCustomerBtn">
    Add Customer
  </button></div>
</div>

<div id="importResult" class="alert d-none mb-3" role="status" aria-live="polite" style="white-space:pre-wrap;overflow-wrap:anywhere"></div>

<div class="search-bar">
  <input type="text" id="customerSearch" class="form-control" placeholder="Search by name, account no, meter no, address, or type...">
  <select id="statusFilter" class="form-select filter-select">
    <option value="">All Status</option>
    <option value="active">Active</option>
    <option value="inactive">Inactive</option>
  </select>

</div>

<div class="table-wrap">
  <table class="table-dark-custom" id="customerTable">
    <thead>
      <tr>
        <th>Account No.</th><th>Full Name</th><th>Address</th>
        <th>Meter No.</th><th>Type</th><th>Status</th><th>Linked User</th><th>Actions</th>
      </tr>
    </thead>
    <tbody><tr><td colspan="8" class="text-center text-muted py-4">Loading...</td></tr></tbody>
  </table>
</div>

<div class="modal fade" id="customerModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="customerModalLabel">Add Customer</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="customerForm">
          <input type="hidden" id="customerId">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Full Name *</label>
              <input type="text" id="cFullName" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Account No. *</label>
              <div class="input-group">
                <input type="text" id="cAccountNo" class="form-control" placeholder="e.g. ACC-005" required>
                <span class="input-group-text text-muted" style="background:var(--card-bg);border-color:var(--border);font-size:11px;cursor:default" title="Auto-generated">Auto</span>
              </div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Meter No. *</label>
              <div class="input-group">
                <input type="text" id="cMeterNo" class="form-control" placeholder="e.g. MTR-005" required>
                <span class="input-group-text text-muted" style="background:var(--card-bg);border-color:var(--border);font-size:11px;cursor:default" title="Auto-generated">Auto</span>
              </div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Service Type</label>
              <select id="cServiceType" class="form-select">
                <option>Residential</option><option>Commercial</option>
              </select>
            </div>
            <div class="col-md-6"><label class="form-label">Email</label><input type="email" id="cEmail" maxlength="100" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Contact No.</label><input id="cContact" maxlength="11" class="form-control" placeholder="09XXXXXXXXX"></div>
            <div class="col-md-6"><label class="form-label">Service Area</label><input class="form-control" value="Libertad, Hilongos, Leyte" readonly></div>
            <div class="col-md-6"><label class="form-label">Purok *</label><select id="cPurok" class="form-select" required><option value="">Select purok</option><?php for ($i=1;$i<=5;$i++): ?><option value="<?= $i ?>">Purok <?= $i ?></option><?php endfor; ?></select></div>
            <div class="col-md-6">
              <label class="form-label">Status</label>
              <select id="cStatus" class="form-select">
                <option value="active">Active</option><option value="inactive">Inactive</option>
              </select>
            </div>
            <div class="col-md-6"><label class="form-label">Linked Account</label><input id="cLinked" class="form-control" readonly placeholder="Create in Users"></div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success-glow" id="saveCustomerBtn">
          Save Record
        </button>
      </div>
    </div>
  </div>
</div>

<?php include_page_bottom(); ?>
