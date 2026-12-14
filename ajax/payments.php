<?php
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . "/../includes/session.php";
startPortalSession(($_GET['portal'] ?? 'admin'));
include("../config/db.php");
include("../includes/auth.php");
require_once __DIR__ . "/../includes/email_queue.php";
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

$action  = $_GET['action'] ?? $_POST['action'] ?? '';
$isAdmin = $_SESSION['role'] === 'admin';

switch ($action) {

    case 'list':
        $search = '%' . ($_ = $_GET['search'] ?? '') . '%';
        $method = $_GET['method'] ?? '';

        if ($isAdmin) {
            if ($method !== '') {
                $stmt = $conn->prepare("SELECT p.*, b.bill_no, b.billing_month, c.full_name AS customer_name, u.full_name AS recorded_by FROM payments p JOIN bills b ON p.bill_id = b.id JOIN customers c ON p.customer_id = c.id LEFT JOIN users u ON p.created_by = u.id WHERE (p.or_no LIKE ? OR b.bill_no LIKE ? OR c.full_name LIKE ? OR p.payment_date LIKE ?) AND p.payment_method = ? ORDER BY p.created_at DESC");
                $stmt->bind_param("sssss", $search, $search, $search, $search, $method);
            } else {
                $stmt = $conn->prepare("SELECT p.*, b.bill_no, b.billing_month, c.full_name AS customer_name, u.full_name AS recorded_by FROM payments p JOIN bills b ON p.bill_id = b.id JOIN customers c ON p.customer_id = c.id LEFT JOIN users u ON p.created_by = u.id WHERE (p.or_no LIKE ? OR b.bill_no LIKE ? OR c.full_name LIKE ? OR p.payment_date LIKE ? OR p.payment_method LIKE ?) ORDER BY p.created_at DESC");
                $stmt->bind_param("sssss", $search, $search, $search, $search, $search);
            }
        } else {
            $uid = $_SESSION['user_id'];
            $stmt2 = $conn->prepare("SELECT id FROM customers WHERE user_id = ? LIMIT 1");
            $stmt2->bind_param("i", $uid);
            $stmt2->execute();
            $cust = $stmt2->get_result()->fetch_assoc();

            if (!$cust) { echo json_encode([]); break; }

            $cid  = $cust['id'];
            $stmt = $conn->prepare("SELECT p.*, b.bill_no, b.billing_month, c.full_name AS customer_name, u.full_name AS recorded_by FROM payments p JOIN bills b ON p.bill_id = b.id JOIN customers c ON p.customer_id = c.id LEFT JOIN users u ON p.created_by = u.id WHERE p.customer_id = ? AND (p.or_no LIKE ? OR b.bill_no LIKE ? OR p.payment_date LIKE ? OR p.payment_method LIKE ?) ORDER BY p.created_at DESC");
            $stmt->bind_param("issss", $cid, $search, $search, $search, $search);
        }

        $stmt->execute();
        echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        break;

    case 'get_bill':
        if (!$isAdmin) { echo json_encode(['error' => 'Unauthorized']); break; }
        $bill_id = (int) ($_GET['bill_id'] ?? 0);
        $stmt = $conn->prepare("SELECT b.*, c.full_name AS customer_name, c.id AS customer_id FROM bills b JOIN customers c ON b.customer_id = c.id WHERE b.id = ? AND b.status IN ('unpaid', 'overdue') LIMIT 1");
        $stmt->bind_param("i", $bill_id);
        $stmt->execute();
        $bill = $stmt->get_result()->fetch_assoc();
        echo $bill ? json_encode($bill) : json_encode(['error' => 'Bill not found or already paid.']);
        break;

    case 'add':
        if (!$isAdmin) {
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); break;
        }

        $bill_id        = (int) ($_POST['bill_id'] ?? 0);
        $amount_paid    = (float) ($_POST['amount_paid'] ?? 0);
        $payment_date   = $_POST['payment_date'] ?? '';
        $payment_method = $_POST['payment_method'] ?? '';
        $created_by     = $_SESSION['user_id'];

        if (!in_array($payment_method, ['Cash', 'GCash', 'Bank Transfer'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid payment method.']); break;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment_date) || !strtotime($payment_date)) {
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid payment date.']); break;
        }

        // Use the bill from the database: it must still be payable, and it decides the customer
        $bst = $conn->prepare("SELECT customer_id, total_amount, status FROM bills WHERE id = ?");
        $bst->bind_param("i", $bill_id);
        $bst->execute();
        $billRow = $bst->get_result()->fetch_assoc();
        if (!$billRow) {
            echo json_encode(['status' => 'error', 'message' => 'Bill not found.']); break;
        }
        if (!in_array($billRow['status'], ['unpaid', 'overdue'], true)) {
            $why = $billRow['status'] === 'pending'
                ? 'This bill has an online payment waiting for approval. Review it under Online Submissions.'
                : 'This bill is already paid.';
            echo json_encode(['status' => 'error', 'message' => $why]); break;
        }
        if ($amount_paid + 0.001 < (float) $billRow['total_amount']) {
            echo json_encode(['status' => 'error', 'message' => 'Amount paid (₱' . number_format($amount_paid, 2) . ') is less than the amount due (₱' . number_format($billRow['total_amount'], 2) . ').']); break;
        }
        $customer_id = (int) $billRow['customer_id'];

        $lastResult = $conn->query("SELECT or_no FROM payments ORDER BY id DESC LIMIT 1");
        $lastRow    = $lastResult->fetch_assoc();
        $num        = $lastRow ? ((int) substr($lastRow['or_no'], 3) + 1) : 1;
        $or_no      = 'OR-' . str_pad($num, 3, '0', STR_PAD_LEFT);

        $conn->begin_transaction();
        $guard = $conn->query("SELECT customer_id,total_amount,status FROM bills WHERE id=$bill_id FOR UPDATE");
        $fresh = $guard ? $guard->fetch_assoc() : null;
        if (!$fresh || !in_array($fresh['status'],['unpaid','overdue'],true) || (int)$fresh['customer_id']!==$customer_id || (float)$fresh['total_amount']!==(float)$billRow['total_amount']) {
            $conn->rollback(); json_response(['status'=>'error','message'=>'Bill changed. Reload the bill before recording payment.']);
        }

        $stmt = $conn->prepare("INSERT INTO payments (bill_id, customer_id, or_no, amount_paid, payment_date, payment_method, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iisdssi", $bill_id, $customer_id, $or_no, $amount_paid, $payment_date, $payment_method, $created_by);

        if ($stmt->execute()) {
            $paymentId = (int)$conn->insert_id;
            $stmt2 = $conn->prepare("UPDATE bills SET status = 'paid' WHERE id = ?");
            $stmt2->bind_param("i", $bill_id);
            $stmt2->execute();
            $conn->commit();
            queueBillEmail($conn, $bill_id, 'payment_confirmed', $paymentId);
            echo json_encode(['status' => 'success', 'message' => "Payment recorded. OR: {$or_no}"]);
        } else {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error recording payment.']);
        }
        break;

    case 'delete':
        if (!$isAdmin) {
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); break;
        }

        $id = $_POST['id'];

        $stmt = $conn->prepare("SELECT bill_id FROM payments WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $pay = $stmt->get_result()->fetch_assoc();

        $conn->begin_transaction();

        $stmt2 = $conn->prepare("DELETE FROM payments WHERE id = ?");
        $stmt2->bind_param("i", $id);

        if ($stmt2->execute()) {
            if ($pay) {
                $stmt3 = $conn->prepare("UPDATE bills SET status = 'unpaid' WHERE id = ?");
                $stmt3->bind_param("i", $pay['bill_id']);
                $stmt3->execute();
            }
            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Payment voided. Bill reverted to unpaid.']);
        } else {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error voiding payment.']);
        }
        break;

    case 'submit_online':
        $bill_id        = (int) ($_POST['bill_id'] ?? 0);
        $customer_id    = (int) ($_POST['customer_id'] ?? 0);
        $payment_method = $_POST['payment_method'] ?? '';
        $reference_no   = trim($_POST['reference_no'] ?? '');
        $proof_base64   = $_POST['proof_base64'] ?? '';
        $proof_mime     = $_POST['proof_mime'] ?? 'image/jpeg';

        if (!in_array($payment_method, ['GCash', 'Bank Transfer'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Please choose GCash or Bank Transfer.']); break;
        }
        if ($reference_no === '' || strlen($reference_no) > 100) {
            echo json_encode(['status' => 'error', 'message' => 'A reference number (max 100 characters) is required.']); break;
        }
        if ($proof_base64 !== '') {
            // only accept real images; the data is later rendered in an <img> on the admin side
            if (!in_array($proof_mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)
                || !preg_match('/^[A-Za-z0-9+\/=\s]+$/', $proof_base64)) {
                echo json_encode(['status' => 'error', 'message' => 'Proof must be a JPG, PNG, WEBP or GIF image.']); break;
            }
            if (strlen($proof_base64) > 7 * 1024 * 1024) {
                echo json_encode(['status' => 'error', 'message' => 'Proof image is too large.']); break;
            }
        }

        $uid = $_SESSION['user_id'];
        $chk = $conn->prepare("SELECT c.id FROM customers c WHERE c.id = ? AND c.user_id = ?");
        $chk->bind_param("ii", $customer_id, $uid);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) {
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized.']); break;
        }

        // The bill must be this customer's and still payable; the amount always comes from the bill itself
        $bchk = $conn->prepare("SELECT id, total_amount FROM bills WHERE id = ? AND customer_id = ? AND status IN ('unpaid','overdue') LIMIT 1");
        $bchk->bind_param("ii", $bill_id, $customer_id);
        $bchk->execute();
        $billRow = $bchk->get_result()->fetch_assoc();
        if (!$billRow) {
            echo json_encode(['status' => 'error', 'message' => 'Bill is already paid, awaiting approval, or not found.']); break;
        }
        $amount_paid = (float) $billRow['total_amount'];

        $dup = $conn->prepare("SELECT id FROM online_payment_submissions WHERE bill_id = ? AND status = 'pending' LIMIT 1");
        $dup->bind_param("i", $bill_id);
        $dup->execute();
        if ($dup->get_result()->fetch_assoc()) {
            echo json_encode(['status' => 'error', 'message' => 'You already have a pending submission for this bill. Please wait for admin verification.']); break;
        }

        $proof_data = $proof_base64 ? 'data:' . $proof_mime . ';base64,' . $proof_base64 : null;

        $conn->begin_transaction();
        $guard = $conn->query("SELECT customer_id,total_amount,status FROM bills WHERE id=$bill_id FOR UPDATE");
        $fresh = $guard ? $guard->fetch_assoc() : null;
        if (!$fresh || !in_array($fresh['status'],['unpaid','overdue'],true) || (int)$fresh['customer_id']!==$customer_id || (float)$fresh['total_amount']!==$amount_paid) {
            $conn->rollback(); json_response(['status'=>'error','message'=>'Bill changed. Reload your bill before submitting payment.']);
        }

        $stmt = $conn->prepare("INSERT INTO online_payment_submissions (bill_id, customer_id, amount_paid, payment_method, reference_no, proof_image) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iidsss", $bill_id, $customer_id, $amount_paid, $payment_method, $reference_no, $proof_data);
        $ok = $stmt->execute();
        $sub_id = $conn->insert_id;

        if ($ok) {
            // Mark the bill as 'pending' so it no longer appears in the user's Pay Bill page
            $upd = $conn->prepare("UPDATE bills SET status = 'pending' WHERE id = ? AND status IN ('unpaid','overdue')");
            $upd->bind_param("i", $bill_id);
            $ok = $upd->execute() && $upd->affected_rows === 1;
        }

        if ($ok) {
            $conn->commit();
            $or_no = 'ONL-' . str_pad($sub_id, 4, '0', STR_PAD_LEFT);
            echo json_encode(['status' => 'success', 'message' => 'Payment submitted for verification.', 'or_no' => $or_no]);
        } else {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Failed to submit payment. If your proof image is large, try a smaller screenshot.']);
        }
        break;

    case 'list_submissions':
        if (!$isAdmin) { echo json_encode(['status'=>'error','message'=>'Unauthorized']); break; }

        $status = $_GET['status'] ?? '';
        if ($status !== '') {
            $stmt = $conn->prepare("SELECT ops.*, c.full_name AS customer_name, b.bill_no, b.billing_month FROM online_payment_submissions ops JOIN customers c ON ops.customer_id = c.id JOIN bills b ON ops.bill_id = b.id WHERE ops.status = ? ORDER BY ops.submitted_at DESC");
            $stmt->bind_param("s", $status);
        } else {
            $stmt = $conn->prepare("SELECT ops.*, c.full_name AS customer_name, b.bill_no, b.billing_month FROM online_payment_submissions ops JOIN customers c ON ops.customer_id = c.id JOIN bills b ON ops.bill_id = b.id ORDER BY ops.submitted_at DESC");
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        foreach ($rows as &$row) { $row['proof'] = !empty($row['proof_image']); unset($row['proof_image']); }
        echo json_encode($rows);
        break;

    case 'get_proof':
        if (!$isAdmin) { echo json_encode(['status'=>'error']); break; }
        $id = (int)($_GET['id'] ?? 0);
        $stmt = $conn->prepare("SELECT proof_image FROM online_payment_submissions WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        echo json_encode(['proof' => $row['proof_image'] ?? null]);
        break;

    case 'approve_submission':
        if (!$isAdmin) { echo json_encode(['status'=>'error','message'=>'Unauthorized']); break; }

        $id         = (int)$_POST['id'];
        $reviewed_by = $_SESSION['user_id'];

        $stmt = $conn->prepare("SELECT * FROM online_payment_submissions WHERE id = ? AND status = 'pending' LIMIT 1");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $sub = $stmt->get_result()->fetch_assoc();

        if (!$sub) { echo json_encode(['status'=>'error','message'=>'Submission not found or already processed.']); break; }

        $bchk = $conn->prepare("SELECT status FROM bills WHERE id = ?");
        $bchk->bind_param("i", $sub['bill_id']);
        $bchk->execute();
        $bstat = $bchk->get_result()->fetch_assoc()['status'] ?? '';
        if ($bstat === 'paid') {
            echo json_encode(['status'=>'error','message'=>'This bill was already paid. Reject this submission instead.']); break;
        }

        $lastRes = $conn->query("SELECT or_no FROM payments ORDER BY id DESC LIMIT 1");
        $lastRow = $lastRes->fetch_assoc();
        $num     = $lastRow ? ((int) substr($lastRow['or_no'], 3) + 1) : 1;
        $or_no   = 'OR-' . str_pad($num, 3, '0', STR_PAD_LEFT);

        $conn->begin_transaction();

        $ins = $conn->prepare("INSERT INTO payments (bill_id, customer_id, or_no, amount_paid, payment_date, payment_method, created_by) VALUES (?, ?, ?, ?, CURDATE(), ?, ?)");
        $ins->bind_param("iisdsi", $sub['bill_id'], $sub['customer_id'], $or_no, $sub['amount_paid'], $sub['payment_method'], $reviewed_by);

        if ($ins->execute()) {
            $paymentId = (int)$conn->insert_id;
            $upd = $conn->prepare("UPDATE bills SET status='paid' WHERE id=?");
            $upd->bind_param("i", $sub['bill_id']);
            $upd->execute();

            $upd2 = $conn->prepare("UPDATE online_payment_submissions SET status='approved', reviewed_by=?, reviewed_at=NOW() WHERE id=?");
            $upd2->bind_param("ii", $reviewed_by, $id);
            $upd2->execute();

            $conn->commit();
            queueBillEmail($conn, (int)$sub['bill_id'], 'payment_confirmed', $paymentId);
            echo json_encode(['status'=>'success', 'message'=>"Payment approved and recorded. OR: {$or_no}"]);
        } else {
            $conn->rollback();
            echo json_encode(['status'=>'error', 'message'=>'Failed to record payment.']);
        }
        break;

    case 'reject_submission':
        if (!$isAdmin) { echo json_encode(['status'=>'error','message'=>'Unauthorized']); break; }

        $id          = (int)$_POST['id'];
        $admin_note  = trim($_POST['admin_note'] ?? '');
        $reviewed_by = $_SESSION['user_id'];

        // Fetch bill_id so we can revert the bill status
        $fetchSub = $conn->prepare("SELECT bill_id FROM online_payment_submissions WHERE id = ? AND status = 'pending' LIMIT 1");
        $fetchSub->bind_param("i", $id);
        $fetchSub->execute();
        $subRow = $fetchSub->get_result()->fetch_assoc();

        $stmt = $conn->prepare("UPDATE online_payment_submissions SET status='rejected', admin_note=?, reviewed_by=?, reviewed_at=NOW() WHERE id=? AND status='pending'");
        $stmt->bind_param("sii", $admin_note, $reviewed_by, $id);

        if ($stmt->execute() && $conn->affected_rows > 0) {
            // Revert bill status to 'unpaid' so user can resubmit
            if ($subRow) {
                $revert = $conn->prepare("UPDATE bills SET status = 'unpaid' WHERE id = ? AND status = 'pending'");
                $revert->bind_param("i", $subRow['bill_id']);
                if ($revert->execute()) {
                    queueBillEmail($conn, (int)$subRow['bill_id'], 'payment_rejected', $id);
                }
            }
            echo json_encode(['status'=>'success', 'message'=>'Submission rejected.']);
        } else {
            echo json_encode(['status'=>'error', 'message'=>'Could not reject submission.']);
        }
        break;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
}
?>
