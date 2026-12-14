<?php
// CLI only. Recover never-attempted new bill notifications skipped by the old worker.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$mode = $argv[1] ?? '--preview';
if (!in_array($mode, ['--preview','--apply'], true)) {
    fwrite(STDERR,"Usage: php scripts/requeue_skipped_bills.php --preview|--apply\n"); exit(1);
}
require __DIR__ . '/../includes/email_recipient.php';
require __DIR__ . '/../config/db.php';
$locked = false;
try {
    $lock = $conn->query("SELECT GET_LOCK('mebillcal_email_worker',0) AS acquired");
    $locked = $lock && (int)$lock->fetch_assoc()['acquired'] === 1;
    if (!$locked) throw new RuntimeException('Email worker busy. Disable scheduler and allow it to finish.');
    $where = "n.status='skipped' AND n.attempts=0 AND n.sent_at IS NULL
        AND n.event_type='new_bill' AND n.event_key='new_bill'
        AND n.last_error='Customer link or account is no longer active'
        AND n.user_id IS NULL AND c.user_id IS NULL AND c.status='active'
        AND b.status IN ('unpaid','overdue')";
    $joins = "email_notifications n JOIN bills b ON b.id=n.bill_id AND b.customer_id=n.customer_id
        JOIN customers c ON c.id=b.customer_id";
    $rows=$conn->query("SELECT n.id,n.user_id,c.user_id AS `current_user`,c.status AS customer_status,c.email AS customer_email,b.bill_no,b.total_amount,b.due_date FROM $joins WHERE $where ORDER BY n.id");
    if (!$rows) throw new RuntimeException('Unable to read notifications: '.$conn->error);
    $stmt = null;
    if ($mode==='--apply') {
        $stmt=$conn->prepare("UPDATE $joins SET n.status='queued',n.next_attempt_at=NOW(),n.last_error='' WHERE $where AND n.id=? AND c.email=?");
        if (!$stmt) throw new RuntimeException('Unable to prepare recovery: '.$conn->error);
        if (!$conn->begin_transaction()) throw new RuntimeException('Unable to begin recovery transaction.');
    }
    $eligible=0; $requeued=0;
    try {
        foreach ($rows as $row) {
            [$decision,$detail]=billingRecipient($row);
            if ($decision!=='send') { echo $row['bill_no'].': not requeued; '.$detail."\n"; continue; }
            $eligible++;
            echo $row['bill_no'].' | PHP '.number_format((float)$row['total_amount'],2).' | due '.$row['due_date']." | eligible\n";
            if ($stmt) {
                $id=(int)$row['id']; $email=$row['customer_email'];
                $stmt->bind_param('is',$id,$email);
                if (!$stmt->execute()) throw new RuntimeException('Recovery update failed: '.$stmt->error);
                $requeued+=$stmt->affected_rows;
            }
        }
        if ($stmt && !$conn->commit()) throw new RuntimeException('Recovery commit failed.');
    } catch (Throwable $e) { if ($stmt) $conn->rollback(); throw $e; }
    if ($stmt) $stmt->close();
    echo "Eligible: $eligible; requeued: $requeued. No emails sent.\n";
    echo "Sent, failed, other skipped notices and paid/pending bills were not reset.\n";
} catch (Throwable $e) {
    fwrite(STDERR,$e->getMessage()."\n"); $exit=1;
} finally {
    if ($locked) $conn->query("SELECT RELEASE_LOCK('mebillcal_email_worker')");
    $conn->close();
}
exit($exit ?? 0);
