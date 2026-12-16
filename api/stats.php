<?php
// Public numbers for the website's numbers band: how many machines and clients are registered in the admin. Counts only, nothing else.
// Machines: the sum of the counts typed per category in the admin (the asphalt set counts as 3); the registered machines while none is typed.
require __DIR__ . '/config.php';
require __DIR__ . '/fleet-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=600');
$n = fn($f) => count(array_filter(sigma_json($f), 'is_array'));
$t = fl_site_total();
echo json_encode(['eq' => $t ?? $n('equipment.json'), 'clients' => $n('clients.json')]);
