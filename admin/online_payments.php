<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireAdmin();
include_page_top('Online Payments', 'Review and verify customer online payment submissions', 'admin');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Online Payment Submissions</h1>
    <p class="page-sub">Review, verify, and approve customer payment submissions</p>
  </div>
  <div style="display:flex;gap:10px;align-items:center;">
    <select id="statusFilter" class="form-select filter-select" onchange="loadSubmissions()">
      <option value="pending">Pending Verification</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
      <option value="">All</option>
    </select>
  </div>
</div>

<div id="submissions-container">
  <div style="text-align:center;padding:40px;color:var(--dim);">Loading submissions...</div>
</div>

<div class="modal fade" id="proofModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="background:var(--bg2);border:1px solid var(--border);">
      <div class="modal-header" style="border-color:var(--border);">
        <h5 class="modal-title" style="color:var(--text);">Payment Proof</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="text-align:center;">
        <img id="proofModalImg" src="" style="max-width:100%;border-radius:8px;">
      </div>
    </div>
  </div>
</div>

<style>
.sub-card { background:var(--bg2); border:1px solid var(--border); border-radius:12px; margin-bottom:14px; overflow:hidden; transition:border-color .18s; }
.sub-card:hover { border-color:var(--border2); }
.sub-card-top { padding:16px 20px; display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px; }
.sub-card-bottom { padding:12px 20px; border-top:1px solid var(--border); display:flex; gap:10px; flex-wrap:wrap; align-items:center; background:rgba(22,119,210,.05); }
.sub-info-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(130px,1fr)); gap:10px; flex:1; }
.sub-info-item { display:flex; flex-direction:column; }
.sub-info-lbl { font-size:10px; color:var(--dim); text-transform:uppercase; letter-spacing:.5px; margin-bottom:2px; }
.sub-info-val { font-size:13px; font-weight:700; color:var(--text); }
.sub-info-val.amt { color:var(--warning); font-size:16px; }
.sub-info-val.ref { color:var(--primary); font-family:monospace; }
.badge-pending { background:rgba(185,119,14,.15); color:var(--warning); border:1px solid rgba(185,119,14,.3); padding:3px 10px; border-radius:20px; font-size:11px; font-weight:700; }
.badge-approved { background:rgba(22,141,112,.15); color:var(--success); border:1px solid rgba(22,141,112,.3); padding:3px 10px; border-radius:20px; font-size:11px; font-weight:700; }
.badge-rejected { background:rgba(214,93,97,.15); color:var(--danger); border:1px solid rgba(214,93,97,.3); padding:3px 10px; border-radius:20px; font-size:11px; font-weight:700; }
.btn-approve { background:rgba(22,141,112,.15); color:var(--success); border:1px solid rgba(22,141,112,.3); padding:7px 16px; border-radius:7px; font-size:12px; font-weight:700; cursor:pointer; transition:all .18s; display:inline-flex; align-items:center; gap:5px; }
.btn-approve:hover { background:rgba(22,141,112,.25); }
.btn-reject { background:rgba(214,93,97,.1); color:var(--danger); border:1px solid rgba(214,93,97,.25); padding:7px 16px; border-radius:7px; font-size:12px; font-weight:700; cursor:pointer; transition:all .18s; display:inline-flex; align-items:center; gap:5px; }
.btn-reject:hover { background:rgba(214,93,97,.2); }
.btn-proof { background:rgba(22,119,210,.1); color:var(--primary); border:1px solid rgba(22,119,210,.25); padding:7px 16px; border-radius:7px; font-size:12px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:5px; }
.btn-proof:hover { background:rgba(22,119,210,.2); }
.empty-state { text-align:center; padding:60px 20px; color:var(--dim); }
.empty-state i { font-size:48px; opacity:.3; display:block; margin-bottom:12px; }
</style>

<script>
function loadSubmissions() {
    var status = document.getElementById('statusFilter').value;
    var container = document.getElementById('submissions-container');
    container.innerHTML = '<div style="text-align:center;padding:40px;color:var(--dim);"><i class="bi bi-arrow-repeat" style="animation:spin 1s linear infinite;display:inline-block;font-size:24px;"></i><div style="margin-top:8px;">Loading...</div></div>';

    fetch('../ajax/payments.php?action=list_submissions&status=' + encodeURIComponent(status))
        .then(function(r) { return r.json(); })
        .then(function(data) { renderSubmissions(data, container); })
        .catch(function() { container.innerHTML = '<div class="empty-state"><i class="bi bi-wifi-off"></i>Failed to load. Please refresh.</div>'; });
}

function renderSubmissions(data, container) {
    if (!data || data.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="bi bi-inbox"></i><div>No submissions found.</div></div>';
        return;
    }
    var html = '';
    data.forEach(function(s) {
        var badgeClass = 'badge-' + esc(s.status);
        var actionBtns = '';
        if (s.status === 'pending') {
            actionBtns =
                '<button class="btn-approve" onclick="approvePayment(' + parseInt(s.id, 10) + ', ' + jsArg(s.bill_no) + ')"><i class="bi bi-check-lg"></i> Approve & Record</button>' +
                '<button class="btn-reject" onclick="rejectPayment(' + parseInt(s.id, 10) + ')"><i class="bi bi-x-lg"></i> Reject</button>';
        }
        html += '<div class="sub-card">' +
            '<div class="sub-card-top">' +
            '<div class="sub-info-grid">' +
            '<div class="sub-info-item"><div class="sub-info-lbl">Customer</div><div class="sub-info-val">' + esc(s.customer_name || '—') + '</div></div>' +
            '<div class="sub-info-item"><div class="sub-info-lbl">Bill No.</div><div class="sub-info-val">' + esc(s.bill_no || '—') + '</div></div>' +
            '<div class="sub-info-item"><div class="sub-info-lbl">Billing Month</div><div class="sub-info-val">' + esc(s.billing_month || '—') + '</div></div>' +
            '<div class="sub-info-item"><div class="sub-info-lbl">Amount</div><div class="sub-info-val amt">₱' + num(s.amount_paid) + '</div></div>' +
            '<div class="sub-info-item"><div class="sub-info-lbl">Method</div><div class="sub-info-val">' + esc(s.payment_method) + '</div></div>' +
            '<div class="sub-info-item"><div class="sub-info-lbl">Reference No.</div><div class="sub-info-val ref">' + esc(s.reference_no || '—') + '</div></div>' +
            '<div class="sub-info-item"><div class="sub-info-lbl">Submitted</div><div class="sub-info-val" style="font-size:11px;color:var(--dim);">' + esc(s.submitted_at) + '</div></div>' +
            '</div>' +
            '<span class="' + badgeClass + '">' + esc(cap(s.status)) + '</span>' +
            '</div>' +
            '<div class="sub-card-bottom">' + actionBtns +
            (s.proof ? '<button class="btn-proof" onclick="viewProof(' + parseInt(s.id, 10) + ')"><i class="bi bi-image"></i> View Proof</button>' : '<span style="font-size:12px;color:var(--dim);">No proof uploaded</span>') +
            (s.admin_note ? '<span style="font-size:12px;color:var(--dim);margin-left:auto;"><i class="bi bi-chat-left-text"></i> ' + esc(s.admin_note) + '</span>' : '') +
            '</div></div>';
    });
    container.innerHTML = html;
}

function viewProof(id) {
    fetch('../ajax/payments.php?action=get_proof&id=' + id)
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (res.proof) {
                document.getElementById('proofModalImg').src = res.proof;
                new bootstrap.Modal(document.getElementById('proofModal')).show();
            }
        });
}

function approvePayment(id, billNo) {
    Swal.fire({
        title: 'Approve Payment?',
        html: '<p style="color:#70839a;font-size:14px;">This will record the payment and mark <strong style="color:#10283f;">' + esc(billNo) + '</strong> as <span style="color:#168d70;">PAID</span>.</p>',
        icon: 'question', background: '#ffffff', color: '#10283f',
        showCancelButton: true, confirmButtonColor: '#168d70', cancelButtonColor: '#70839a',
        confirmButtonText: 'Yes, Approve'
    }).then(function(result) {
        if (!result.isConfirmed) return;
        var fd = new FormData();
        fd.append('action', 'approve_submission'); fd.append('id', id);
        fetch('../ajax/payments.php', { method:'POST', body:fd })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res.status === 'success') {
                    Swal.fire({ icon:'success', title:'Approved!', text: res.message, background:'#ffffff', color:'#10283f', confirmButtonColor:'#168d70' })
                        .then(function() { loadSubmissions(); });
                } else {
                    Swal.fire({ icon:'error', title:'Error', text: res.message, background:'#ffffff', color:'#10283f' });
                }
            });
    });
}

function rejectPayment(id) {
    Swal.fire({
        title: 'Reject Submission',
        html: '<p style="color:#70839a;font-size:13px;">Optional: provide a reason for rejection</p>' +
              '<input id="reject-note" class="swal2-input" placeholder="e.g. Wrong reference number" style="background:#ffffff;border:1px solid #d1e4f0;color:#10283f;">',
        icon: 'warning', background: '#ffffff', color: '#10283f',
        showCancelButton: true, confirmButtonColor: '#d65d61', cancelButtonColor: '#70839a',
        confirmButtonText: 'Reject'
    }).then(function(result) {
        if (!result.isConfirmed) return;
        var note = document.getElementById('reject-note') ? document.getElementById('reject-note').value : '';
        var fd = new FormData();
        fd.append('action', 'reject_submission'); fd.append('id', id); fd.append('admin_note', note);
        fetch('../ajax/payments.php', { method:'POST', body:fd })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res.status === 'success') {
                    Swal.fire({ icon:'info', title:'Rejected', text:'Submission has been rejected.', background:'#ffffff', color:'#10283f' })
                        .then(function() { loadSubmissions(); });
                } else {
                    Swal.fire({ icon:'error', title:'Error', text: res.message || 'Could not reject.', background:'#ffffff', color:'#10283f' });
                }
            });
    });
}

document.addEventListener('DOMContentLoaded', function() {
    loadSubmissions();
});
</script>

<style>
@keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
</style>

<?php include_page_bottom(); ?>
