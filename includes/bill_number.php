<?php
// Caller must be inside a transaction; lock sequence row until commit.
function nextBillNumber(mysqli $conn): string {
    $q=$conn->query("SELECT last_number FROM bill_number_sequence WHERE id=1 FOR UPDATE");
    if (!$q || !($row=$q->fetch_assoc())) throw new RuntimeException('Import migration_reading_calculator.sql first.');
    $m=$conn->query("SELECT COALESCE(MAX(CAST(SUBSTRING(bill_no,6) AS UNSIGNED)),0) AS n FROM bills WHERE bill_no REGEXP '^BILL-[0-9]+$'");
    if (!$m) throw new RuntimeException('Could not check existing bill numbers.');
    $n=max((int)$row['last_number'],(int)$m->fetch_assoc()['n'])+1;
    if (!$conn->query("UPDATE bill_number_sequence SET last_number=$n WHERE id=1")) throw new RuntimeException('Could not reserve bill number.');
    return 'BILL-'.str_pad((string)$n,3,'0',STR_PAD_LEFT);
}
