<?php
function reminderType(int $days): ?string
{
    if ($days < 0) return 'overdue';
    if ($days === 0) return 'due_today';
    if ($days <= 3) return 'due_3';
    if ($days <= 7) return 'due_7';
    return null;
}

function billingEmail(array $row): array
{
    $bill = $row['bill_no'];
    $name = $row['customer_name'];
    $period = $row['billing_month'];
    $due = date('F j, Y', strtotime($row['bill_due']));
    $amount = 'PHP ' . number_format((float)$row['total_amount'], 2);
    $type = $row['event_type'];
    $messages = [
        'bill_corrected' => ['Corrected electricity bill', 'Your electricity bill has been corrected. Please use the updated billing details below instead of any previous notice.'],
        'new_bill' => ['New electricity bill', 'Your monthly electricity bill is now available.'],
        'due_7' => ['Upcoming electricity bill due date', 'Your electricity bill is due within the next seven days.'],
        'due_3' => ['Electricity bill payment reminder', 'Your electricity bill is due within the next three days.'],
        'due_today' => ['Electricity bill due today', 'Your electricity bill is due today.'],
        'overdue' => ['Overdue electricity bill', 'Your electricity bill is past its due date and remains unpaid.'],
        'payment_confirmed' => ['Electricity payment confirmed', 'Your electricity payment has been recorded and confirmed.'],
        'payment_rejected' => ['Electricity payment not approved', 'Your online payment submission was not approved. Please sign in to review your submission and resubmit if needed.'],
    ];
    [$subject, $intro] = $messages[$type];
    $details = ['Bill number' => $bill, 'Billing period' => $period, 'Bill amount' => $amount, 'Due date' => $due];
    if ($type === 'payment_confirmed') {
        $details['Amount paid'] = 'PHP ' . number_format((float)$row['amount_paid'], 2);
        $details['Official receipt'] = $row['or_no'];
    }
    $details['Payment status'] = ucfirst($row['bill_status']);
    $escape = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $plain = "Dear $name,\n\n$intro\n\n";
    $html = '<div style="font-family:Arial,sans-serif;max-width:580px;color:#172b3d"><h2 style="background:#165a80;color:white;padding:18px">E-BillCalc System</h2><p>Dear ' . $escape($name) . ',</p><p>' . $escape($intro) . '</p><table style="border-collapse:collapse;width:100%">';
    foreach ($details as $label => $value) {
        $plain .= "$label: $value\n";
        $html .= '<tr><td style="padding:10px;border-bottom:1px solid #ddd">' . $escape($label) . '</td><td style="padding:10px;border-bottom:1px solid #ddd"><b>' . $escape($value) . '</b></td></tr>';
    }
    $footer = array_key_exists('current_user', $row) && $row['current_user'] === null
        ? 'Please contact your electricity billing office for payment instructions or questions. This is an automated notification.'
        : 'Sign in to your E-BillCalc account to view the latest billing and payment information. This is an automated notification.';
    return [$subject . ' - ' . $bill, $html . '</table><p>' . $footer . '</p></div>', $plain . "\n" . $footer];
}
