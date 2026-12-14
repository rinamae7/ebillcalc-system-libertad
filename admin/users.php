<?php
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
include("../includes/page_top.php");

requireAdmin();

include_page_top('Users', 'Manage system users and roles', 'admin');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">User Management</h1>
    <p class="page-sub">Add, edit, delete users — assign Admin or User role</p>
  </div>
  <button class="btn btn-primary-glow" id="addUserBtn">
    Add User
  </button>
</div>

<div class="search-bar">
  <input type="text" id="userSearch" class="form-control" placeholder="Search by name, username, email, status, or date...">
  <select id="roleFilter" class="form-select filter-select">
    <option value="">All Roles</option>
    <option value="admin">Admin</option>
    <option value="user">User</option>
  </select>
  <select id="userStatusFilter" class="form-select filter-select">
    <option value="">All Status</option>
    <option value="active">Active</option>
    <option value="inactive">Inactive</option>
  </select>
</div>

<div class="table-wrap">
  <table class="table-dark-custom" id="userTable">
    <thead>
      <tr>
        <th>ID</th><th>Full Name</th><th>Username</th><th>Email</th>
        <th>Role</th><th>Status</th><th>Created</th><th>Actions</th>
      </tr>
    </thead>
    <tbody><tr><td colspan="8" class="text-center text-muted py-4">Loading...</td></tr></tbody>
  </table>
</div>

<div class="modal fade" id="userModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="userModalLabel">Add User</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="userForm">
          <input type="hidden" id="userId">
          <div class="row g-3">
            <div class="col-12" id="uCustomerRow">
              <label class="form-label">Select Customer *</label>
              <select id="uCustomerId" class="form-select"><option value="">Select an imported or registered customer</option></select>
              <small class="text-muted">Only customers without a linked account are shown.</small>
              <div id="uCustomerDetails" class="small mt-2 text-muted"></div>
            </div>
            <div class="col-12"><label class="form-label">Full Name *</label><input id="uFullName" class="form-control" required maxlength="100"></div>
            <div class="col-md-6">
              <label class="form-label">Username *</label>
              <input type="text" id="uUsername" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" id="uEmail" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Contact No.</label>
              <input type="text" id="uContact" class="form-control" maxlength="11" placeholder="09XXXXXXXXX">
          <div style="color:var(--muted); font-size:0.82rem; margin-top:4px; font-weight:500;">✔ Must start with '09' and be exactly 11 digits (e.g., 09123456789)</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Role</label>
              <select id="uRole" class="form-select">
                <option value="user">User (Customer)</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Status</label>
              <select id="uStatus" class="form-select">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div class="col-12" id="uPasswordRow">
              <label class="form-label">Password *</label>
              <input type="password" id="uPassword" class="form-control" placeholder="Min. 8 chars, upper, lower, number, special">
            </div>
            <div class="col-12" id="uConfirmPasswordRow">
              <label class="form-label">Confirm Password *</label>
              <input type="password" id="uConfirmPassword" class="form-control" placeholder="Re-enter password">
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success-glow" id="saveUserBtn">
          Save User
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPwModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="resetPwModalLabel">Reset Password</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="resetPwForm">
          <input type="hidden" id="resetUserId">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label">PASSWORD *</label>
              <input type="password" id="resetPassword" class="form-control" placeholder="Min. 8 chars, upper, lower, number, special">
            </div>
            <div class="col-12">
              <label class="form-label">CONFIRM PASSWORD *</label>
              <input type="password" id="resetConfirmPassword" class="form-control" placeholder="Re-enter password">
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success-glow" id="saveResetPwBtn">Reset Password</button>
      </div>
    </div>
  </div>
</div>

<?php include_page_bottom(); ?>
