<?php
// Payments: instalment due dates, what was paid, who is late, and a daily e-mail to the company's admin addresses.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
require_once __DIR__ . '/quote-lib.php';
const PAY_STATUSES = SIGMA_ST_WON; // only work the client approved is billed

// one row per instalment of every confirmed request that has a saved quote
function pay_rows($reqs, $quotes, $today = null) {
  $today = $today ?: date('Y-m-d'); $soon = date('Y-m-d', strtotime($today . ' +7 days')); $rows = [];
  foreach ($reqs as $r) {
    if (!in_array($r['status'] ?? '', PAY_STATUSES, true) || empty($quotes[$r['id']])) continue;
    // Ahmed, 23 Dec 2026: «لماذا حسبها انه سداد والسداد لابد ان الصفحه تسجله». The instalments come from what the client signed
    // (the contract, else the latest issued quote version, else the draft), and an instalment is paid only by receipts on the contract's invoices.
    $ctr = function_exists('sd_contract_of') ? sd_contract_of($r['id']) : null; $ver = !$ctr && function_exists('sd_latest') ? sd_latest($r['id']) : null;
    if ($ctr && in_array($ctr['state'], ['active', 'ended'], true)) {
      foreach (sd_ctr_inst($ctr, null, $today) as $x) $rows[] = ['id' => $r['id'], 'i' => $x['i'], 'no' => $r['no'] ?? strtoupper($r['id']), 'name' => ($r['name'] ?? '') ?: '—', 'phone' => $r['phone'] ?? '',
        'eq' => $r['equipment'] ?? '', 'label' => $x['label'], 'pct' => $x['pct'], 'amount' => $x['amount'], 'due' => $x['due'], 'paid' => $x['paid'], 'ref' => '', 'file' => '', 'refund' => null,
        'st' => $x['st'], 'late' => $x['st'] === 'late' ? (int)round((strtotime($today) - strtotime($x['due'])) / 86400) : 0, 'ctr' => $ctr['id'], 'ctr_no' => $ctr['no'], 'left' => $x['left']];
      continue;
    }
    $q = $ctr ? $ctr['q'] : ($ver ? $ver['q'] : $quotes[$r['id']]); $tot = $ctr ? $ctr['T']['total'] : ($ver ? $ver['T']['total'] : qs_totals($q)['total']);
    foreach ($q['inst'] ?? [] as $i => $p) {
      $due = $p['due'] ?? ''; $paid = '';
      $st = $due === '' ? 'nodate' : ($due < $today ? 'late' : ($due <= $soon ? 'soon' : 'later'));
      $rows[] = ['id' => $r['id'], 'i' => $i, 'no' => $r['no'] ?? strtoupper($r['id']), 'name' => ($r['name'] ?? '') ?: '—', 'phone' => $r['phone'] ?? '',
        'eq' => $r['equipment'] ?? '', 'label' => $p[0], 'pct' => (float)$p[1], 'amount' => round($tot * $p[1] / 100, 2), 'due' => $due, 'paid' => $paid,
        'ref' => $p['ref'] ?? '', 'file' => $p['file'] ?? '', 'refund' => $p['refund'] ?? null, 'st' => $st, 'late' => $st === 'late' ? (int)round((strtotime($today) - strtotime($due)) / 86400) : 0];
    }
  }
  usort($rows, fn($a, $b) => [$a['st'] === 'paid', $a['due'] === '' ? '9999' : $a['due']] <=> [$b['st'] === 'paid', $b['due'] === '' ? '9999' : $b['due']]);
  return $rows;
}
// clients with at least one late instalment, most overdue first
function pay_late_clients($rows) {
  $c = [];
  foreach ($rows as $r) if ($r['st'] === 'late') {
    $k = $r['phone'] ?: $r['name'];
    $c[$k] = $c[$k] ?? ['name' => $r['name'], 'phone' => $r['phone'], 'amount' => 0, 'count' => 0, 'days' => 0, 'items' => []];
    $c[$k]['amount'] += $r['amount']; $c[$k]['count']++; $c[$k]['days'] = max($c[$k]['days'], $r['late']); $c[$k]['items'][] = $r;
  }
  uasort($c, fn($a, $b) => $b['days'] <=> $a['days']);
  return $c;
}
function pay_reminder_text($r) {
  return 'السلام عليكم ' . ($r['name'] !== '—' ? $r['name'] : '') . "،\nنذكّركم بدفعة «" . $r['label'] . '» لطلبكم رقم ' . $r['no'] . ' بقيمة ' . qs_money($r['amount']) . ' ريال'
    . ($r['due'] ? '، وكان موعدها ' . $r['due'] : '') . ".\nإذا تم التحويل فنرجو إرسال صورة الإيصال.\nشكراً لكم، سجما المعمارية للمقاولات العامة";
}
// once a day: e-mail the dashboard's company addresses a list of late payments and payments due in the next 3 days
function pay_daily_mail() {
  $flag = SIGMA_DATA . '/pay-mail.txt'; $today = date('Y-m-d');
  if (@file_get_contents($flag) === $today) return;
  file_put_contents($flag, $today, LOCK_EX);
  if (!sigma_json('pay-settings.json', ['mail' => 1])['mail']) return;
  $reqs = sigma_read('requests.jsonl'); $st = sigma_status_all();
  foreach ($reqs as &$r) $r['status'] = $st[$r['id']]['s'] ?? 'جديد'; unset($r);
  $rows = pay_rows($reqs, sigma_json('quotes.json'), $today); $in3 = date('Y-m-d', strtotime('+3 days'));
  $late = array_filter($rows, fn($r) => $r['st'] === 'late'); $due = array_filter($rows, fn($r) => $r['st'] === 'soon' && $r['due'] <= $in3);
  // monthly invoices past their due date (internal company mail only; nothing goes to clients)
  $lateInv = function_exists('inv_all') ? array_filter(inv_all(), fn($v) => inv_is_late($v, $today)) : [];
  if (!$late && !$due && !$lateInv) return;
  $line = fn($r) => '- ' . $r['name'] . ' · طلب ' . $r['no'] . ' · ' . $r['label'] . ' · ' . qs_money($r['amount']) . ' ريال · الموعد ' . $r['due'] . ($r['late'] ? ' (متأخرة ' . $r['late'] . ' يوم)' : '');
  $body = "ملخص دفعات سجما ليوم $today\n\n";
  if ($late) $body .= 'دفعات متأخرة (' . count($late) . "):\n" . implode("\n", array_map($line, $late)) . "\n\n";
  if ($due) $body .= 'دفعات مستحقة خلال 3 أيام (' . count($due) . "):\n" . implode("\n", array_map($line, $due)) . "\n\n";
  if ($lateInv) $body .= 'فواتير شهرية متأخرة (' . count($lateInv) . "):\n" . implode("\n", array_map(fn($v) => '- ' . $v['client'] . ' · ' . $v['no'] . ' · ' . inv_plabel($v['month']) . ' · المتبقي ' . qs_money($v['T']['total'] - inv_paid_sum($v)) . ' ريال · متأخرة ' . inv_late_days($v, $today) . ' يوم', $lateInv)) . "\n\n";
  $body .= "التفاصيل وتسجيل الدفعات من لوحة سجما: " . SIGMA_SITE . "/admin/?p=pay\n";
  $h = "From: Sigma Dashboard <no-reply@sigmaeast.com>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
  foreach (sigma_admins() as $to) @mail($to, '=?UTF-8?B?' . base64_encode('دفعات سجما: ' . count($late) . ' متأخرة، ' . count($due) . ' قريبة' . ($lateInv ? '، ' . count($lateInv) . ' فاتورة متأخرة' : '')) . '?=', $body, $h);
}
