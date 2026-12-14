<?php
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
header('Content-Type: application/json');
require_once __DIR__ . "/../includes/email_queue.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

function validatePasswordStrength($pw) {
    if (strlen($pw) < 8)
        return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Z]/', $pw))
        return 'Password must contain at least one uppercase letter (A-Z).';
    if (!preg_match('/[a-z]/', $pw))
        return 'Password must contain at least one lowercase letter (a-z).';
    if (!preg_match('/[0-9]/', $pw))
        return 'Password must contain at least one number (0-9).';
    if (!preg_match('/[!@#$%^&*()\-_=+\[\]{};\':"\\|,.<>\/?`~]/', $pw))
        return 'Password must contain at least one special character (!@#$...).';
    return null;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    case 'list':
        $search = '%' . ($_ = $_GET['search'] ?? '') . '%';
        $role   = $_GET['role'] ?? '';
        $status = $_GET['status'] ?? '';

        if ($role !== '' && $status !== '') {
            $stmt = $conn->prepare("SELECT id, username, full_name, email, contact, role, status, DATE(created_at) AS created_at FROM users WHERE (full_name LIKE ? OR username LIKE ? OR email LIKE ? OR status LIKE ? OR DATE(created_at) LIKE ?) AND role = ? AND status = ? ORDER BY id ASC");
            $stmt->bind_param("sssssss", $search, $search, $search, $search, $search, $role, $status);
        } elseif ($role !== '') {
            $stmt = $conn->prepare("SELECT id, username, full_name, email, contact, role, status, DATE(created_at) AS created_at FROM users WHERE (full_name LIKE ? OR username LIKE ? OR email LIKE ? OR status LIKE ? OR DATE(created_at) LIKE ?) AND role = ? ORDER BY id ASC");
            $stmt->bind_param("ssssss", $search, $search, $search, $search, $search, $role);
        } elseif ($status !== '') {
            $stmt = $conn->prepare("SELECT id, username, full_name, email, contact, role, status, DATE(created_at) AS created_at FROM users WHERE (full_name LIKE ? OR username LIKE ? OR email LIKE ? OR status LIKE ? OR DATE(created_at) LIKE ?) AND status = ? ORDER BY id ASC");
            $stmt->bind_param("ssssss", $search, $search, $search, $search, $search, $status);
        } else {
            $stmt = $conn->prepare("SELECT id, username, full_name, email, contact, role, status, DATE(created_at) AS created_at FROM users WHERE (full_name LIKE ? OR username LIKE ? OR email LIKE ? OR status LIKE ? OR DATE(created_at) LIKE ?) ORDER BY id ASC");
            $stmt->bind_param("sssss", $search, $search, $search, $search, $search);
        }

        $stmt->execute();
        echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        break;

    case 'get':
        $id = $_GET['id'];
        $stmt = $conn->prepare("SELECT id, username, full_name, email, contact, role, status FROM users WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        echo json_encode($stmt->get_result()->fetch_assoc());
        break;

    case 'available_customers':
        $result = $conn->query("SELECT id, full_name, account_no, meter_no, address, email, contact, status FROM customers WHERE user_id IS NULL AND address IN ('Purok 1, Libertad, Hilongos, Leyte','Purok 2, Libertad, Hilongos, Leyte','Purok 3, Libertad, Hilongos, Leyte','Purok 4, Libertad, Hilongos, Leyte','Purok 5, Libertad, Hilongos, Leyte') ORDER BY full_name, account_no");
        if (!$result) json_response(['status'=>'error','message'=>'Run the customer import migration first.']);
        json_response($result->fetch_all(MYSQLI_ASSOC));
        break;

    case 'add':
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        $role = $_POST['role'] ?? 'user';
        $status = $_POST['status'] ?? 'active';
        $customerId = (int)($_POST['customer_id'] ?? 0);
        if (!in_array($role,['admin','user'],true) || !in_array($status,['active','inactive'],true)) json_response(['status'=>'error','message'=>'Invalid role or status.']);
        if ($username === '' || strlen($username)>50) json_response(['status'=>'error','message'=>'Username required (max 50 characters).']);
        if ($err=validatePasswordStrength($password)) json_response(['status'=>'error','message'=>$err]);
        $conn->begin_transaction();
        try {
            if ($role === 'user') {
                if (!$customerId) throw new RuntimeException('Select a customer first.');
                $st=$conn->prepare("SELECT * FROM customers WHERE id=? FOR UPDATE");
                if (!$st) throw new RuntimeException('Could not load customer.');
                $st->bind_param('i',$customerId); $st->execute(); $customer=$st->get_result()->fetch_assoc();
                if (!$customer || $customer['user_id'] !== null) throw new RuntimeException('Customer is unavailable or already linked. Refresh and select another.');
                if (!preg_match('/^Purok [1-5], Libertad, Hilongos, Leyte$/D',$customer['address'] ?? '')) throw new RuntimeException('Correct customer service area first.');
                // Never trust submitted profile fields for a new customer account.
                $full_name=$customer['full_name']; $email=$customer['email'] ?? ''; $contact=$customer['contact'] ?? ''; $status=$customer['status'];
            }
            if (!$full_name || strlen($full_name)>100) throw new RuntimeException('Full name required (max 100 bytes).');
            if ($email !== '' && (strlen($email)>100 || !filter_var($email,FILTER_VALIDATE_EMAIL))) throw new RuntimeException('Invalid email.');
            if ($contact !== '' && !preg_match('/^09\d{9}$/',$contact)) throw new RuntimeException('Invalid contact number.');
            $hash=password_hash($password,PASSWORD_DEFAULT);
            $st=$conn->prepare("INSERT INTO users (username,password,full_name,email,contact,role,status) VALUES (?,?,?,?,?,?,?)");
            $st->bind_param('sssssss',$username,$hash,$full_name,$email,$contact,$role,$status);
            if (!$st->execute()) throw new RuntimeException($st->errno===1062?'Username already exists. Choose another.':'Could not create user.');
            if ($role === 'user') {
                $uid=$conn->insert_id;
                $link=$conn->prepare("UPDATE customers SET user_id=? WHERE id=? AND user_id IS NULL");
                $link->bind_param('ii',$uid,$customerId);
                if (!$link->execute() || $link->affected_rows!==1) throw new RuntimeException('Could not link customer account.');
            }
            if (!$conn->commit()) throw new RuntimeException('Could not save account.');
            $warning='';
            if ($role==='user') {
                $pending=$conn->query("SELECT id FROM bills WHERE customer_id=$customerId AND bill_source='csv' AND status IN ('unpaid','overdue')");
                if ($pending) { while ($bill=$pending->fetch_assoc()) if (!queueBillEmail($conn,(int)$bill['id'],'new_bill')) $warning=' Check email queue setup.'; }
            }
            json_response(['status'=>'success','message'=>($role==='user'?'User created and linked to customer successfully.':'Admin account created successfully.').$warning]);
        } catch (Throwable $e) { $conn->rollback(); json_response(['status'=>'error','message'=>$e->getMessage()]); }
        break;

    case 'edit':
        $id        = (int) ($_POST['id'] ?? 0);
        $username  = trim($_POST['username'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $contact   = trim($_POST['contact'] ?? '');
        $role      = $_POST['role'] ?? 'user';
        $status    = $_POST['status'] ?? 'active';

        if ($username === '' || $full_name === '') {
            echo json_encode(['status' => 'error', 'message' => 'Full name and username are required.']);
            break;
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']);
            break;
        }
        if (!in_array($role, ['admin', 'user'], true) || !in_array($status, ['active', 'inactive'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid role or status.']);
            break;
        }
        if ($contact && !preg_match('/^09\d{9}$/', $contact)) {
            echo json_encode(['status' => 'error', 'message' => "Contact number must start with '09' and be exactly 11 digits."]);
            break;
        }

        // Never let the system end up with no active admin (or let admins lock themselves out)
        $curStmt = $conn->prepare("SELECT role, status FROM users WHERE id = ?");
        $curStmt->bind_param("i", $id);
        $curStmt->execute();
        $cur = $curStmt->get_result()->fetch_assoc();
        if (!$cur) {
            echo json_encode(['status' => 'error', 'message' => 'User not found.']);
            break;
        }
        if ($cur['role'] !== $role) json_response(['status'=>'error','message'=>'Account roles cannot be changed. Create a separate account instead.']);
        if ($cur['role'] === 'admin' && ($role !== 'admin' || $status !== 'active')) {
            if ($id === (int) $_SESSION['user_id']) {
                echo json_encode(['status' => 'error', 'message' => 'You cannot remove your own admin access or deactivate your own account.']);
                break;
            }
            $activeAdmins = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role = 'admin' AND status = 'active'")->fetch_assoc()['c'];
            if ($activeAdmins <= 1) {
                echo json_encode(['status' => 'error', 'message' => 'There must be at least one active admin account.']);
                break;
            }
        }

        $conn->begin_transaction();
        $stmt = $conn->prepare("UPDATE users SET username = ?, full_name = ?, email = ?, contact = ?, role = ?, status = ? WHERE id = ?");
        $stmt->bind_param("ssssssi", $username, $full_name, $email, $contact, $role, $status, $id);
        $ok=$stmt->execute();
        if ($ok && $role === 'user') {
            $sync=$conn->prepare("UPDATE customers SET full_name=?,email=?,contact=? WHERE user_id=?");
            $sync->bind_param('sssi',$full_name,$email,$contact,$id); $ok=$sync->execute();
        }
        if ($ok && $conn->commit()) json_response(['status'=>'success','message'=>'User updated successfully.']);
        $conn->rollback(); json_response(['status'=>'error','message'=>'Could not update user. Check username and migration.']);
        break;

    case 'delete':
        $id = (int) $_POST['id'];

        if ($id === (int) $_SESSION['user_id']) {
            echo json_encode(['status' => 'error', 'message' => 'Cannot delete your own account.']);
            break;
        }

        $adminCount = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role = 'admin'")->fetch_assoc()['c'];
        $userRole   = $conn->query("SELECT role FROM users WHERE id = $id")->fetch_assoc();
        if ($userRole && $userRole['role'] === 'admin' && $adminCount <= 1) {
            echo json_encode(['status' => 'error', 'message' => 'Cannot delete the only admin account.']);
            break;
        }

        $unlinkStmt = $conn->prepare("UPDATE customers SET user_id = NULL WHERE user_id = ?");
        $unlinkStmt->bind_param("i", $id);
        $unlinkStmt->execute();

        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'User deleted successfully.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Could not delete user. Error: ' . $conn->error]);
        }
        break;

    case 'reset_password':
        $id         = (int) ($_POST['id'] ?? 0);
        $new_pw     = $_POST['new_password'] ?? '';

        $pw_err = validatePasswordStrength($new_pw);
        if ($pw_err) {
            echo json_encode(['status' => 'error', 'message' => $pw_err]);
            break;
        }

        $hashed_password = password_hash($new_pw, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hashed_password, $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Password has been reset successfully.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error resetting password.']);
        }
        break;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
}
?>
