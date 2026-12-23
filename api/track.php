<?php
// Receives anonymous visit counts, button clicks and quote requests from the website.
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":0}'); }
$raw = file_get_contents('php://input', false, null, 0, 4000);
$in = json_decode($raw, true);
if (!is_array($in)) { http_response_code(400); exit('{"ok":0}'); }
// visitor id: daily-rotating hash, no IP stored
$vid = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . ($_SERVER['HTTP_USER_AGENT'] ?? '') . date('Y-m-d') . SIGMA_DEFAULT_HASH), 0, 16);
$base = ['ts' => date('c'), 'v' => $vid, 'lang' => sigma_clean($in['l'] ?? '', 5)];
$t = $in['t'] ?? '';
// simple flood guard: max 60 events per visitor per day
$cnt = SIGMA_DATA . '/flood-' . date('Ymd') . '.json';
$fl = file_exists($cnt) ? (json_decode(file_get_contents($cnt), true) ?: []) : [];
$fl[$vid] = ($fl[$vid] ?? 0) + 1;
file_put_contents($cnt, json_encode($fl), LOCK_EX);
if ($fl[$vid] > 60) { exit('{"ok":1}'); }
if ($t === 'visit') {
  // place of the visit (country; region and city inside Saudi Arabia), looked up here and never with the IP stored
  require_once __DIR__ . '/geo-lib.php';
  $g = geo_lookup($_SERVER['REMOTE_ADDR'] ?? '') ?: ['cc' => '', 'rg' => '', 'ct' => ''];
  sigma_append('visits.jsonl', $base + ['page' => sigma_clean($in['p'] ?? '/', 120), 'ref' => sigma_clean($in['r'] ?? '', 200), 'dev' => sigma_clean($in['d'] ?? '', 10)] + $g);
} elseif ($t === 'click') {
  $k = sigma_clean($in['k'] ?? '', 20);
  if (!in_array($k, ['whatsapp', 'call', 'email', 'profile', 'map', 'facebook'], true)) { http_response_code(400); exit('{"ok":0}'); }
  sigma_append('clicks.jsonl', $base + ['kind' => $k, 'item' => sigma_clean($in['i'] ?? '', 80)]);
} elseif ($t === 'request') {
  sigma_append('requests.jsonl', $base + [
    'id' => bin2hex(random_bytes(5)), 'source' => 'website',
    'equipment' => sigma_clean($in['eq'] ?? '', 120), 'city' => sigma_clean($in['city'] ?? '', 120),
    'period' => sigma_clean($in['dur'] ?? '', 40), 'operator' => sigma_clean($in['op'] ?? '', 40),
    'name' => '', 'phone' => '', 'note' => '']);
} else { http_response_code(400); exit('{"ok":0}'); }
echo '{"ok":1}';
// once a day, the first visit also sends the payments summary to the company's dashboard addresses
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
require_once __DIR__ . '/pay-lib.php';
pay_daily_mail();
require_once __DIR__ . '/quote-lib.php'; require_once __DIR__ . '/fleet-lib.php'; require_once __DIR__ . '/docs-lib.php'; require_once __DIR__ . '/ts-lib.php';
ts_autofill();
require_once __DIR__ . '/rep-lib.php'; rep_tick(); // the automatic collection reports, if one is due
