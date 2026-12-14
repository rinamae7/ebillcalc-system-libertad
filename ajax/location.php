<?php
// Serves the cascading Philippine address dropdowns (assets/js/ph_address.js):
//   ?type=regions
//   ?type=provinces&code=<region code>
//   ?type=cities&code=<province code>
//   ?type=barangays&code=<city code>
require_once __DIR__ . "/../includes/session.php";
startPortalSession(($_GET['portal'] ?? 'admin'));
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit();
}

$type = $_GET['type'] ?? '';
$code = trim($_GET['code'] ?? '');
$dir  = __DIR__ . '/../assets/js/';

$sources = [
    'regions'   => ['file' => 'ph_regions.json',   'parent' => null],
    'provinces' => ['file' => 'ph_provinces.json', 'parent' => 'reg'],
    'cities'    => ['file' => 'ph_cities.json',    'parent' => 'prov'],
    'barangays' => ['file' => 'ph_brgys.json',     'parent' => 'city'],
];

if (!isset($sources[$type]) || ($sources[$type]['parent'] && $code === '')) {
    echo json_encode([]);
    exit();
}

$rows = json_decode(@file_get_contents($dir . $sources[$type]['file']), true);
if (!is_array($rows)) {
    echo json_encode([]);
    exit();
}

$parent = $sources[$type]['parent'];
$out    = [];
$seen   = [];
foreach ($rows as $r) {
    if ($parent && ($r[$parent] ?? null) !== $code) continue;
    if (isset($seen[$r['code']])) continue;        // the data contains a duplicated NCR province code
    $seen[$r['code']] = true;
    $out[] = ['code' => $r['code'], 'name' => $r['name']];
}

usort($out, function ($a, $b) use ($type) {
    // keep regions in their natural (geographic) order, sort the rest A→Z
    return $type === 'regions' ? 0 : strcasecmp($a['name'], $b['name']);
});

echo json_encode($out);
