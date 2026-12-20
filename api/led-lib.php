<?php
// Accounts and custody (Ahmed, 20 Dec 2026): «حسابات عهدة ورصيد مرحل، تاريخ من حساب إلى حساب ... إجمالي عهدة/راتب/سلفة في حساب واحد، تسجيل بسيط: من/إلى/مبلغ/نوع».
// Each account has an opening (carried) balance; every movement goes from one account to another, with a type. Main admin only.
// Edits and deletes keep the old values in the movement's history (deleted movements stay in the file, marked deleted), and are logged.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
const LED_FILE = 'ledger.json';
const LED_TYPES = ['custody' => 'عهدة', 'salary' => 'راتب', 'advance' => 'سلفة', 'expense' => 'مصروف', 'transfer' => 'تحويل', 'income' => 'تحصيل', 'other' => 'أخرى'];
const LED_KINDS = ['person' => 'شخص', 'owner' => 'جاري المالك', 'cash' => 'صندوق', 'bank' => 'بنك', 'other' => 'أخرى'];
function led_all() { $d = sigma_json(LED_FILE); return ['acc' => (array)($d['acc'] ?? []), 'mv' => (array)($d['mv'] ?? []), 'gone' => (array)($d['gone'] ?? [])]; }
function led_put($d) { sigma_json_put(LED_FILE, ['acc' => $d['acc'], 'mv' => $d['mv'], 'gone' => $d['gone'] ?? []]); }
function led_id() { return bin2hex(random_bytes(5)); }
function led_amount($v) { $v = str_replace([',', '٬', ' '], '', strtr((string)$v, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.'])); return is_numeric($v) ? round((float)$v, 2) : null; }
function led_day($v) { $v = (string)$v; return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : ''; }
// «له / عليه» (Ahmed, 20 Dec 2026). A balance is what the account holds: for a person or the owner's current account (جاري المالك), more than zero means he holds the company's money
// (custody, an advance) and owes it: «عليه»; less than zero means the company owes him: «له». A box or a bank just holds money.
function led_side($bal, $kind = 'person') { $b = round((float)$bal, 2); if (abs($b) < 0.005) return ['', 'mu'];
  if (!in_array($kind ?? 'person', ['person', 'owner'], true)) return [$b > 0 ? 'رصيد' : 'سالب', $b > 0 ? 'ok' : 'dg'];
  return $b > 0 ? ['عليه', 'wr'] : ['له', 'ok']; }
// the balance now reads «متبقي له» / «متبقي عليه» (Ahmed, 20 Dec 2026); the carried balance keeps plain «له» / «عليه»
function led_money_side($bal, $kind = 'person', $left = false) { [$w, $c] = led_side($bal, $kind); if ($left && ($w === 'له' || $w === 'عليه')) $w = 'متبقي ' . $w;
  return '<b class="num">' . number_format(abs((float)$bal), 2) . '</b>' . ($w !== '' ? ' <span class="pill ' . $c . '">' . $w . '</span>' : ''); }
function led_live($d) { return array_filter($d['mv'], fn($m) => empty($m['del'])); }
// the account with this name, or a new one (a name typed in «من» or «إلى» that is not an account yet becomes one)
function led_acc_by_name(&$d, $name, $who) {
  $name = sigma_clean($name, 80); if ($name === '') return '';
  foreach ($d['acc'] as $id => $a) if (mb_strtolower(trim($a['name'])) === mb_strtolower($name)) return $id;
  $id = led_id(); $d['acc'][$id] = ['id' => $id, 'name' => $name, 'kind' => 'person', 'open' => 0.0, 'open_on' => '', 'note' => '', 'at' => date('c'), 'by' => $who];
  return $id;
}
// balance of one account up to (and including) a day; null day = all
function led_balance($d, $id, $upto = null) {
  $a = $d['acc'][$id] ?? null; if (!$a) return 0.0; $b = (float)$a['open'];
  foreach (led_live($d) as $m) { if ($upto !== null && $m['date'] > $upto) continue; if ($m['to'] === $id) $b += $m['amount']; if ($m['from'] === $id) $b -= $m['amount']; }
  return round($b, 2);
}
// per account: balance now, and what came in / went out by type (in a period when given)
function led_summary($d, $from = '', $to = '') {
  $o = []; foreach ($d['acc'] as $id => $a) $o[$id] = ['bal' => led_balance($d, $id), 'in' => [], 'out' => [], 'n' => 0];
  foreach (led_live($d) as $m) { if (($from !== '' && $m['date'] < $from) || ($to !== '' && $m['date'] > $to)) continue;
    if (isset($o[$m['to']])) { $o[$m['to']]['in'][$m['type']] = ($o[$m['to']]['in'][$m['type']] ?? 0) + $m['amount']; $o[$m['to']]['n']++; }
    if (isset($o[$m['from']])) { $o[$m['from']]['out'][$m['type']] = ($o[$m['from']]['out'][$m['type']] ?? 0) + $m['amount']; $o[$m['from']]['n']++; } }
  return $o;
}
// statement of one account in a period: carried balance before it, then each movement with the running balance
function led_statement($d, $id, $from = '', $to = '') {
  $start = $from !== '' ? led_balance($d, $id, date('Y-m-d', strtotime($from . ' -1 day'))) : (float)($d['acc'][$id]['open'] ?? 0);
  $rows = array_filter(led_live($d), fn($m) => ($m['from'] === $id || $m['to'] === $id) && ($from === '' || $m['date'] >= $from) && ($to === '' || $m['date'] <= $to));
  uasort($rows, fn($a, $b) => strcmp($a['date'] . $a['at'], $b['date'] . $b['at']));
  $run = $start; $out = [];
  foreach ($rows as $m) { $in = $m['to'] === $id; $run += $in ? $m['amount'] : -$m['amount']; $out[] = $m + ['in' => $in, 'run' => round($run, 2)]; }
  return ['start' => round($start, 2), 'rows' => $out, 'end' => round($run, 2)];
}
// validates a movement from the form; returns [movement, ''] or [null, error]
function led_mv_from($d, $in) {
  $m = ['date' => led_day($in['date'] ?? ''), 'from' => (string)($in['from'] ?? ''), 'to' => (string)($in['to'] ?? ''), 'amount' => led_amount($in['amount'] ?? ''), 'type' => (string)($in['type'] ?? ''), 'note' => sigma_clean($in['note'] ?? '', 200)];
  if ($m['date'] === '') return [null, 'اكتب تاريخ الحركة.'];
  if (!isset($d['acc'][$m['from']]) || !isset($d['acc'][$m['to']])) return [null, 'اختار الحساب «من» والحساب «إلى».'];
  if ($m['from'] === $m['to']) return [null, 'الحساب «من» لازم يختلف عن «إلى».'];
  if ($m['amount'] === null || $m['amount'] <= 0) return [null, 'اكتب المبلغ بالأرقام.'];
  if (!isset(LED_TYPES[$m['type']])) return [null, 'اختار نوع الحركة.'];
  return [$m, ''];
}
