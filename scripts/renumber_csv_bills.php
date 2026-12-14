<?php
// CLI only. Run after migration_reading_calculator.sql, with billing activity paused.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$mode=$argv[1]??'--preview';
if (!in_array($mode,['--preview','--apply'],true)) { fwrite(STDERR,"Use --preview or --apply.\n"); exit(1); }
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/bill_number.php';
function renumberQuery(mysqli $conn,string $sql) {
    $r=$conn->query($sql);
    if ($r===false) throw new RuntimeException($conn->error);
    return $r;
}
$locked=false; $transaction=false; $exit=0;
try {
    if ($mode==='--preview') {
        $r=renumberQuery($conn,"SELECT id,bill_no,status FROM bills WHERE bill_no LIKE 'CSV-%' ORDER BY id");
        foreach ($r as $row) echo $row['bill_no']." (bill ID {$row['id']}, {$row['status']})\n";
        echo $r->num_rows." legacy bill number(s) to convert. No bill numbers changed.\n";
    } else {
        $lock=renumberQuery($conn,"SELECT GET_LOCK('mebillcal_email_worker',0) AS acquired")->fetch_assoc();
        $locked=(int)$lock['acquired']===1;
        if (!$locked) throw new RuntimeException('Email worker is active. Disable the task and retry after it finishes.');
        // Create the audit mapping before the transaction (DDL implicitly commits in MariaDB).
        renumberQuery($conn,"CREATE TABLE IF NOT EXISTS bill_number_history (bill_id INT NOT NULL, old_bill_no VARCHAR(20) NOT NULL PRIMARY KEY, new_bill_no VARCHAR(20) NOT NULL UNIQUE, changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY bill_id_index (bill_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!$conn->begin_transaction()) throw new RuntimeException('Cannot start transaction.');
        $transaction=true;
        // Acquire sequence lock first; all writers must be paused during this maintenance.
        $seq=renumberQuery($conn,"SELECT last_number FROM bill_number_sequence WHERE id=1 FOR UPDATE");
        if (!$seq->num_rows) throw new RuntimeException('Import migration_reading_calculator.sql first.');
        $rows=renumberQuery($conn,"SELECT id,bill_no FROM bills WHERE bill_no LIKE 'CSV-%' ORDER BY id FOR UPDATE");
        $log=$conn->prepare('INSERT INTO bill_number_history (bill_id,old_bill_no,new_bill_no) VALUES (?,?,?)');
        $upd=$conn->prepare('UPDATE bills SET bill_no=? WHERE id=? AND bill_no=?');
        if (!$log || !$upd) throw new RuntimeException('Unable to prepare number conversion.');
        $changes=[];
        foreach ($rows as $row) {
            $id=(int)$row['id']; $old=$row['bill_no']; $new=nextBillNumber($conn);
            if (!$log->bind_param('iss',$id,$old,$new)||!$log->execute()) throw new RuntimeException('Unable to record old bill number.');
            if (!$upd->bind_param('sis',$new,$id,$old)||!$upd->execute()||$upd->affected_rows!==1) throw new RuntimeException('Unable to update bill number.');
            $changes[]="$old -> $new";
        }
        if (!$conn->commit()) throw new RuntimeException('Cannot commit number conversion.');
        $transaction=false;
        foreach ($changes as $change) echo $change."\n";
        echo count($changes)." bill number(s) converted. Amounts, customer IDs, payment links and notification history preserved.\n";
    }
} catch (Throwable $e) {
    if ($transaction) $conn->rollback();
    fwrite(STDERR,'Conversion failed: '.$e->getMessage()."\n"); $exit=1;
} finally { if ($locked) $conn->query("SELECT RELEASE_LOCK('mebillcal_email_worker')"); }
exit($exit);
