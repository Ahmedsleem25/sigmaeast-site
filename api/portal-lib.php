<?php
// Client account page (Ahmed, 21 Dec 2026: «لو العميل عمل عقد واصبح ساري يقدر يدخل من خلال QR يفتح صفحه خارجيه بها كشف حساب والعقد والعرض ...»).
// One page per active contract, opened from its QR, then a one-time code sent to the client's official e-mail. Read-only, and the
// admin can stop the link (a new QR is made, the old one stops working).
if (!defined('SIGMA_DATA')) exit;
const PT_CODE_MIN = 15;   // minutes a code stays valid
const PT_DAYS = 30;       // days a browser stays signed in after the code
function pt_rev($c) { return (int)($c['portal_rev'] ?? 1); }
function pt_key($c) { return substr(hash_hmac('sha256', 'portal:' . $c['id'] . ':' . pt_rev($c), sigma_secret()), 0, 24); }
function pt_url($c) { return SIGMA_SITE . '/client/?c=' . rawurlencode($c['id']) . '&k=' . pt_key($c); }
function pt_on($c) { return in_array($c['state'] ?? '', ['active', 'ended'], true) && empty($c['portal_off']) && sd_email_ok($c['req']['email'] ?? ''); }
function pt_cookie_name($c) { return 'sgp_' . $c['id']; }
function pt_cookie_val($c, $exp) { return $exp . '.' . substr(hash_hmac('sha256', 'pcookie:' . $c['id'] . ':' . pt_rev($c) . ':' . $exp, sigma_secret()), 0, 32); }
function pt_signed_in($c) {
  $v = (string)($_COOKIE[pt_cookie_name($c)] ?? ''); [$exp] = explode('.', $v . '.'); return ctype_digit($exp) && (int)$exp > time() && hash_equals(pt_cookie_val($c, (int)$exp), $v);
}
// the statement: instalments of the linked quote, the contract's invoices, totals, overdue
function pt_statement($c, $today = null) {
  $today = $today ?: date('Y-m-d'); $rows = [];
  $q = sigma_json('quotes.json')[$c['qid']] ?? null; $tot = $q ? qs_totals($q)['total'] : (float)$c['T']['total'];
  $invs = function_exists('inv_of_contract') ? inv_of_contract($c['id']) : [];
  if (!$invs) foreach (($q['inst'] ?? $c['q']['inst'] ?? []) as $p) { // billed by instalments
    $amt = round($tot * $p[1] / 100, 2); $paid = !empty($p['paid']); $due = $p['due'] ?? '';
    $rows[] = ['what' => 'دفعة «' . $p[0] . '»', 'due' => $due, 'amt' => $amt, 'paid' => $paid ? $amt : 0, 'rem' => $paid ? 0 : $amt, 'paid_on' => $p['paid'] ?? '', 'late' => !$paid && $due !== '' && $due < $today ? (int)round((strtotime($today) - strtotime($due)) / 86400) : 0];
  }
  foreach ($invs as $i) if (in_array($i['state'], ['issued', 'part', 'paid'], true)) {
    $t = (float)($i['T']['total'] ?? 0); $pd = inv_paid_sum($i); $rem = round(max(0, $t - $pd), 2);
    $rows[] = ['what' => 'فاتورة ' . $i['no'], 'due' => $i['due'], 'amt' => $t, 'paid' => $pd, 'rem' => $rem, 'paid_on' => '', 'late' => $rem > 0.009 && $i['due'] < $today ? (int)round((strtotime($today) - strtotime($i['due'])) / 86400) : 0];
  }
  usort($rows, fn($a, $b) => strcmp($a['due'] ?: '9999', $b['due'] ?: '9999'));
  $s = fn($k) => round(array_sum(array_column($rows, $k)), 2);
  return ['rows' => $rows, 'amt' => $s('amt'), 'paid' => $s('paid'), 'rem' => $s('rem'), 'late' => round(array_sum(array_map(fn($r) => $r['late'] ? $r['rem'] : 0, $rows)), 2)];
}
