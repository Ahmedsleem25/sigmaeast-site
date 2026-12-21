<?php
// Receives the detailed quote request from the website form and stores it for the dashboard.
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":0}'); }
$in = json_decode(file_get_contents('php://input', false, null, 0, 16000), true);
if (!is_array($in)) { http_response_code(400); exit('{"ok":0}'); }
$vid = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . ($_SERVER['HTTP_USER_AGENT'] ?? '') . date('Y-m-d') . sigma_secret()), 0, 16);
// flood guard: 10 requests per visitor per day
$cnt = SIGMA_DATA . '/qflood-' . date('Ymd') . '.json';
$fl = file_exists($cnt) ? (json_decode(file_get_contents($cnt), true) ?: []) : [];
$fl[$vid] = ($fl[$vid] ?? 0) + 1;
file_put_contents($cnt, json_encode($fl), LOCK_EX);
if ($fl[$vid] > 10) { http_response_code(429); exit('{"ok":0}'); }

require __DIR__ . '/quote-lib.php'; require __DIR__ . '/crm-lib.php';
$rec = crm_build_request($in, 'website', $vid);
if (!$rec) { http_response_code(422); exit('{"ok":0}'); }
if (($rec['email'] ?? '') === '') { http_response_code(422); exit('{"ok":0,"need":"email"}'); } // the official e-mail is required (Ahmed, 21 Dec 2026)
// a row for a category that is fully busy now joins the waiting list
require __DIR__ . '/fleet-lib.php'; $rec = fl_wait_mark($rec);
// employee link (?ref=EMP-NN): the request is registered under that employee, unless the company or mobile already has an owner
$emp = crm_emp_by_code($in['ref'] ?? '');
$own = crm_owner_for($rec, crm_all_requests(), crm_clients(), $emp['id'] ?? '');
if ($emp) { $rec['ref'] = $emp['emp']; $rec['source'] = 'emp_link'; }
$rec['owner'] = $own['owner']; $rec['owner_by'] = $own['by'];
if (!empty($own['dup'])) $rec['dup_of'] = ['no' => $own['dup']['r']['no'] ?? '', 'owner' => $own['dup']['r']['owner'] ?? '', 'why' => $own['dup']['why']];
sigma_append('requests.jsonl', $rec);
echo json_encode(['ok' => 1, 'no' => $rec['no']]);
