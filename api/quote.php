<?php
// Receives the detailed quote request from the website form and stores it for the dashboard.
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":0}'); }
$in = json_decode(file_get_contents('php://input', false, null, 0, 6000), true);
if (!is_array($in)) { http_response_code(400); exit('{"ok":0}'); }
$vid = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . ($_SERVER['HTTP_USER_AGENT'] ?? '') . date('Y-m-d') . sigma_secret()), 0, 16);
// flood guard: 10 requests per visitor per day
$cnt = SIGMA_DATA . '/qflood-' . date('Ymd') . '.json';
$fl = file_exists($cnt) ? (json_decode(file_get_contents($cnt), true) ?: []) : [];
$fl[$vid] = ($fl[$vid] ?? 0) + 1;
file_put_contents($cnt, json_encode($fl), LOCK_EX);
if ($fl[$vid] > 10) { http_response_code(429); exit('{"ok":0}'); }

$name = sigma_clean($in['name'] ?? '', 120);
$phone = sigma_phone_wa($in['phone'] ?? '');
$city = sigma_clean($in['city'] ?? '', 120);
if (mb_strlen($name) < 2 || !preg_match('/^\d{9,15}$/', $phone) || mb_strlen($city) < 2) { http_response_code(422); exit('{"ok":0}'); }
$model = sigma_clean($in['eqId'] ?? '', 20);
$equipment = SIGMA_EQ[$model] ?? sigma_clean($in['eq'] ?? '', 120);
$du = array_key_exists($in['du'] ?? '', SIGMA_UNITS) ? $in['du'] : 'month';
$dn = max(1, min(999, (int)($in['dn'] ?? 1)));
$qty = max(1, min(50, (int)($in['qty'] ?? 1)));
$op = ($in['op'] ?? '') === 'without' ? 'without' : 'with';
$cost = [];
foreach (SIGMA_COST as $k => $label) {
  $v = $in['cost'][$k] ?? '';
  if ($op === 'without' && in_array($k, ['housing', 'food'], true)) $v = 'na';
  if (in_array($k, ['transport', 'diesel'], true)) $v = 'renter'; // always on the renter
  $cost[$k] = in_array($v, ['renter', 'sigma', 'na'], true) ? $v : 'renter';
}
$start = preg_match('/^\d{4}-\d{2}-\d{2}$/', $in['start'] ?? '') ? $in['start'] : '';
$id = bin2hex(random_bytes(5));
$no = 'SG-' . date('ymd') . '-' . strtoupper(substr($id, 0, 4));
sigma_append('requests.jsonl', [
  'ts' => date('c'), 'v' => $vid, 'lang' => sigma_clean($in['l'] ?? '', 5), 'id' => $id, 'no' => $no, 'source' => 'website',
  'name' => $name, 'phone' => $phone, 'equipment' => $equipment, 'model' => $model, 'qty' => $qty,
  'city' => $city, 'site' => sigma_clean($in['site'] ?? '', 200), 'start' => $start,
  'dur_n' => $dn, 'dur_u' => $du, 'period' => $dn . ' ' . SIGMA_UNITS[$du],
  'op' => $op, 'operator' => $op === 'with' ? 'مع مشغّل' : 'بدون مشغّل', 'cost' => $cost,
  'note' => sigma_clean($in['note'] ?? '', 400),
]);
echo json_encode(['ok' => 1, 'no' => $no]);
