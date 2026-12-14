<?php
// Queue an event after a successful database write. No SMTP calls in AJAX requests.
function queueBillEmail(mysqli $conn, int $billId, string $type, ?int $sourceId = null): bool
{
    if (!in_array($type, ['new_bill', 'bill_corrected', 'payment_confirmed', 'payment_rejected'], true)) {
        return false;
    }
    $key = $type . ($sourceId === null ? '' : ':' . $sourceId);
    $sql = "INSERT INTO email_notifications
            (bill_id, customer_id, user_id, event_key, event_type, source_id)
            SELECT b.id, c.id, c.user_id, ?, ?, ? FROM bills b
            JOIN customers c ON c.id=b.customer_id WHERE b.id=? AND c.status='active'
            ON DUPLICATE KEY UPDATE event_key=VALUES(event_key)";
    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) { throw new RuntimeException('Email queue unavailable'); }
        $stmt->bind_param('ssii', $key, $type, $sourceId, $billId);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) { throw new RuntimeException('Email queue insert failed'); }
        return true;
    } catch (Throwable $e) {
        // Email failure must not undo a completed billing/payment operation.
        error_log('E-BillCalc: ' . $e->getMessage());
        return false;
    }
}
