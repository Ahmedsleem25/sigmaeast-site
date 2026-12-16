<?php
// Public numbers for the website's numbers band: how many machines and clients are registered in the admin. Counts only, nothing else.
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=600');
$n = fn($f) => count(array_filter(sigma_json($f), 'is_array'));
echo json_encode(['eq' => $n('equipment.json'), 'clients' => $n('clients.json')]);
