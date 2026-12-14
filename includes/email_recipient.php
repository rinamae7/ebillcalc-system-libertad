<?php
// A linked account is authoritative. Never fall back to a different email for a disabled account.
function billingRecipient(array $row): array {
    if (($row['customer_status'] ?? '') !== 'active') return ['skip', 'Customer is inactive'];
    $current = $row['current_user'] ?? null;
    $original = $row['user_id'] ?? null;
    if ($original !== null && ($current === null || (int)$current !== (int)$original)) {
        return ['skip', 'Customer account link changed'];
    }
    if ($current !== null) {
        if (($row['user_status'] ?? '') !== 'active' || ($row['role'] ?? '') !== 'user') return ['skip', 'Linked account is not active'];
        $email = trim((string)($row['user_email'] ?? ''));
    } else {
        $email = trim((string)($row['customer_email'] ?? ''));
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['wait', 'Missing or invalid recipient email'];
    return ['send', $email];
}
