<?php
// CLI only. Run with Windows Task Scheduler, cron, or a terminal.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/email_templates.php';
require_once __DIR__ . '/../includes/email_recipient.php';
require_once __DIR__ . '/../includes/email_queue.php';
date_default_timezone_set('Asia/Manila');
$mode = $argv[1] ?? '--run';
$billNo = $argv[2] ?? '';
if (!in_array($mode, ['--run','--preview','--test','--bill'], true) ||
    ($mode === '--bill' && !preg_match('/^[A-Za-z0-9-]{1,20}$/D', $billNo))) {
    fwrite(STDERR, "Usage: php scripts/send_billing_emails.php [--run|--preview|--test|--bill BILL-NUMBER]\n"); exit(1);
}
$targeted = $mode === '--bill';
function smtpConfig(): array {
    $path = getenv('EBILLCALC_MAIL_CONFIG') ?: dirname(__DIR__, 2) . '/../ebillcalc-mail.php';
    if (!is_file($path)) throw new RuntimeException('Copy config/mail.example.php to the private config location described in EMAIL_SETUP.md.');
    $config = require $path;
    if (!is_array($config)) throw new RuntimeException('Invalid mail configuration.');
    return $config;
}
function deliver(array $cfg, string $recipient, array $message): void {
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoload)) throw new RuntimeException('Install PHPMailer using Composer first.');
    require_once $autoload;
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || !filter_var($cfg['username'] ?? '', FILTER_VALIDATE_EMAIL) || empty($cfg['app_password'])) {
        throw new RuntimeException('Missing or invalid SMTP credentials or recipient.');
    }
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $cfg['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $cfg['username'];
    $mail->Password = str_replace(' ', '', $cfg['app_password']);
    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int)$cfg['port'];
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($cfg['username'], $cfg['from_name']);
    $mail->addAddress($recipient);
    $mail->isHTML(true);
    [$mail->Subject, $mail->Body, $mail->AltBody] = $message;
    $mail->send();
}
function mailFailure(Throwable $e): string {
    $m = strtolower($e->getMessage());
    if (str_contains($m,'authenticate') || str_contains($m,'authentication')) return 'SMTP authentication failed; verify sender address and fresh Google App Password.';
    if (str_contains($m,'connect') || str_contains($m,'tls') || str_contains($m,'certificate')) return 'SMTP connection or TLS failed; verify network, OpenSSL and port 587.';
    if (str_contains($m,'private config') || str_contains($m,'mail configuration')) return 'Private configuration missing or invalid; check C:\\xampp\\ebillcalc-mail.php.';
    if (str_contains($m,'phpmailer') || str_contains($m,'autoload')) return 'PHPMailer missing or unavailable; run composer install in the project.';
    if (str_contains($m,'credentials or recipient')) return 'Missing or invalid SMTP credentials or recipient.';
    return 'SMTP send failed; check sender configuration and recipient.';
}
function mustQuery(mysqli $conn, string $sql) {
    $result = $conn->query($sql);
    if ($result === false) throw new RuntimeException('Database query failed: ' . $conn->error);
    return $result;
}
function markEmail(mysqli $conn, int $id, string $status, string $error = ''): void {
    $stmt = $conn->prepare("UPDATE email_notifications SET status=?, last_error=?, sent_at=IF(?='sent',NOW(),NULL), attempts=attempts+IF(? IN ('sent','failed'),1,0), next_attempt_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE id=?");
    if (!$stmt) throw new RuntimeException('Could not prepare email log update');
    $stmt->bind_param('ssssi', $status, $error, $status, $status, $id);
    if (!$stmt->execute()) throw new RuntimeException('Could not update email log');
    $stmt->close();
}
try {
    if ($mode === '--test') {
        $cfg = smtpConfig();
        deliver($cfg, $cfg['test_recipient'] ?? '', [
            'E-BillCalc Libertad - SMTP connection check',
            '<p>Your email connection is working. This is a connection check, not an electricity bill.</p>',
            'Your email connection is working. This is a connection check, not an electricity bill.'
        ]);
        echo "Test email accepted by SMTP. Check your inbox/spam. No customer records changed.\n"; exit;
    }
    if ($mode === '--run' || $targeted) {
        $cfg = smtpConfig();
        if (!$targeted && empty($cfg['enabled'])) { echo "Automatic sending is disabled.\n"; exit; }
        if (!is_file(__DIR__ . '/../vendor/autoload.php') || empty($cfg['app_password']) || !filter_var($cfg['username'] ?? '', FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Install PHPMailer and configure SMTP before running the queue.');
        }
    }
    require __DIR__ . '/../config/db.php';
    // Only one sending worker at a time, even when scheduled tasks overlap.
    $locked = false;
    if ($mode === '--run' || $targeted) {
        $locked = (int)mustQuery($conn, "SELECT GET_LOCK('mebillcal_email_worker',0) AS acquired")->fetch_assoc()['acquired'] === 1;
        if (!$locked) { echo "Another email worker is running.\n"; exit; }
    }
    try {
        $candidateSql = "SELECT b.id, c.id AS customer_id, u.id AS user_id, b.bill_no, b.due_date,
            CASE WHEN b.due_date<CURDATE() THEN 'overdue' WHEN b.due_date=CURDATE() THEN 'due_today'
            WHEN DATEDIFF(b.due_date,CURDATE())<=3 THEN 'due_3' ELSE 'due_7' END AS kind
            FROM bills b JOIN customers c ON c.id=b.customer_id LEFT JOIN users u ON u.id=c.user_id
            WHERE b.status IN ('unpaid','overdue') AND b.due_date<=DATE_ADD(CURDATE(),INTERVAL 7 DAY)
            AND c.status='active' AND ((c.user_id IS NULL AND TRIM(COALESCE(c.email,''))<>'')
                OR (u.status='active' AND u.role='user' AND TRIM(COALESCE(u.email,''))<>''))";
        if ($mode === '--preview') {
            $rows = mustQuery($conn, "SELECT r.bill_no,r.due_date,r.kind FROM ($candidateSql) r LEFT JOIN email_notifications n ON n.bill_id=r.id AND n.event_key=CONCAT(r.kind,':',r.due_date) WHERE n.id IS NULL");
            foreach ($rows as $row) echo "Reminder candidate: {$row['bill_no']} {$row['kind']} {$row['due_date']}\n";
            $rows = mustQuery($conn, "SELECT event_type,COUNT(*) AS total FROM email_notifications WHERE status IN ('queued','failed') AND attempts<5 GROUP BY event_type");
            foreach ($rows as $row) echo "Queue: {$row['event_type']} {$row['total']}\n";
            echo "Preview complete; no emails sent or queued. Existing app may update overdue bill statuses.\n";
        } else {
            $scope = '';
            if ($targeted) {
                // This sends only the selected real bill notice, even with global automation disabled.
                $escaped = $conn->real_escape_string($billNo);
                $bill = mustQuery($conn, "SELECT b.id,b.status,c.status AS customer_status,c.user_id AS `current_user`,
                    c.email AS customer_email,u.email AS user_email,u.status AS user_status,u.role
                    FROM bills b JOIN customers c ON c.id=b.customer_id LEFT JOIN users u ON u.id=c.user_id
                    WHERE b.bill_no='$escaped'")->fetch_assoc();
                if (!$bill || !in_array($bill['status'], ['unpaid','overdue'], true)) throw new RuntimeException('Bill not found or no longer payable.');
                [$decision,$detail] = billingRecipient($bill);
                if ($decision !== 'send') throw new RuntimeException($detail);
                $billId = (int)$bill['id'];
                if (!queueBillEmail($conn,$billId,'new_bill')) throw new RuntimeException('Unable to queue bill. Check email migrations.');
                $scope = " AND bill_id=$billId AND event_type='new_bill'";
                $notice = mustQuery($conn,"SELECT status,attempts,next_attempt_at FROM email_notifications WHERE bill_id=$billId AND event_type='new_bill'")->fetch_assoc();
                if (!$notice) throw new RuntimeException('Unable to queue bill. Check customer status.');
                echo 'Selected bill: ' . $billNo . '; current notice status: ' . $notice['status'] . '; attempts: ' . $notice['attempts'] . ".\n";
                if ($notice['status']==='sent') { echo "Already accepted by SMTP; no duplicate sent.\n"; exit; }
                if ($notice['status']==='skipped' || (int)$notice['attempts']>=5) throw new RuntimeException('Notice is skipped or retry limit reached; review email log.');
            } else {
                mustQuery($conn, "INSERT INTO email_notifications (bill_id,customer_id,user_id,event_key,event_type,due_date)
                    SELECT r.id,r.customer_id,r.user_id,CONCAT(r.kind,':',r.due_date),r.kind,r.due_date FROM ($candidateSql) r
                    ON DUPLICATE KEY UPDATE event_key=VALUES(event_key)");
            }
            $ids = mustQuery($conn, "SELECT id FROM email_notifications WHERE status IN ('queued','failed') AND attempts<5 AND next_attempt_at<=NOW() $scope ORDER BY id LIMIT 50");
            if ($targeted && !$ids->num_rows) echo "No send attempted: retry is not due yet. Check the Email Notifications page.\n";
            $sent = $failed = $skipped = 0;
            foreach ($ids as $item) {
                $id = (int)$item['id'];
                // Reload immediately before sending; do not use a stale customer, payment, or bill snapshot.
                $row = mustQuery($conn, "SELECT n.*, b.bill_no,b.billing_month,b.due_date AS bill_due,b.status AS bill_status,b.total_amount,
                    c.full_name AS customer_name,c.status AS customer_status,c.user_id AS `current_user`,c.email AS customer_email,u.email AS user_email,u.status AS user_status,u.role,
                    p.id AS payment_id,p.amount_paid,p.or_no,s.status AS submission_status,
                    DATEDIFF(b.due_date,CURDATE()) AS days_left
                    FROM email_notifications n JOIN bills b ON b.id=n.bill_id
                    JOIN customers c ON c.id=b.customer_id LEFT JOIN users u ON u.id=c.user_id
                    LEFT JOIN payments p ON n.event_type='payment_confirmed' AND p.id=n.source_id AND p.bill_id=b.id AND p.customer_id=c.id
                    LEFT JOIN online_payment_submissions s ON n.event_type='payment_rejected' AND s.id=n.source_id AND s.bill_id=b.id AND s.customer_id=c.id
                    WHERE n.id=$id AND b.customer_id=n.customer_id")->fetch_assoc();
                $reason = '';
                [$decision,$recipient] = $row ? billingRecipient($row) : ['skip','Bill/customer association changed'];
                if ($decision === 'skip') {
                    $reason = $recipient;
                } elseif ($decision === 'wait') {
                    // Hold without consuming the SMTP retry budget; customer can correct the address.
                    markEmail($conn,$id,'queued',$recipient); $skipped++; continue;
                } elseif (in_array($row['event_type'], ['due_7','due_3','due_today','overdue'], true)) {
                    if (!in_array($row['bill_status'],['unpaid','overdue'],true) || $row['due_date'] !== $row['bill_due'] || reminderType((int)$row['days_left']) !== $row['event_type']) $reason = 'Reminder no longer applies';
                } elseif (in_array($row['event_type'],['new_bill','bill_corrected'],true) && !in_array($row['bill_status'],['unpaid','overdue'],true)) {
                    $reason = 'Bill no longer payable';
                } elseif ($row['event_type']==='payment_confirmed' && (!$row['payment_id'] || $row['bill_status']!=='paid')) {
                    $reason = 'Payment no longer confirmed';
                } elseif ($row['event_type']==='payment_rejected' && ($row['submission_status']!=='rejected' || !in_array($row['bill_status'],['unpaid','overdue'],true))) {
                    $reason = 'Rejection no longer requires action';
                }
                if ($reason !== '') { markEmail($conn,$id,'skipped',$reason); $skipped++; continue; }
                try { deliver($cfg,$recipient,billingEmail($row)); }
                catch (Throwable $e) {
                    // Avoid logging credentials, addresses, or SMTP response bodies.
                    markEmail($conn,$id,'failed',mailFailure($e)); if ($targeted) echo mailFailure($e) . "\n"; $failed++; continue;
                }
                markEmail($conn,$id,'sent'); $sent++;
            }
            echo "Sent: $sent; failed: $failed; skipped: $skipped.\n";
        }
    } finally {
        if ($locked) $conn->query("SELECT RELEASE_LOCK('mebillcal_email_worker')");
        $conn->close();
    }
    exit(($failed ?? 0) > 0 ? 1 : 0);
} catch (Throwable $e) {
    // Test/setup errors are intentionally generic to avoid exposing secrets.
    fwrite(STDERR, ($mode==='--test' ? 'Test failed: ' . mailFailure($e) : $e->getMessage()) . "\n");
    exit(1);
}
