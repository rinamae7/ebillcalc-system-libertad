<?php
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . "/../includes/session.php";
startPortalSession('admin');
include("../config/db.php");
include("../includes/auth.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

/** Next free number for a prefix such as ACC- / MTR-, based on the highest existing one
 *  (COUNT(*)+1 would reuse numbers after a customer is deleted). */
function nextNumber($conn, $column, $prefix) {
    $len = strlen($prefix) + 1;
    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING($column, $len) AS UNSIGNED)), 0) AS n FROM customers WHERE $column LIKE ?";
    $like = $prefix . '%';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $n = (int) $stmt->get_result()->fetch_assoc()['n'];
    return $prefix . str_pad($n + 1, 3, '0', STR_PAD_LEFT);
}

require_once __DIR__ . '/../includes/customer_fields.php';
require_once __DIR__ . '/../includes/import_bill_fields.php';
require_once __DIR__ . '/../includes/email_queue.php';
function insertCustomer($conn, $d) {
    $stmt = $conn->prepare("INSERT INTO customers (account_no,meter_no,full_name,address,email,contact,service_type,status) VALUES (?,?,?,?,?,?,?,?)");
    if (!$stmt) throw new RuntimeException('Database migration required.');
    $stmt->bind_param('ssssssss', $d['account_no'],$d['meter_no'],$d['full_name'],$d['address'],$d['email'],$d['contact'],$d['service_type'],$d['status']);
    if (!$stmt->execute()) throw new RuntimeException($stmt->errno === 1062 ? 'Duplicate account or meter number.' : 'Could not insert customer.');
    return (int)$conn->insert_id;
}

switch ($action) {

    case 'list':
        $search = '%' . ($_GET['search'] ?? '') . '%';
        $status = $_GET['status'] ?? '';
        $sql = "SELECT c.*, u.username FROM customers c LEFT JOIN users u ON c.user_id = u.id
                WHERE (c.full_name LIKE ? OR c.account_no LIKE ? OR c.meter_no LIKE ? OR c.address LIKE ? OR c.service_type LIKE ?)";
        if ($status !== '') {
            $sql .= " AND c.status = ? ORDER BY c.id ASC";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssssss", $search, $search, $search, $search, $search, $status);
        } else {
            $sql .= " ORDER BY c.id ASC";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssss", $search, $search, $search, $search, $search);
        }
        $stmt->execute();
        echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        break;

    case 'get':
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $conn->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        echo json_encode($stmt->get_result()->fetch_assoc() ?: new stdClass());
        break;

    case 'next_numbers':
        echo json_encode([
            'account_no' => nextNumber($conn, 'account_no', 'ACC-'),
            'meter_no'   => nextNumber($conn, 'meter_no', 'MTR-'),
        ]);
        break;

    case 'import':
        $file = $_FILES['csv'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5*1024*1024 || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') json_response(['status'=>'error','message'=>'Upload a CSV file up to 5 MB.']);
        $fp = fopen($file['tmp_name'], 'r');
        if (!$fp) json_response(['status'=>'error','message'=>'Cannot read CSV.']);
        $header = fgetcsv($fp, 0, ',', '"', '');
        if (!$header) { fclose($fp); json_response(['status'=>'error','message'=>'Empty CSV.']); }
        $header = array_map(fn($v)=>strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$v))), $header);
        $profileRequired = ['full_name','account_no','meter_no','purok'];
        $billRequired = ['account_no','billing_month','due_date','prev_reading','curr_reading'];
        $allowed = array_merge($profileRequired,['email','contact','service_type','status','billing_month','due_date','total_amount','prev_reading','curr_reading']);
        if ((array_diff($profileRequired,$header) && array_diff($billRequired,$header)) || array_diff($header,$allowed) || count(array_unique($header)) !== count($header)) { fclose($fp); json_response(['status'=>'error','message'=>'Invalid CSV headers. Use a provided template.']); }
        if (!$conn->begin_transaction()) { fclose($fp); json_response(['status'=>'error','message'=>'Could not start import.']); }
        $count=0; $existing=0; $billCount=0; $row=1; $errors=[]; $failed=0; $ignoredTotals=0;
        try {
            while (($values=fgetcsv($fp,0,',','"','')) !== false) {
                ++$row;
                if ($values === [null] || !array_filter($values,fn($v)=>trim((string)$v)!=='')) continue;
                if ($row > 20001) throw new RuntimeException('Maximum 20,000 data rows per import.');
                try {
                    if (count($values)!==count($header)) throw new RuntimeException('Wrong column count.');
                    $r = array_combine($header,$values);
                    $bill = importedReadingFields($r);
                    if (trim($r['total_amount']??'')!=='') ++$ignoredTotals;
                    $account = strtoupper(trim($r['account_no']??''));
                    if ($account==='' || strlen($account)>20) throw new RuntimeException('Invalid account number.');
                    $find=$conn->prepare("SELECT * FROM customers WHERE account_no=? FOR UPDATE");
                    if (!$find) throw new RuntimeException('Could not load customer.');
                    $find->bind_param('s',$account);
                    if (!$find->execute()) throw new RuntimeException('Could not load customer.');
                    $old=$find->get_result()->fetch_assoc();
                    $find->close();
                    if ($old) {
                        if (!$bill) throw new RuntimeException('Duplicate account number.');
                        if (!preg_match('/^Purok [1-5], Libertad, Hilongos, Leyte$/D',$old['address']??'')) throw new RuntimeException('Correct existing customer service area first.');
                        if ($old['status']!=='active') throw new RuntimeException('Existing customer is inactive.');
                        if (trim($r['meter_no']??'')!=='' && strcasecmp(trim($r['meter_no']),$old['meter_no'])!==0) throw new RuntimeException('Meter number does not match the existing account.');
                        if (trim($r['full_name']??'')!=='' && strcasecmp(trim($r['full_name']),$old['full_name'])!==0) throw new RuntimeException('Name does not match the existing account.');
                        if (trim($r['purok']??'')!=='' && localAddress($r['purok'])!==$old['address']) throw new RuntimeException('Purok does not match the existing account.');
                        $cid=(int)$old['id']; ++$existing;
                    } else {
                        [$d,$err]=customerFields($r);
                        if ($err) throw new RuntimeException('New customer: '.$err);
                        if ($bill && $d['status']!=='active') throw new RuntimeException('Cannot add a bill to an inactive customer.');
                        $cid=insertCustomer($conn,$d); ++$count;
                    }
                    if ($bill) {
                        $month=$bill['month'];
                        $chk=$conn->prepare("SELECT id FROM bills WHERE customer_id=? AND billing_month=?");
                        if (!$chk || !$chk->bind_param('is',$cid,$month) || !$chk->execute()) throw new RuntimeException('Could not check existing bill.');
                        if ($chk->get_result()->num_rows) throw new RuntimeException('A bill already exists for this account and month. Use Edit Bill instead.');
                        $st=$conn->prepare("INSERT INTO meter_reading_imports (customer_id,billing_month,prev_reading,curr_reading,due_date) VALUES (?,?,?,?,?)");
                        if (!$st) throw new RuntimeException('Import migration_reading_calculator.sql first.');
                        $st->bind_param('issss',$cid,$month,$bill['prev'],$bill['curr'],$bill['due']);
                        if (!$st->execute()) throw new RuntimeException($st->errno===1062?'A reading already exists for this account and month.':'Could not save imported readings.');
                        ++$billCount; $st->close();
                    }
                } catch (RuntimeException $e) { ++$failed; if (count($errors)<20) $errors[] = "Row $row: " . $e->getMessage(); }
            }
            if ($failed || (!$count && !$billCount)) { $conn->rollback(); fclose($fp); json_response(['status'=>'error','message'=>$failed ? "$failed invalid row(s). Nothing imported. Correct errors and retry." : 'No customer or bill rows found.','errors'=>$errors]); }
            if (!$conn->commit()) throw new RuntimeException('Could not commit import.');
            fclose($fp);
            json_response(['status'=>'success','message'=>"$count new customers, $existing existing-customer rows matched, $billCount monthly reading records imported. No bills or emails generated yet. Open Bills → Generate Bill to calculate and save." . ($ignoredTotals ? " Ignored $ignoredTotals legacy CSV total amount(s)." : '')]);
        } catch (Throwable $e) { $conn->rollback(); if (is_resource($fp)) fclose($fp); json_response(['status'=>'error','message'=>'Import failed: '.$e->getMessage()]); }
        break;
    case 'add':
        [$d,$err] = customerFields($_POST);
        if ($err) json_response(['status'=>'error','message'=>$err]);
        try { insertCustomer($conn,$d); json_response(['status'=>'success','message'=>'Customer added successfully.']); }
        catch (RuntimeException $e) { json_response(['status'=>'error','message'=>$e->getMessage()]); }
        break;
    case 'edit':
        $id = (int)($_POST['id'] ?? 0);
        [$d,$err] = customerFields($_POST);
        if (!$id || $err) json_response(['status'=>'error','message'=>$err ?: 'Invalid customer.']);
        $conn->begin_transaction();
        $stmt = $conn->prepare("UPDATE customers SET account_no=?,meter_no=?,full_name=?,address=?,email=?,contact=?,service_type=?,status=? WHERE id=?");
        $stmt->bind_param('ssssssssi',$d['account_no'],$d['meter_no'],$d['full_name'],$d['address'],$d['email'],$d['contact'],$d['service_type'],$d['status'],$id);
        $ok = $stmt->execute();
        if ($ok) {
            $sync = $conn->prepare("UPDATE users u JOIN customers c ON c.user_id=u.id SET u.full_name=c.full_name,u.email=c.email,u.contact=c.contact WHERE c.id=?");
            $sync->bind_param('i',$id); $ok=$sync->execute();
        }
        if ($ok && $conn->commit()) json_response(['status'=>'success','message'=>'Customer updated successfully.']);
        $conn->rollback(); json_response(['status'=>'error','message'=>'Could not update customer. Check unique account and meter numbers.']);
        break;

    case 'delete':
        $id = (int) ($_POST['id'] ?? 0);

        $linked = $conn->prepare("SELECT user_id FROM customers WHERE id=?");
        $linked->bind_param('i',$id); $linked->execute(); $record=$linked->get_result()->fetch_assoc();
        if ($record && $record['user_id'] !== null) json_response(['status'=>'error','message'=>'This customer has a linked login account. Remove the account first or set the customer inactive.']);
        // Bills / payments reference the customer, so a customer with history can't be removed
        $stmt = $conn->prepare("SELECT (SELECT COUNT(*) FROM bills WHERE customer_id = ?) AS b, (SELECT COUNT(*) FROM payments WHERE customer_id = ?) AS p");
        $stmt->bind_param("ii", $id, $id);
        $stmt->execute();
        $cnt = $stmt->get_result()->fetch_assoc();
        if ($cnt['b'] > 0 || $cnt['p'] > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Cannot delete this customer — they have bills or payment records. Set the customer to Inactive instead.']);
            break;
        }

        $stmt = $conn->prepare("DELETE FROM customers WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Customer deleted successfully.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Could not delete customer.']);
        }
        break;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
}
