<?php
require_once __DIR__ . '/import_bill_fields.php';
// Every new or corrected bill uses the same calculation, regardless of its origin.
function billEditFields(array $input, string $source): array {
    if (!in_array($source, ['csv','calculated'], true)) throw new RuntimeException('Unsupported bill source.');
    // Validate dates and readings using the same rules as CSV billing.
    $b = importedBillFields(array_replace($input, ['total_amount'=>'1']));
    if (!$b || $b['prev']===null) throw new RuntimeException('Both meter readings are required.');
    $rate = importDecimal($input['rate']??'', 'rate per kWh', true);
    $base = round((float)$b['cons']*(float)$rate, 2);
    $vat = round($base*0.12, 2);
    $total = $base+$vat;
    foreach ([$base,$vat,$total] as $n) if ($n>99999999.99) throw new RuntimeException('Calculated amount exceeds the supported limit.');
    return ['billing_month'=>$b['month'],'due_date'=>$b['due'],'prev_reading'=>$b['prev'],'curr_reading'=>$b['curr'],'consumption'=>$b['cons'],'rate'=>$rate,'base_charge'=>number_format($base,2,'.',''),'vat'=>number_format($vat,2,'.',''),'total_amount'=>number_format($total,2,'.','')];
}
function billCanEdit(array $bill): bool {
    return in_array($bill['status']??'', ['unpaid','overdue'], true);
}
// Detect a stale edit form without a schema change to bills.
function billEditVersion(array $bill): string {
    $keys=['id','bill_no','customer_id','billing_month','prev_reading','curr_reading','consumption','rate','base_charge','vat','total_amount','due_date','bill_source'];
    $values=[]; foreach ($keys as $key) $values[$key]=$bill[$key]??null;
    return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
}
