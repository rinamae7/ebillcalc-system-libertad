<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/email_recipient.php';
require __DIR__ . '/../includes/email_templates.php';
$base = ['customer_status'=>'active','current_user'=>5,'user_id'=>5,'user_status'=>'active','role'=>'user','user_email'=>'linked@example.com','customer_email'=>'customer@example.com'];
$cases = [
    [[], ['send','linked@example.com']],
    [['current_user'=>null,'user_id'=>null], ['send','customer@example.com']],
    [['user_id'=>null], ['send','linked@example.com']],
    [['customer_status'=>'inactive'], ['skip','Customer is inactive']],
    [['current_user'=>6], ['skip','Customer account link changed']],
    [['current_user'=>null], ['skip','Customer account link changed']],
    [['user_status'=>'inactive'], ['skip','Linked account is not active']],
    [['role'=>'admin'], ['skip','Linked account is not active']],
    [['user_email'=>''], ['wait','Missing or invalid recipient email']],
    [['current_user'=>null,'user_id'=>null,'customer_email'=>'bad'], ['wait','Missing or invalid recipient email']],
];
foreach ($cases as $i=>[$changes,$expected]) {
    if (billingRecipient(array_replace($base,$changes)) !== $expected) throw new RuntimeException('Recipient case failed: '.$i);
}
$row=['bill_no'=>'BILL-42','customer_name'=>'Customer Example','billing_month'=>'December 2026','bill_due'=>'2026-12-18','total_amount'=>725.50,'bill_status'=>'unpaid','event_type'=>'new_bill','current_user'=>null];
[$subject,$html,$plain]=billingEmail($row);
if (!str_contains($subject,'BILL-42') || !str_contains($plain,'PHP 725.50') || !str_contains($plain,'contact your electricity billing office') || str_contains($plain,'Sign in')) throw new RuntimeException('Unlinked customer bill message failed.');
echo "PASS: 10 recipient cases and 1 real-bill template case.\n";
