<?php
require __DIR__.'/../includes/customer_fields.php';
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
foreach (range(1,5) as $n) check(localAddress($n) === "Purok $n, Libertad, Hilongos, Leyte", 'Valid purok');
foreach (['',0,6,'Purok 7','Libertad','Purok 1, Other barangay'] as $bad) check(localAddress($bad)===null, 'Reject invalid purok');
$valid=['full_name'=>'Example Customer','account_no'=>'acc-101','meter_no'=>'mtr-101','purok'=>'Purok 3','email'=>'test@example.com','contact'=>'09123456789'];
[$d,$err]=customerFields($valid); check(!$err && $d['account_no']==='ACC-101' && $d['contact']==='09123456789' && $d['service_type']==='Residential', 'CSV data normalization');
foreach (['email'=>'bad','contact'=>'9123456789','purok'=>'6','full_name'=>'','account_no'=>'','meter_no'=>'','service_type'=>'Other','status'=>'other'] as $field=>$bad) { [,$err]=customerFields(array_replace($valid,[$field=>$bad])); check($err!==null, "Invalid $field"); }
$fp=fopen(__DIR__.'/../customer_import_template.csv','r'); $header=fgetcsv($fp,0,',','"',''); $rows=0;
while (($row=fgetcsv($fp,0,',','"',''))!==false) { [,$err]=customerFields(array_combine($header,$row)); check(!$err,'Template row validates'); ++$rows; }
fclose($fp); check($rows===2,'Template has two rows');
echo "PASS: local addresses, customer validation, CSV template rows.\n";
