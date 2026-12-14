<?php
function localAddress($purok): ?string {
    $purok = trim((string)$purok);
    if (!preg_match('/^(?:Purok\s*)?([1-5])$/i', $purok, $m)) return null;
    return 'Purok ' . $m[1] . ', Libertad, Hilongos, Leyte';
}
function customerFields(array $input): array {
    $d = [
        'full_name'=>trim($input['full_name'] ?? ''),
        'account_no'=>strtoupper(trim($input['account_no'] ?? '')),
        'meter_no'=>strtoupper(trim($input['meter_no'] ?? '')),
        'email'=>trim($input['email'] ?? ''), 'contact'=>trim($input['contact'] ?? ''),
        'address'=>localAddress($input['purok'] ?? ''),
        'service_type'=>ucfirst(strtolower(trim($input['service_type'] ?? 'Residential'))) ?: 'Residential',
        'status'=>strtolower(trim($input['status'] ?? 'active')) ?: 'active'
    ];
    if (!$d['full_name'] || strlen($d['full_name']) > 100) return [null, 'Full name is required (max 100 bytes).'];
    foreach (['account_no','meter_no'] as $k) if (!$d[$k] || strlen($d[$k]) > 20) return [null, "$k is required (max 20 characters)."];
    if (!$d['address']) return [null, 'Select Purok 1 to 5 in Libertad, Hilongos, Leyte.'];
    if ($d['email'] !== '' && (strlen($d['email']) > 100 || !filter_var($d['email'], FILTER_VALIDATE_EMAIL))) return [null, 'Invalid email.'];
    if ($d['contact'] !== '' && !preg_match('/^09\d{9}$/', $d['contact'])) return [null, 'Contact must be 11 digits starting with 09.'];
    if (!in_array($d['service_type'], ['Residential','Commercial'], true)) return [null, 'Invalid service type.'];
    if (!in_array($d['status'], ['active','inactive'], true)) return [null, 'Invalid status.'];
    return [$d,null];
}
