<?php
require_once __DIR__ . '/includes/session.php';
header('Cache-Control: no-store');
$error = '';

// A shared login page: credentials determine which role-specific session to open.
// Never start or clear the other role's session, even on a failed login.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    include __DIR__ . '/config/db.php';
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $stmt = $conn->prepare("SELECT id, username, full_name, password, role, status FROM users WHERE username = ?");
    if (!$stmt) {
        error_log('Login query preparation failed: ' . $conn->error);
        $error = 'Login is temporarily unavailable. Please contact the administrator.';
    } else {
        $stmt->bind_param('s', $username);
        if (!$stmt->execute() || !($result = $stmt->get_result())) {
            $error = 'Login is temporarily unavailable. Please try again.';
        } else {
            $user = $result->fetch_assoc();
            if (!$user || !password_verify($password, $user['password'])) {
                $error = 'Invalid username or password.';
            } elseif ($user['status'] !== 'active') {
                $error = 'This account is inactive. Please contact the administrator.';
            } elseif (!in_array($user['role'], ['admin', 'user'], true)) {
                $error = 'This account cannot sign in. Please contact the administrator.';
            } else {
                $portal = $user['role'];
                startPortalSession($portal);
                $_SESSION = [];
                if (!session_regenerate_id(true)) {
                    session_write_close();
                    $error = 'Login is temporarily unavailable. Please try again.';
                } else {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $portal;
                    session_write_close();
                    header('Location: ' . ($portal === 'admin' ? 'admin/dashboard.php' : 'user/dashboard.php'), true, 303);
                    exit();
                }
            }
        }
        $stmt->close();
    }
}
// Always show the login form on GET, even with an existing admin or customer session.
// This allows signing into the other role from a second browser tab.
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — E-BillCalc</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="login-wrap">
  <div style="width:100%;max-width:420px;padding:0 16px">

    <div class="text-center mb-4">
      <div class="login-logo"><i class="bi bi-lightning-charge-fill"></i></div>
      <h1 style="font-size:22px;font-weight:800;color:var(--text);margin:0">E-BillCalc System</h1>
      <p style="color:var(--muted);font-size:13px;margin:5px 0 0">Electricity Bill Management</p>
    </div>

    <div class="login-box">

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger py-2" style="font-size:13px"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form method="POST" action="login.php">
        <div class="mb-3">
          <label class="form-label">USERNAME</label>
          <input type="text" name="username" class="form-control" placeholder="Enter username" required autofocus>
        </div>
        <div class="mb-3">
          <label class="form-label">PASSWORD</label>
          <input type="password" name="password" class="form-control" placeholder="Enter password" required>
        </div>
        <button type="submit" name="login" class="btn btn-primary-glow w-100">
          Login to My Account
        </button>
      </form>

    </div>
  </div>
</div>

</body>
</html>
