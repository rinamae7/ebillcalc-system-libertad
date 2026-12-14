<?php
require __DIR__.'/../includes/import_bill_fields.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$valid=['billing_month'=>'2026-12','due_date'=>'2026-12-20','prev_reading'=>'1000.25','curr_reading'=>'1100.75'];
$b=importedReadingFields($valid);
check($b===['month'=>'December 2026','due'=>'2026-12-20','prev'=>'1000.25','curr'=>'1100.75'],'Raw inputs only');
check(importedReadingFields($valid+['total_amount'=>'1250.50'])===$b,'Legacy total ignored');
check(importedReadingFields([])===null,'Customer-only import');
check(importedReadingFields(array_replace($valid,['billing_month'=>'December 2026']))===$b,'Month normalization');
foreach ([['billing_month'=>'2026-13'],['billing_month'=>''],['due_date'=>'2026-12-32'],['due_date'=>'2026-11-30'],['prev_reading'=>''],['curr_reading'=>''],['prev_reading'=>'2000'],['prev_reading'=>'-1'],['curr_reading'=>'100000000']] as $bad) {
 $rejected=false;try{importedReadingFields(array_replace($valid,$bad));}catch(RuntimeException $e){$rejected=true;}
 check($rejected,'Invalid input rejected');
}
foreach (['customer_import_template.csv','monthly_bill_import_template.csv'] as $name) {
 $fp=fopen(__DIR__.'/../'.$name,'r');$header=fgetcsv($fp,0,',','"','');$n=0;
 while(($row=fgetcsv($fp,0,',','"',''))!==false){check(importedReadingFields(array_combine($header,$row))!==null,'Template reading validates');++$n;}
 fclose($fp);check($n===2,'Two template rows');
}
echo "PASS: raw reading import, validation, and both CSV templates.\n";
