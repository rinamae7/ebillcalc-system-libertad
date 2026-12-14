<?php
// CSV amounts are the amount already assessed by the electricity provider.
function importDecimal($raw, string $field, bool $positive = false): string {
    $v = trim((string)$raw);
    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $v) || ($positive && (float)$v <= 0)) {
        throw new RuntimeException("Invalid $field. Use an unformatted decimal with at most two decimal places" . ($positive ? ' and greater than zero.' : '.'));
    }
    return number_format((float)$v, 2, '.', '');
}
function importedBillFields(array $r): ?array {
    $keys = ['billing_month','due_date','total_amount','prev_reading','curr_reading'];
    if (!array_filter(array_map(fn($k)=>trim((string)($r[$k]??'')), $keys), fn($v)=>$v!=='')) return null;
    $month = trim($r['billing_month']??'');
    $dt = DateTimeImmutable::createFromFormat('!Y-m', $month);
    if (!$dt || $dt->format('Y-m')!==$month) {
        $dt = DateTimeImmutable::createFromFormat('!F Y', $month);
        if (!$dt || strcasecmp($dt->format('F Y'), $month)!==0) throw new RuntimeException('Billing month must be YYYY-MM or Month YYYY.');
    }
    if ((int)$dt->format('Y')<2000 || (int)$dt->format('Y')>9999) throw new RuntimeException('Invalid billing year.');
    $due = trim($r['due_date']??'');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
    if (!$date || $date->format('Y-m-d')!==$due || $date < $dt) throw new RuntimeException('Due date must be YYYY-MM-DD and not before the billing month.');
    $amount = importDecimal($r['total_amount']??'', 'total_amount', true);
    $prev = trim($r['prev_reading']??''); $curr = trim($r['curr_reading']??'');
    if (($prev==='')!==($curr==='')) throw new RuntimeException('Supply both meter readings or leave both blank.');
    $cons = null;
    if ($prev!=='') {
        $prev = importDecimal($prev,'prev_reading'); $curr = importDecimal($curr,'curr_reading');
        if ((float)$curr < (float)$prev) throw new RuntimeException('Current reading cannot be lower than previous reading.');
        $cons = number_format((float)$curr-(float)$prev,2,'.','');
    } else { $prev = $curr = null; }
    return ['month'=>$dt->format('F Y'),'due'=>$due,'amount'=>$amount,'prev'=>$prev,'curr'=>$curr,'cons'=>$cons];
}

// Import meter observations only. A legacy total column is deliberately ignored.
function importedReadingFields(array $r): ?array {
    $keys=['billing_month','due_date','prev_reading','curr_reading','total_amount'];
    if (!array_filter(array_map(fn($k)=>trim((string)($r[$k]??'')), $keys), fn($v)=>$v!=='')) return null;
    $b=importedBillFields(array_replace($r,['total_amount'=>'1']));
    if (!$b || $b['prev']===null || $b['curr']===null) throw new RuntimeException('Both previous and current meter readings are required for a monthly reading import.');
    return ['month'=>$b['month'],'due'=>$b['due'],'prev'=>$b['prev'],'curr'=>$b['curr']];
}
