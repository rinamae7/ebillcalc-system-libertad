<?php
require __DIR__.'/../includes/bill_edit_fields.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$input=['billing_month'=>'November 2026','due_date'=>'2026-11-30','prev_reading'=>'1240.00','curr_reading'=>'1355.00','total_amount'=>'1285.50','rate'=>'5.50'];
foreach (['csv','calculated'] as $source) {
    $b=billEditFields($input,$source);
    check($b['consumption']==='115.00' && $b['base_charge']==='632.50' && $b['vat']==='75.90' && $b['total_amount']==='708.40','Both sources calculated identically');
    check(billEditFields(array_replace($input,['total_amount'=>'99999']),$source)===$b,'Submitted total ignored');
    foreach ([['curr_reading'=>'1199'],['due_date'=>'2026-11-31'],['rate'=>'0'],['rate'=>''],['prev_reading'=>''],['curr_reading'=>''],['billing_month'=>'Invalid'],['due_date'=>'2026-10-31']] as $bad) {
        $rejected=false;try{billEditFields(array_replace($input,$bad),$source);}catch(RuntimeException $e){$rejected=true;}
        check($rejected,'Invalid input rejected');
    }
}
foreach (['unpaid'=>true,'overdue'=>true,'pending'=>false,'paid'=>false] as $status=>$expected) check(billCanEdit(['status'=>$status])===$expected,'Status restriction');
check(billEditVersion($input)!==billEditVersion(array_replace($input,['total_amount'=>'1200.00'])),'Stale edit detection');
$b=billEditFields(array_replace($input,['prev_reading'=>'1.00','curr_reading'=>'1.05','rate'=>'0.10']),'csv');
check($b['base_charge']==='0.01' && $b['total_amount']==='0.01','Round base and VAT separately');
echo "PASS: 26 calculator/edit validation checks.\n";
