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

$unpaidBills  = [];
$pendingBills = [];
if ($customer) {
    $cid  = $customer['id'];

    // Bills that still need payment (exclude ones already submitted)
    $stmt = $conn->prepare("SELECT * FROM bills WHERE customer_id = ? AND status IN ('unpaid','overdue') AND id NOT IN (SELECT bill_id FROM online_payment_submissions WHERE status = 'pending') ORDER BY due_date ASC");
    $stmt->bind_param("i", $cid);
    $stmt->execute();
    $unpaidBills = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Bills already submitted and waiting for admin approval
    $stmt2 = $conn->prepare("SELECT b.*, ops.submitted_at FROM bills b JOIN online_payment_submissions ops ON b.id = ops.bill_id WHERE b.customer_id = ? AND ops.status = 'pending' ORDER BY ops.submitted_at DESC");
    $stmt2->bind_param("i", $cid);
    $stmt2->execute();
    $pendingBills = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
}

include_page_top('Pay Bill', 'Pay your bill online using GCash or Bank Transfer', 'user');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Online Payment</h1>
    <p class="page-sub">Pay your unpaid bills securely using GCash or Bank Transfer</p>
  </div>
</div>

<?php if (!$customer): ?>
  <div class="info-box warning">Your account is not linked to a customer record. Contact the admin.</div>
<?php else: ?>

<?php if (!empty($pendingBills)): ?>
<div class="pay-card mb-4" style="border-color:rgba(185,119,14,.4);">
  <div class="pay-card-header" style="color:var(--warning);border-color:rgba(185,119,14,.2);background:rgba(185,119,14,.05);">
    <i class="bi bi-hourglass-split"></i> Bills Awaiting Admin Approval
  </div>
  <div class="pay-card-body">
    <p class="text-muted small mb-3">The following bill(s) have been submitted and are waiting for the admin to verify your payment.</p>
    <div class="bill-list">
      <?php foreach ($pendingBills as $b): ?>
      <div class="bill-option" style="cursor:default;border-color:rgba(185,119,14,.3);background:rgba(185,119,14,.04);">
        <div class="bill-opt-left">
          <div class="bill-opt-no"><?= $b['bill_no'] ?></div>
          <div class="bill-opt-month"><?= $b['billing_month'] ?></div>
        </div>
        <div class="bill-opt-right" style="text-align:right;">
          <div class="bill-opt-amt">&#8369;<?= number_format($b['total_amount'], 2) ?></div>
          <span class="badge-pill" style="background:rgba(185,119,14,.15);color:var(--warning);border:1px solid rgba(185,119,14,.3);">
            <i class="bi bi-hourglass-split"></i> Waiting for Approval
          </span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (empty($unpaidBills) && empty($pendingBills)): ?>
  <div class="info-box info" style="display:flex;align-items:center;gap:12px;">
    <i class="bi bi-check-circle-fill" style="color:var(--success);font-size:24px;"></i>
    <div><strong>You're all caught up!</strong> No outstanding bills found. Great job staying on top of your payments.</div>
  </div>
<?php elseif (empty($unpaidBills)): ?>
  <div class="info-box info" style="display:flex;align-items:center;gap:12px;">
    <i class="bi bi-clock" style="color:var(--warning);font-size:24px;"></i>
    <div><strong>No more bills to pay!</strong> Your submitted payment(s) above are pending admin verification.</div>
  </div>
<?php else: ?>

<div class="pay-steps mb-4">
  <div class="pay-step active" id="step-ind-1"><span class="step-num">1</span> Select Bill</div>
  <div class="step-line"></div>
  <div class="pay-step" id="step-ind-2"><span class="step-num">2</span> Choose Method</div>
  <div class="step-line"></div>
  <div class="pay-step" id="step-ind-3"><span class="step-num">3</span> Upload Proof</div>
  <div class="step-line"></div>
  <div class="pay-step" id="step-ind-4"><span class="step-num">4</span> Confirm</div>
</div>

<div id="step-1" class="pay-card">
  <div class="pay-card-header"><i class="bi bi-receipt"></i> Step 1 — Select Bill to Pay</div>
  <div class="pay-card-body">
    <p class="text-muted small mb-3">You have <strong><?= count($unpaidBills) ?></strong> unpaid bill(s). Select one to proceed with payment.</p>
    <div class="bill-list">
      <?php foreach ($unpaidBills as $b): ?>
      <div class="bill-option" onclick="selectBill(<?= htmlspecialchars(json_encode($b), ENT_QUOTES) ?>)" id="bill-opt-<?= $b['id'] ?>">
        <div class="bill-opt-left">
          <div class="bill-opt-no"><?= $b['bill_no'] ?></div>
          <div class="bill-opt-month"><?= $b['billing_month'] ?></div>
        </div>
        <div class="bill-opt-right">
          <div class="bill-opt-amt">₱<?= number_format($b['total_amount'], 2) ?></div>
          <span class="badge-pill <?= $b['status'] === 'overdue' ? 'badge-overdue' : 'badge-unpaid' ?>"><?= ucfirst($b['status']) ?></span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div id="step-2" class="pay-card" style="display:none;">
  <div class="pay-card-header"><i class="bi bi-credit-card"></i> Step 2 — Choose Payment Method</div>
  <div class="pay-card-body">
    <div id="step2-bill-summary" class="selected-bill-summary mb-4"></div>
    <p class="text-muted small mb-3">Select how you want to pay:</p>
    <div class="method-grid">
      <div class="method-card" onclick="selectMethod('GCash')" id="method-gcash">
        <div class="method-icon" style="background:linear-gradient(135deg,#1677d2,#168bd7);">
          <i class="bi bi-phone-fill"></i>
        </div>
        <div class="method-name">GCash</div>
        <div class="method-sub">Send via GCash number</div>
      </div>
      <div class="method-card" onclick="selectMethod('Bank Transfer')" id="method-bank">
        <div class="method-icon" style="background:linear-gradient(135deg,#168d70,#0f7a60);">
          <i class="bi bi-bank"></i>
        </div>
        <div class="method-name">Bank Transfer</div>
        <div class="method-sub">BDO, BPI, UnionBank</div>
      </div>
    </div>
    <button class="btn-back mt-3" onclick="goStep(1)"><i class="bi bi-arrow-left"></i> Back</button>
  </div>
</div>

<div id="step-3" class="pay-card" style="display:none;">
  <div class="pay-card-header"><i class="bi bi-upload"></i> Step 3 — Payment Instructions & Proof</div>
  <div class="pay-card-body">
    <div id="payment-instructions"></div>
    <div class="upload-area mt-4">
      <p class="small text-muted mb-2"><strong>Upload Screenshot / Proof of Payment</strong></p>
      <label for="proofFile" class="upload-label" id="upload-label">
        <i class="bi bi-cloud-upload" style="font-size:28px;color:var(--primary);"></i>
        <div style="margin-top:8px;">Click to upload or drag & drop</div>
        <div style="font-size:11px;color:var(--dim);margin-top:4px;">JPG, PNG, WEBP — max 5MB</div>
      </label>
      <input type="file" id="proofFile" accept="image/*" style="display:none;" onchange="previewProof(this)">
      <div id="proof-preview" style="display:none;margin-top:12px;text-align:center;">
        <img id="proof-img" src="" style="max-width:100%;max-height:200px;border-radius:8px;border:1px solid var(--border2);">
        <div style="margin-top:6px;">
          <button class="btn-back" onclick="clearProof()"><i class="bi bi-x"></i> Remove</button>
        </div>
      </div>
    </div>

    <div class="mt-4">
      <label class="form-label small">Reference / Transaction Number <span style="color:var(--danger)">*</span></label>
      <input type="text" id="refNumber" class="form-control pay-input" placeholder="e.g. 09171234567 / TXN123456789">
      <div style="font-size:11px;color:var(--dim);margin-top:4px;">Enter the GCash/bank transaction reference number from your receipt.</div>
    </div>

    <div style="display:flex;gap:10px;margin-top:20px;">
      <button class="btn-back" onclick="goStep(2)"><i class="bi bi-arrow-left"></i> Back</button>
      <button class="btn-pay-next" onclick="goStep(4)"><i class="bi bi-arrow-right"></i> Review Payment</button>
    </div>
  </div>
</div>

<div id="step-4" class="pay-card" style="display:none;">
  <div class="pay-card-header"><i class="bi bi-check2-circle"></i> Step 4 — Review & Submit</div>
  <div class="pay-card-body">
    <div id="review-summary"></div>
    <div class="info-box mt-3" style="background:rgba(185,119,14,.07);border-color:rgba(185,119,14,.25);">
      <i class="bi bi-info-circle" style="color:var(--warning);"></i>
      <span> Your payment will be verified by the billing office within <strong>1–2 business days</strong>. You will see it reflected in your payment history once confirmed.</span>
    </div>
    <div style="display:flex;gap:10px;margin-top:20px;">
      <button class="btn-back" onclick="goStep(3)"><i class="bi bi-arrow-left"></i> Back</button>
      <button class="btn-submit-pay" id="submitBtn" onclick="submitPayment()">
        <i class="bi bi-send-fill"></i> Submit Payment
      </button>
    </div>
  </div>
</div>

<?php endif; ?>
<?php endif; ?>

<style>
.pay-steps { display:flex; align-items:center; gap:0; flex-wrap:wrap; gap:4px; }
.pay-step { display:flex; align-items:center; gap:6px; font-size:12px; color:var(--dim); font-weight:600; padding:6px 12px; border-radius:20px; transition:all .2s; }
.pay-step.active { color:var(--primary); background:rgba(22,119,210,.1); }
.pay-step.done { color:var(--success); background:rgba(22,141,112,.1); }
.step-num { width:20px; height:20px; border-radius:50%; background:var(--border2); display:flex; align-items:center; justify-content:center; font-size:10px; font-weight:800; }
.pay-step.active .step-num { background:var(--primary); color:#fff; }
.pay-step.done .step-num { background:var(--success); color:#fff; }
.step-line { flex:1; height:2px; background:var(--border); min-width:20px; max-width:40px; }

.pay-card { background:var(--bg2); border:1px solid var(--border); border-radius:12px; margin-bottom:20px; overflow:hidden; }
.pay-card-header { padding:14px 20px; border-bottom:1px solid var(--border); font-size:14px; font-weight:700; color:var(--primary); display:flex; align-items:center; gap:8px; }
.pay-card-body { padding:20px; }

.bill-list { display:flex; flex-direction:column; gap:10px; }
.bill-option { display:flex; justify-content:space-between; align-items:center; padding:14px 18px; border:1px solid var(--border2); border-radius:10px; cursor:pointer; transition:all .18s; background:var(--bg3); }
.bill-option:hover { border-color:var(--primary); background:rgba(22,119,210,.06); }
.bill-option.selected { border-color:var(--primary); background:rgba(22,119,210,.1); box-shadow:0 0 0 2px rgba(22,119,210,.2); }
.bill-opt-no { font-size:14px; font-weight:800; color:var(--text); }
.bill-opt-month { font-size:12px; color:var(--dim); margin-top:2px; }
.bill-opt-amt { font-size:18px; font-weight:800; color:var(--warning); text-align:right; }

.method-grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.method-card { padding:20px; border:2px solid var(--border2); border-radius:12px; cursor:pointer; text-align:center; transition:all .18s; background:var(--bg3); }
.method-card:hover { border-color:var(--primary); transform:translateY(-2px); }
.method-card.selected { border-color:var(--primary); background:rgba(22,119,210,.08); box-shadow:0 0 0 2px rgba(22,119,210,.2); }
.method-icon { width:52px; height:52px; border-radius:14px; margin:0 auto 10px; display:flex; align-items:center; justify-content:center; font-size:24px; color:#fff; }
.method-name { font-size:15px; font-weight:800; color:var(--text); }
.method-sub { font-size:11px; color:var(--dim); margin-top:3px; }

.instruction-box { background:var(--bg3); border:1px solid var(--border2); border-radius:10px; padding:16px; }
.instr-title { font-size:13px; font-weight:700; color:var(--text); margin-bottom:10px; display:flex; align-items:center; gap:6px; }
.instr-detail { font-size:14px; font-weight:800; color:var(--primary); background:rgba(22,119,210,.1); padding:6px 12px; border-radius:6px; display:inline-block; margin:4px 0; letter-spacing:.5px; }
.instr-amount { font-size:22px; font-weight:900; color:var(--warning); }

.upload-label { display:flex; flex-direction:column; align-items:center; justify-content:center; border:2px dashed var(--border2); border-radius:10px; padding:28px; cursor:pointer; transition:all .18s; color:var(--muted); font-size:13px; }
.upload-label:hover { border-color:var(--primary); background:rgba(22,119,210,.04); }

.pay-input { background:var(--bg3) !important; border:1px solid var(--border2) !important; color:var(--text) !important; border-radius:8px; padding:10px 14px; font-size:13px; width:100%; }
.pay-input:focus { border-color:var(--primary) !important; outline:none; box-shadow:0 0 0 3px rgba(22,119,210,.15) !important; }

.review-row { display:flex; justify-content:space-between; padding:10px 0; border-bottom:1px solid var(--border); font-size:13px; }
.review-row:last-child { border:none; }
.review-lbl { color:var(--dim); }
.review-val { font-weight:700; color:var(--text); }

.selected-bill-summary { background:rgba(22,119,210,.06); border:1px solid rgba(22,119,210,.2); border-radius:10px; padding:14px 18px; display:flex; justify-content:space-between; align-items:center; }

.btn-back { background:transparent; border:1px solid var(--border2); color:var(--muted); padding:9px 18px; border-radius:8px; font-size:13px; cursor:pointer; transition:all .18s; display:inline-flex; align-items:center; gap:6px; }
.btn-back:hover { border-color:var(--muted); color:var(--text); }
.btn-pay-next { background:linear-gradient(135deg,var(--primary),var(--primary2)); color:#fff; border:none; padding:10px 22px; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:6px; transition:opacity .18s; }
.btn-pay-next:hover { opacity:.85; }
.btn-submit-pay { background:linear-gradient(135deg,var(--success),#0f7a60); color:#fff; border:none; padding:11px 28px; border-radius:8px; font-size:14px; font-weight:800; cursor:pointer; display:inline-flex; align-items:center; gap:8px; transition:opacity .18s; }
.btn-submit-pay:hover { opacity:.85; }
.btn-submit-pay:disabled { opacity:.5; cursor:not-allowed; }

.info-box { background:rgba(22,119,210,.07); border:1px solid rgba(22,119,210,.2); border-radius:8px; padding:12px 16px; font-size:13px; color:var(--muted); display:flex; align-items:flex-start; gap:8px; }
</style>

<script>
var selectedBill   = null;
var selectedMethod = null;
var proofBase64    = null;
var proofMime      = null;

function goStep(n) {
    if (n === 4) {
        var ref = document.getElementById('refNumber').value.trim();
        if (!ref) { Swal.fire({ icon:'warning', title:'Missing Info', text:'Please enter your transaction/reference number.', background:'#ffffff', color:'#10283f' }); return; }
        if (!proofBase64) { Swal.fire({ icon:'warning', title:'Missing Proof', text:'Please upload a screenshot of your payment receipt.', background:'#ffffff', color:'#10283f' }); return; }
        buildReview();
    }
    [1,2,3,4].forEach(function(i) {
        var el = document.getElementById('step-' + i);
        if (el) el.style.display = (i === n) ? '' : 'none';
        var ind = document.getElementById('step-ind-' + i);
        if (ind) {
            ind.classList.remove('active','done');
            if (i === n) ind.classList.add('active');
            else if (i < n) ind.classList.add('done');
        }
    });
    window.scrollTo({top:0,behavior:'smooth'});
}

function selectBill(bill) {
    selectedBill = bill;
    document.querySelectorAll('.bill-option').forEach(function(el) { el.classList.remove('selected'); });
    document.getElementById('bill-opt-' + bill.id).classList.add('selected');
    setTimeout(function() { goStep(2); buildStep2Summary(); }, 180);
}

function buildStep2Summary() {
    if (!selectedBill) return;
    document.getElementById('step2-bill-summary').innerHTML =
        '<div class="selected-bill-summary">' +
        '<div><div style="font-size:11px;color:var(--dim);margin-bottom:2px;">Selected Bill</div>' +
        '<div style="font-size:15px;font-weight:800;color:var(--text);">' + esc(selectedBill.bill_no) + ' — ' + esc(selectedBill.billing_month) + '</div></div>' +
        '<div style="text-align:right;"><div style="font-size:11px;color:var(--dim);">Amount Due</div>' +
        '<div style="font-size:22px;font-weight:900;color:var(--warning);">₱' + parseFloat(selectedBill.total_amount).toFixed(2) + '</div></div>' +
        '</div>';
}

function selectMethod(method) {
    selectedMethod = method;
    document.querySelectorAll('.method-card').forEach(function(el) { el.classList.remove('selected'); });
    document.getElementById('method-' + (method === 'GCash' ? 'gcash' : 'bank')).classList.add('selected');
    setTimeout(function() { goStep(3); buildInstructions(); }, 180);
}

function buildInstructions() {
    var amt = '₱' + parseFloat(selectedBill.total_amount).toFixed(2);
    var html = '';
    if (selectedMethod === 'GCash') {
        html = '<div class="instruction-box">' +
            '<div class="instr-title"><i class="bi bi-phone-fill" style="color:#1677d2;"></i> GCash Payment Instructions</div>' +
            '<ol style="color:var(--muted);font-size:13px;line-height:2;margin:0;padding-left:18px;">' +
            '<li>Open your <strong style="color:var(--text);">GCash app</strong></li>' +
            '<li>Tap <strong style="color:var(--text);">Send Money</strong></li>' +
            '<li>Enter the billing office GCash number:<br><span class="instr-detail">📱 0917-123-4567</span></li>' +
            '<li>Enter the exact amount: <span class="instr-amount">' + amt + '</span></li>' +
            '<li>In the note/message field, type your bill number: <span class="instr-detail">' + selectedBill.bill_no + '</span></li>' +
            '<li>Send and <strong style="color:var(--text);">screenshot your receipt</strong></li>' +
            '</ol></div>';
    } else {
        html = '<div class="instruction-box">' +
            '<div class="instr-title"><i class="bi bi-bank" style="color:var(--success);"></i> Bank Transfer Instructions</div>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px;">' +
            '<div style="background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:12px;">' +
            '<div style="font-size:11px;color:var(--dim);">BDO Account</div>' +
            '<div class="instr-detail">001-234-5678</div>' +
            '<div style="font-size:11px;color:var(--dim);margin-top:4px;">E-BillCalc Utilities</div></div>' +
            '<div style="background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:12px;">' +
            '<div style="font-size:11px;color:var(--dim);">BPI Account</div>' +
            '<div class="instr-detail">1234-5678-90</div>' +
            '<div style="font-size:11px;color:var(--dim);margin-top:4px;">E-BillCalc Utilities</div></div>' +
            '</div>' +
            '<ol style="color:var(--muted);font-size:13px;line-height:2;margin:0;padding-left:18px;">' +
            '<li>Log in to your online banking app</li>' +
            '<li>Transfer exactly: <span class="instr-amount">' + amt + '</span></li>' +
            '<li>In the remarks/notes field, enter: <span class="instr-detail">' + selectedBill.bill_no + '</span></li>' +
            '<li>Save and <strong style="color:var(--text);">screenshot the confirmation</strong></li>' +
            '</ol></div>';
    }
    document.getElementById('payment-instructions').innerHTML = html;
}

function previewProof(input) {
    var file = input.files[0];
    if (!file) return;
    if (file.type.indexOf('image/') !== 0) {
        Swal.fire({ icon:'error', title:'Not an image', text:'Please upload a JPG, PNG or WEBP screenshot.', background:'#ffffff', color:'#10283f' });
        input.value = ''; return;
    }
    if (file.size > 5 * 1024 * 1024) {
        Swal.fire({ icon:'error', title:'File Too Large', text:'Please upload an image under 5MB.', background:'#ffffff', color:'#10283f' });
        input.value = ''; return;
    }
    var reader = new FileReader();
    reader.onload = function(e) {
        var img = new Image();
        img.onload = function () {
            // Shrink + re-encode as JPEG. A phone screenshot can be several MB as base64, which
            // often exceeds MySQL's max_allowed_packet / PHP's post_max_size and makes the submit fail.
            var MAX = 1280;
            var scale  = Math.min(1, MAX / Math.max(img.width, img.height));
            var canvas = document.createElement('canvas');
            canvas.width  = Math.max(1, Math.round(img.width * scale));
            canvas.height = Math.max(1, Math.round(img.height * scale));
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            var dataUrl = canvas.toDataURL('image/jpeg', 0.82);
            proofBase64 = dataUrl.split(',')[1];
            proofMime   = 'image/jpeg';
            document.getElementById('proof-img').src = dataUrl;
            document.getElementById('proof-preview').style.display = '';
            document.getElementById('upload-label').style.display = 'none';
        };
        img.onerror = function () {
            Swal.fire({ icon:'error', title:'Unreadable image', text:'That file could not be read as an image.', background:'#ffffff', color:'#10283f' });
            input.value = '';
        };
        img.src = e.target.result;
    };
    reader.readAsDataURL(file);
}

function clearProof() {
    proofBase64 = null; proofMime = null;
    document.getElementById('proofFile').value = '';
    document.getElementById('proof-preview').style.display = 'none';
    document.getElementById('upload-label').style.display = '';
}

function buildReview() {
    var ref = document.getElementById('refNumber').value.trim();
    document.getElementById('review-summary').innerHTML =
        '<div style="margin-bottom:16px;">' +
        '<div class="review-row"><span class="review-lbl">Bill Number</span><span class="review-val">' + esc(selectedBill.bill_no) + '</span></div>' +
        '<div class="review-row"><span class="review-lbl">Billing Month</span><span class="review-val">' + esc(selectedBill.billing_month) + '</span></div>' +
        '<div class="review-row"><span class="review-lbl">Amount to Pay</span><span class="review-val" style="color:var(--warning);font-size:18px;">₱' + parseFloat(selectedBill.total_amount).toFixed(2) + '</span></div>' +
        '<div class="review-row"><span class="review-lbl">Payment Method</span><span class="review-val">' + selectedMethod + '</span></div>' +
        '<div class="review-row"><span class="review-lbl">Reference Number</span><span class="review-val" style="color:var(--primary);">' + esc(ref) + '</span></div>' +
        '<div class="review-row"><span class="review-lbl">Proof Uploaded</span><span class="review-val" style="color:var(--success);"><i class="bi bi-check-circle-fill"></i> Yes</span></div>' +
        '</div>';
}

function submitPayment() {
    var ref = document.getElementById('refNumber').value.trim();
    var btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Submitting...';

    var fd = new FormData();
    fd.append('action', 'submit_online');
    fd.append('bill_id', selectedBill.id);
    fd.append('customer_id', selectedBill.customer_id);
    fd.append('amount_paid', selectedBill.total_amount);
    fd.append('payment_method', selectedMethod);
    fd.append('reference_no', ref);
    fd.append('proof_base64', proofBase64);
    fd.append('proof_mime', proofMime);

    fetch('../ajax/payments.php?portal=user', { method:'POST', body:fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (res.status === 'success') {
                Swal.fire({
                    icon: 'success',
                    title: 'Payment Submitted! 🎉',
                    html: '<p style="color:#70839a;font-size:14px;">Your payment has been submitted for verification.<br><br>' +
                          '<strong style="color:#10283f;">OR No: ' + (res.or_no || '') + '</strong><br>' +
                          'The billing office will verify within 1–2 business days.</p>',
                    background: '#ffffff', color: '#10283f', confirmButtonColor: '#1677d2',
                    confirmButtonText: 'View My Payments'
                }).then(function() { window.location.href = 'payments.php'; });
            } else {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-send-fill"></i> Submit Payment';
                Swal.fire({ icon:'error', title:'Error', text: res.message || 'Something went wrong.', background:'#ffffff', color:'#10283f' });
            }
        })
        .catch(function() {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-send-fill"></i> Submit Payment';
            Swal.fire({ icon:'error', title:'Network Error', text:'Could not connect. Please try again.', background:'#ffffff', color:'#10283f' });
        });
}
</script>

<?php include_page_bottom(); ?>
