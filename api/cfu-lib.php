<?php
// Client follow-up (final design file, 20 Dec 2026): status «نشط / غير نشط / إجراء قضائي / متابعة», payment promises,
// and the last action with its date. One record per client; deleted entries stay in the record, marked deleted.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
const CFU_FILE = 'client-follow.json';
const CFU_ST = ['active' => ['نشط', 'ok'], 'inactive' => ['غير نشط', 'plain'], 'follow' => ['متابعة', 'wr'], 'legal' => ['إجراء قضائي', 'dg']];
const CFU_PR = ['open' => ['وعد قائم', 'wr'], 'kept' => ['اتنفذ', 'ok'], 'broken' => ['ما اتنفذش', 'dg']];
function cfu_all() { return sigma_json(CFU_FILE); }
function cfu_put($d) { sigma_json_put(CFU_FILE, $d); }
function cfu_of($cid) { return (cfu_all()[$cid] ?? []) + ['st' => 'active', 'pr' => [], 'acts' => [], 'hist' => []]; }
// status shown: an open legal case wins over the status picked by hand
function cfu_status($cid, $r = null, $legalOpen = null) {
  $r = $r ?? cfu_of($cid);
  if ($legalOpen === null) { require_once __DIR__ . '/legal-lib.php'; $legalOpen = legal_open(); }
  return isset($legalOpen[$cid]) ? 'legal' : (isset(CFU_ST[$r['st'] ?? '']) && $r['st'] !== 'legal' ? $r['st'] : 'active');
}
function cfu_live($list) { return array_values(array_filter((array)$list, fn($x) => empty($x['del']))); }
// nearest open promise, and the newest action (manual action or legal event, whichever is later)
function cfu_next_promise($r) { $o = array_filter(cfu_live($r['pr'] ?? []), fn($p) => ($p['state'] ?? 'open') === 'open'); usort($o, fn($a, $b) => strcmp($a['date'], $b['date'])); return $o[0] ?? null; }
function cfu_last_act($r, $legalRec = null) {
  $all = array_map(fn($a) => ['date' => $a['date'], 'text' => $a['text'], 'at' => $a['at'] ?? ''], cfu_live($r['acts'] ?? []));
  if ($legalRec) { require_once __DIR__ . '/legal-lib.php'; if ($le = legal_last($legalRec)) $all[] = ['date' => $le['date'], 'text' => 'قضية: ' . $le['text'], 'at' => $le['at'] ?? '']; }
  usort($all, fn($a, $b) => strcmp($b['date'] . $b['at'], $a['date'] . $a['at'])); return $all[0] ?? null;
}
