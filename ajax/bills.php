<?php
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . "/../includes/session.php";
startPortalSession(($_GET['portal'] ?? 'admin'));
include("../config/db.php");
include("../includes/auth.php");
require_once __DIR__ . "/../includes/email_queue.php";
require_once __DIR__ . "/../includes/bill_edit_fields.php";
require_once __DIR__ . "/../includes/bill_number.php";
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

$action  = $_GET['action'] ?? $_POST['action'] ?? '';
// (Overdue bills are auto-marked in config/db.php on every request.)
$isAdmin = $_SESSION['role'] === 'admin';

switch ($action) {

    case 'list':
        $search = '%' . ($_ = $_GET['search'] ?? '') . '%';
        $status = $_GET['status'] ?? '';

        if ($isAdmin) {
            if ($status !== '') {
                $stmt = $conn->prepare("SELECT b.*, c.full_name AS customer_name, c.account_no FROM bills b JOIN customers c ON b.customer_id = c.id WHERE (b.bill_no LIKE ? OR c.full_name LIKE ? OR b.billing_month LIKE ? OR b.due_date LIKE ? OR b.status LIKE ?) AND b.status = ? ORDER BY b.created_at DESC");
                $stmt->bind_param("ssssss", $search, $search, $search, $search, $search, $status);
            } else {
                $stmt = $conn->prepare("SELECT b.*, c.full_name AS customer_name, c.account_no FROM bills b JOIN customers c ON b.customer_id = c.id WHERE (b.bill_no LIKE ? OR c.full_name LIKE ? OR b.billing_month LIKE ? OR b.due_date LIKE ? OR b.status LIKE ?) ORDER BY b.created_at DESC");
                $stmt->bind_param("sssss", $search, $search, $search, $search, $search);
            }
        } else {
            $uid = $_SESSION['user_id'];
            $stmt2 = $conn->prepare("SELECT id FROM customers WHERE user_id = ? LIMIT 1");
            $stmt2->bind_param("i", $uid);
            $stmt2->execute();
            $cust = $stmt2->get_result()->fetch_assoc();

            if (!$cust) { echo json_encode([]); break; }

            $cid = $cust['id'];
            if ($status !== '') {
                $stmt = $conn->prepare("SELECT b.*, c.full_name AS customer_name, c.account_no FROM bills b JOIN customers c ON b.customer_id = c.id WHERE b.customer_id = ? AND (b.bill_no LIKE ? OR b.billing_month LIKE ? OR b.due_date LIKE ?) AND b.status = ? ORDER BY b.created_at DESC");
                $stmt->bind_param("issss", $cid, $search, $search, $search, $status);
            } else {
                $stmt = $conn->prepare("SELECT b.*, c.full_name AS customer_name, c.account_no FROM bills b JOIN customers c ON b.customer_id = c.id WHERE b.customer_id = ? AND (b.bill_no LIKE ? OR b.billing_month LIKE ? OR b.due_date LIKE ?) ORDER BY b.created_at DESC");
                $stmt->bind_param("isss", $cid, $search, $search, $search);
            }
        }

        $stmt->execute();
        $result = $stmt->get_result();
        echo json_encode($result->fetch_all(MYSQLI_ASSOC));
        break;

    case 'get':
        $id = (int) ($_GET['id'] ?? 0);
        if ($isAdmin) {
            $stmt = $conn->prepare("SELECT b.*, c.full_name AS customer_name, c.account_no FROM bills b JOIN customers c ON b.customer_id = c.id WHERE b.id = ?");
            $stmt->bind_param("i", $id);
        } else {
            $uid  = (int) $_SESSION['user_id'];
            $stmt = $conn->prepare("SELECT b.*, c.full_name AS customer_name, c.account_no FROM bills b JOIN customers c ON b.customer_id = c.id WHERE b.id = ? AND c.user_id = ?");
            $stmt->bind_param("ii", $id, $uid);
        }
        $stmt->execute();
        $bill = $stmt->get_result()->fetch_assoc();
        if ($bill && $isAdmin) $bill['edit_version'] = billEditVersion($bill);
        echo json_encode($bill ?: new stdClass());
        break;

    case 'reading_inputs':
        if (!$isAdmin) json_response(['status'=>'error','message'=>'Unauthorized']);
        $cid=(int)($_GET['customer_id']??0);
        $month=trim($_GET['billing_month']??'');
        $latest=($_GET['latest']??'')==='1';
        if (!$cid) json_response(['status'=>'none']);
        $sql="SELECT r.* FROM meter_reading_imports r JOIN customers c ON c.id=r.customer_id LEFT JOIN bills b ON b.customer_id=r.customer_id AND b.billing_month=r.billing_month WHERE r.customer_id=? AND c.status='active' AND b.id IS NULL AND r.generated_bill_id IS NULL";
        if (!$latest) $sql.=" AND r.billing_month=?";
        $sql.=" ORDER BY STR_TO_DATE(CONCAT('01 ',r.billing_month),'%d %M %Y') DESC LIMIT 1";
        $st=$conn->prepare($sql);
        if (!$st) json_response(['status'=>'error','message'=>'Import migration_reading_calculator.sql first.']);
        if ($latest) $st->bind_param('i',$cid); else $st->bind_param('is',$cid,$month);
        if (!$st->execute()) json_response(['status'=>'error','message'=>'Could not load readings.']);
        $r=$st->get_result()->fetch_assoc();
        if ($r) json_response(['status'=>'imported','reading'=>$r]);
        if (!$month) json_response(['status'=>'none']);
        $st=$conn->prepare("SELECT billing_month,curr_reading FROM bills WHERE customer_id=? AND curr_reading IS NOT NULL AND STR_TO_DATE(CONCAT('01 ',billing_month),'%d %M %Y') < STR_TO_DATE(CONCAT('01 ',?),'%d %M %Y') ORDER BY STR_TO_DATE(CONCAT('01 ',billing_month),'%d %M %Y') DESC LIMIT 1");
        $st->bind_param('is',$cid,$month); $st->execute(); $r=$st->get_result()->fetch_assoc();
        if ($r) {
            $a=date_create('01 '.$r['billing_month']); $b=date_create('01 '.$month);
            if ($a && $b && $a->modify('+1 month')->format('F Y')===$b->format('F Y')) json_response(['status'=>'previous','reading'=>$r]);
        }
        json_response(['status'=>'none']);
        break;

    case 'edit_target':
        if (!$isAdmin) json_response(['status'=>'error','message'=>'Unauthorized']);
        $cid=(int)($_GET['customer_id']??0); $month=trim($_GET['billing_month']??'');
        $st=$conn->prepare("SELECT id FROM bills WHERE customer_id=? AND status IN ('unpaid','overdue') ORDER BY (billing_month=?) DESC, STR_TO_DATE(CONCAT('01 ',billing_month),'%d %M %Y') DESC LIMIT 1");
        if (!$st || !$st->bind_param('is',$cid,$month) || !$st->execute()) json_response(['status'=>'error','message'=>'Could not find bill.']);
        $r=$st->get_result()->fetch_assoc();
        json_response($r?:['status'=>'none']);
        break;

    case 'add':
        if (!$isAdmin || $_SERVER['REQUEST_METHOD']!=='POST' || empty($_SESSION['bill_edit_token']) || !hash_equals($_SESSION['bill_edit_token'],(string)($_POST['edit_token']??''))) json_response(['status'=>'error','message'=>'Unauthorized or expired form. Refresh Bill Management.']);
        $customer_id=(int)($_POST['customer_id']??0); $transaction=false;
        try {
            $f=billEditFields($_POST,'calculated');
            if (!$customer_id || !$conn->begin_transaction()) throw new RuntimeException('Select a customer and retry.');
            $transaction=true;
            $cust=$conn->query("SELECT id FROM customers WHERE id=$customer_id AND status='active' FOR UPDATE");
            if (!$cust || !$cust->num_rows) throw new RuntimeException('Selected customer does not exist or is inactive.');
            $month=$f['billing_month']; $due=$f['due_date'];
            $dup=$conn->prepare("SELECT id FROM bills WHERE customer_id=? AND billing_month=?");
            $dup->bind_param('is',$customer_id,$month); $dup->execute();
            if ($dup->get_result()->num_rows) throw new RuntimeException('This customer already has a bill for that month.');
            $bill_no=nextBillNumber($conn);
            $prev=$f['prev_reading']; $curr=$f['curr_reading']; $cons=$f['consumption']; $rate=$f['rate']; $base=$f['base_charge']; $vat=$f['vat']; $total=$f['total_amount']; $status=$due<date('Y-m-d')?'overdue':'unpaid';
            $st=$conn->prepare("INSERT INTO bills (customer_id,bill_no,billing_month,prev_reading,curr_reading,consumption,rate,base_charge,vat,total_amount,due_date,status,bill_source) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'calculated')");
            if (!$st || !$st->bind_param('isssssssssss',$customer_id,$bill_no,$month,$prev,$curr,$cons,$rate,$base,$vat,$total,$due,$status) || !$st->execute()) throw new RuntimeException('Could not generate bill. Check for duplicate month or database migration.');
            $id=(int)$conn->insert_id;
            $link=$conn->prepare("UPDATE meter_reading_imports SET generated_bill_id=? WHERE customer_id=? AND billing_month=? AND generated_bill_id IS NULL");
            if (!$link || !$link->bind_param('iis',$id,$customer_id,$month) || !$link->execute()) throw new RuntimeException('Could not link imported readings. Check migration.');
            if (!$conn->commit()) throw new RuntimeException('Could not save bill.');
            $transaction=false;
            $queued=queueBillEmail($conn,$id,'new_bill');
            json_response(['status'=>'success','message'=>"Bill $bill_no generated successfully.".($queued?' Email queued for delivery.':' Email queue unavailable; check notification setup.')]);
        } catch (Throwable $e) { if ($transaction) $conn->rollback(); json_response(['status'=>'error','message'=>$e instanceof RuntimeException?$e->getMessage():'Could not generate bill.']); }
        break;

    case 'edit':
        if (!$isAdmin || $_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['bill_edit_token']) || !hash_equals($_SESSION['bill_edit_token'], (string)($_POST['edit_token'] ?? ''))) {
            json_response(['status'=>'error','message'=>'Unauthorized or expired form. Refresh Bill Management.']);
        }
        $id = (int)($_POST['id'] ?? 0);
        $adminId = (int)$_SESSION['user_id'];
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (!$id || $reason === '' || strlen($reason)>255) json_response(['status'=>'error','message'=>'Enter a correction reason (1–255 bytes).']);
        $locked = false; $transaction = false;
        try {
            // Serialize corrections with the mail worker so a stale email cannot be sent during a correction.
            $lock = $conn->query("SELECT GET_LOCK('mebillcal_email_worker', 0) AS acquired");
            $locked = $lock && (int)$lock->fetch_assoc()['acquired']===1;
            if (!$locked) throw new RuntimeException('Email processing is running. Try again shortly.');
            if (!$conn->begin_transaction()) throw new RuntimeException('Could not start correction.');
            $transaction = true;
            $result = $conn->query("SELECT * FROM bills WHERE id=$id FOR UPDATE");
            $old = $result ? $result->fetch_assoc() : null;
            if (!$old || !billCanEdit($old)) throw new RuntimeException('Only unpaid or overdue bills can be edited.');
            if (!hash_equals(billEditVersion($old),(string)($_POST['edit_version']??''))) throw new RuntimeException('This bill changed since you opened it. Close and reopen the form.');
            // A previous rejected submission is history, not a pending payment. Preserve all payment records.
            $history = $conn->query("SELECT (SELECT COUNT(*) FROM payments WHERE bill_id=$id) + (SELECT COUNT(*) FROM online_payment_submissions WHERE bill_id=$id AND status IN ('pending','approved')) AS n");
            if (!$history || (int)$history->fetch_assoc()['n']>0) throw new RuntimeException('Bill has recorded or active payment history. Editing is blocked.');
            $fields = billEditFields($_POST, $old['bill_source']);
            $customerId = (int)$old['customer_id'];
            if ((int)($_POST['customer_id']??0)!==$customerId) throw new RuntimeException('Select the correct bill before saving. Customer ownership cannot be reassigned.');
            $month=$fields['billing_month']; $due=$fields['due_date'];
            $dup = $conn->prepare("SELECT id FROM bills WHERE customer_id=? AND LOWER(billing_month)=LOWER(?) AND id<>?");
            if (!$dup || !$dup->bind_param('isi',$customerId,$month,$id) || !$dup->execute()) throw new RuntimeException('Could not check duplicate bills.');
            if ($dup->get_result()->num_rows) throw new RuntimeException('This customer already has a bill for that month.');
            $prev=$fields['prev_reading']; $curr=$fields['curr_reading']; $cons=$fields['consumption']; $rate=$fields['rate']; $base=$fields['base_charge']; $vat=$fields['vat']; $total=$fields['total_amount'];
            $fields['status'] = $due < date('Y-m-d') ? 'overdue' : 'unpaid';
            // Renumber a legacy imported bill only when its calculation is explicitly corrected.
            $fields['bill_source']='calculated';
            $fields['bill_no']=str_starts_with($old['bill_no'],'CSV-') ? nextBillNumber($conn) : $old['bill_no'];
            $before = array_intersect_key($old,$fields);
            if ($before == $fields) {
                $conn->rollback(); $transaction=false;
                $response=['status'=>'success','message'=>'No billing information changed.'];
            } else {
                $stmt=$conn->prepare("UPDATE bills SET billing_month=?,prev_reading=?,curr_reading=?,consumption=?,rate=?,base_charge=?,vat=?,total_amount=?,due_date=?,status=?,bill_no=?,bill_source='calculated' WHERE id=?");
                $status=$fields['status']; $newNo=$fields['bill_no'];
                if (!$stmt || !$stmt->bind_param('sssssssssssi',$month,$prev,$curr,$cons,$rate,$base,$vat,$total,$due,$status,$newNo,$id) || !$stmt->execute()) throw new RuntimeException('Could not update bill. Check for a duplicate month or invalid values.');
                $beforeJson=json_encode($before,JSON_THROW_ON_ERROR); $afterJson=json_encode($fields,JSON_THROW_ON_ERROR); $billNo=$old['bill_no'];
                $audit=$conn->prepare("INSERT INTO bill_edit_history (bill_id,bill_no,admin_id,reason,before_values,after_values) VALUES (?,?,?,?,?,?)");
                if (!$audit || !$audit->bind_param('isisss',$id,$billNo,$adminId,$reason,$beforeJson,$afterJson) || !$audit->execute()) throw new RuntimeException('Could not record correction history. Import migration_bill_edit.sql first.');
                $revision=(int)$conn->insert_id;
                // Existing pending messages load the corrected bill from the database at send time.
                // Supersede obsolete corrections/reminders and send a new correction if any bill notice was already sent.
                if (!$conn->query("UPDATE email_notifications SET status='skipped',last_error='Superseded by bill correction' WHERE bill_id=$id AND status IN ('queued','failed') AND (event_type='bill_corrected' OR (event_type IN ('due_7','due_3','due_today','overdue') AND due_date<> (SELECT due_date FROM bills WHERE id=$id)))")) throw new RuntimeException('Could not refresh email queue. Check email migration.');
                $sent=$conn->query("SELECT id FROM email_notifications WHERE bill_id=$id AND status='sent' AND event_type IN ('new_bill','bill_corrected','due_7','due_3','due_today','overdue') LIMIT 1");
                if (!$sent) throw new RuntimeException('Could not check prior bill notifications.');
                $needsCorrection = $sent->num_rows>0;
                if ($needsCorrection && !queueBillEmail($conn,$id,'bill_corrected',$revision)) throw new RuntimeException('Could not queue corrected bill. Import migration_bill_edit.sql first.');
                // If a changed due date returns to a previously skipped reminder, allow it again (never reset sent history).
                if (!$conn->query("UPDATE email_notifications n JOIN bills b ON b.id=n.bill_id SET n.status='queued',n.next_attempt_at=NOW(),n.last_error=NULL WHERE n.bill_id=$id AND n.status='skipped' AND n.attempts<5 AND n.event_type IN ('due_7','due_3','due_today','overdue') AND n.due_date=b.due_date AND n.last_error IN ('Superseded by bill correction','Reminder no longer applies')")) throw new RuntimeException('Could not refresh reminder schedule.');
                if (!$conn->commit()) throw new RuntimeException('Could not save correction.');
                $transaction=false;
                $response=['status'=>'success','message'=>'Bill updated and correction history saved.' . ($needsCorrection ? ' Corrected bill email queued.' : '')];
            }
        } catch (Throwable $e) {
            if ($transaction) $conn->rollback();
            $response=['status'=>'error','message'=>$e instanceof RuntimeException ? $e->getMessage() : 'Unable to save bill correction.'];
        } finally {
            if ($locked) $conn->query("SELECT RELEASE_LOCK('mebillcal_email_worker')");
        }
        echo json_encode($response);
        break;

    case 'delete':
        if (!$isAdmin) {
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); break;
        }

        $id = intval($_POST['id']);

        $history = $conn->prepare("SELECT COUNT(*) AS c FROM online_payment_submissions WHERE bill_id=?");
        $history->bind_param("i", $id); $history->execute();
        if ($history->get_result()->fetch_assoc()['c'] > 0) json_response(['status'=>'error','message'=>'Cannot delete a bill with online payment submission history.']);
        $payCheck = $conn->prepare("SELECT COUNT(*) AS c FROM payments WHERE bill_id = ?");
        $payCheck->bind_param("i", $id);
        $payCheck->execute();
        $payCount = $payCheck->get_result()->fetch_assoc()['c'];

        if ($payCount > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Cannot delete this bill — it has recorded payments. Void the payment first.']);
            break;
        }

        $stmt = $conn->prepare("DELETE FROM bills WHERE id = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Bill deleted successfully.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Could not delete bill. Error: ' . $conn->error]);
        }
        break;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
}
?>
