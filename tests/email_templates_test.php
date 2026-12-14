<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/email_templates.php';
function check($condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
foreach ([8=>null,7=>'due_7',4=>'due_7',3=>'due_3',1=>'due_3',0=>'due_today',-1=>'overdue',-30=>'overdue'] as $days=>$expected) {
    check(reminderType($days)===$expected, 'Wrong reminder for '.$days);
}
$row = ['bill_no'=>'BILL-TEST','customer_name'=>'<Demo & Customer>','billing_month'=>'December 2026','bill_due'=>'2026-12-10','total_amount'=>1450.00,'bill_status'=>'unpaid','amount_paid'=>1450,'or_no'=>'OR-TEST'];
foreach (['new_bill','bill_corrected','due_7','due_3','due_today','overdue','payment_confirmed','payment_rejected'] as $kind) {
    $row['event_type']=$kind;
    $row['bill_status']=$kind==='payment_confirmed'?'paid':'unpaid';
    [$subject,$html,$plain]=billingEmail($row);
    check(str_contains($subject,'BILL-TEST'),'Missing bill number');
    check(str_contains($html,'&lt;Demo &amp; Customer&gt;'),'Missing HTML escaping');
    check(str_contains($plain,'PHP 1,450.00'),'Missing amount');
    if ($kind==='payment_confirmed') check(str_contains($plain,'OR-TEST'),'Missing receipt');
}
echo "PASS: 8 reminder cases and 8 email templates.\n";
