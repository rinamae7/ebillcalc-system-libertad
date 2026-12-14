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

$bills = [];
if ($customer) {
    $cid  = $customer['id'];
    $stmt = $conn->prepare("SELECT * FROM bills WHERE customer_id = ? ORDER BY created_at DESC");
    $stmt->bind_param("i", $cid);
    $stmt->execute();
    $bills = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

include_page_top('My Bills', 'View and download your electricity bills', 'user');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">My Bills</h1>
    <p class="page-sub">View your billing history and print copies</p>
  </div>
</div>

<?php if (!$customer): ?>
  <div class="info-box warning">Your account is not linked to a customer record. Contact the admin.</div>
<?php elseif (empty($bills)): ?>
  <div class="info-box info">No bills found for your account yet.</div>
<?php else: ?>

<div class="search-bar">
  <input type="text" id="uBillSearch" class="form-control" placeholder="Search by bill no. or month...">
  <select id="uBillStatusFilter" class="form-select filter-select">
    <option value="">All Status</option>
    <option value="unpaid">Unpaid</option>
    <option value="paid">Paid</option>
    <option value="overdue">Overdue</option>
    <option value="pending">Pending Approval</option>
  </select>
  
</div>

<div class="table-wrap" id="uBillTable">
  <table class="table-dark-custom">
    <thead>
      <tr>
        <th>Bill No.</th><th>Month</th><th>kWh Used</th><th>Base Charge</th>
        <th>VAT (12%)</th><th>Total Amount</th><th>Due Date</th><th>Status</th><th>Action</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($bills as $b):
      $sc = ['paid' => 'badge-paid', 'unpaid' => 'badge-unpaid', 'overdue' => 'badge-overdue', 'pending' => 'badge-pending'][$b['status']] ?? '';
      $details = htmlspecialchars(json_encode([
        'bill_no'       => $b['bill_no'],
        'bill_source'   => $b['bill_source'] ?? 'calculated',
        'billing_month' => $b['billing_month'],
        'prev_reading'  => $b['prev_reading'],
        'curr_reading'  => $b['curr_reading'],
        'consumption'   => $b['consumption'],
        'rate'          => $b['rate'],
        'base_charge'   => $b['base_charge'],
        'vat'           => $b['vat'],
        'total_amount'  => $b['total_amount'],
        'due_date'      => $b['due_date'],
        'status'        => $b['status'],
      ]), ENT_QUOTES);
    ?>
    <tr data-month="<?= strtolower($b['billing_month']) ?>"
        data-billno="<?= strtolower($b['bill_no']) ?>"
        data-status="<?= $b['status'] ?>">
      <td class="tc-bill-no"><?= $b['bill_no'] ?></td>
      <td><?= $b['billing_month'] ?></td>
      <td class="tc-kwh"><?= $b['consumption'] === null ? 'Not provided' : number_format($b['consumption'], 2) . ' kWh' ?></td>
      <td class="tc-amount-sm"><?= $b['base_charge'] === null ? 'Not provided' : '₱' . number_format($b['base_charge'], 2) ?></td>
      <td class="tc-amount-sm"><?= $b['vat'] === null ? 'Not provided' : '₱' . number_format($b['vat'], 2) ?></td>
      <td class="tc-amount">₱<?= number_format($b['total_amount'], 2) ?></td>
      <td><?= $b['due_date'] ?></td>
      <td><span class="badge-pill <?= $sc ?>"><?= $b['status'] === 'pending' ? 'Pending Approval' : ucfirst($b['status']) ?></span></td>
      <td>
        <button class="btn-icon btn-view" onclick='showBillDetail(<?= $details ?>)'>
          View
        </button>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="modal fade" id="billDetailModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="billDetailTitle">Bill Details</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="billDetailBody"></div>
      <div class="modal-footer">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
        <button class="btn btn-primary-glow btn-sm" onclick="window.print()">
          Print Bill
        </button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var search    = document.getElementById('uBillSearch');
    var statusSel = document.getElementById('uBillStatusFilter');
    if (!search) return;

    function filterTable() {
        var q  = search.value.toLowerCase();
        var st = statusSel.value;
        document.querySelectorAll('#uBillTable tbody tr').forEach(function (row) {
            var matchQ = !q  || row.dataset.month.includes(q) || row.dataset.billno.includes(q);
            var matchS = !st || row.dataset.status === st;
            row.style.display = (matchQ && matchS) ? '' : 'none';
        });
    }

    search.addEventListener('keyup', filterTable);
    statusSel.addEventListener('change', filterTable);
});

function showBillDetail(b) {
    document.getElementById('billDetailTitle').textContent = 'Bill Details — ' + b.billing_month + ' (' + b.bill_no + ')';
    var sc = {paid: 'badge-paid', unpaid: 'badge-unpaid', overdue: 'badge-overdue', pending: 'badge-pending'}[b.status] || '';
    var reading = v => v == null ? 'Not provided' : Number(v).toFixed(2) + ' kWh';
    var amount = v => v == null ? 'Not provided' : '₱' + Number(v).toFixed(2);
    document.getElementById('billDetailBody').innerHTML =
        (b.bill_source === 'csv' ? '<div class="info-box info mb-3">Imported assessed amount from CSV. No extra VAT was added; charge breakdown not provided.</div>' : '') +
        '<div class="row g-3 mb-3">' +
        '<div class="col-4"><div class="bill-detail-row"><p class="bill-detail-label">Previous Reading</p><p class="bill-detail-value bdv-muted">' + reading(b.prev_reading) + '</p></div></div>' +
        '<div class="col-4"><div class="bill-detail-row"><p class="bill-detail-label">Current Reading</p><p class="bill-detail-value bdv-muted">' + reading(b.curr_reading) + '</p></div></div>' +
        '<div class="col-4"><div class="bill-detail-row"><p class="bill-detail-label">Consumption</p><p class="bill-detail-value bdv-primary">' + reading(b.consumption) + '</p></div></div>' +
        '<div class="col-4"><div class="bill-detail-row"><p class="bill-detail-label">Rate per kWh</p><p class="bill-detail-value">' + amount(b.rate) + '</p></div></div>' +
        '<div class="col-4"><div class="bill-detail-row"><p class="bill-detail-label">Base Charge</p><p class="bill-detail-value">' + amount(b.base_charge) + '</p></div></div>' +
        '<div class="col-4"><div class="bill-detail-row"><p class="bill-detail-label">VAT (12%)</p><p class="bill-detail-value">' + amount(b.vat) + '</p></div></div>' +
        '</div>' +
        '<div class="bill-total-box mb-3" style="border-color:var(--warning)44">' +
        '<div><p class="btd-label">TOTAL AMOUNT DUE</p>' +
        '<p class="bill-total-amount tc-due">₱' + parseFloat(b.total_amount).toFixed(2) + '</p></div>' +
        '<div class="btd-right"><p class="btd-label">DUE DATE</p>' +
        '<p class="btd-date">' + b.due_date + '</p>' +
        '<span class="badge-pill ' + sc + '">' + (b.status === 'pending' ? 'Pending Approval' : b.status.charAt(0).toUpperCase() + b.status.slice(1)) + '</span></div></div>' +
        '<div class="info-box info">For payment concerns, visit the billing office with bill number: <strong>' + b.bill_no + '</strong></div>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('billDetailModal')).show();
}
</script>

<?php include_page_bottom(); ?>
