<?php
// Monthly invoices built from the active contract and the timesheet (spec 8). Prices come from the contract and cannot be changed here;
// only the billed quantity of a draft can be corrected before it is issued. Payment is due 72 hours after the end of the calendar month.
// These are the company's internal invoices and statements; they are not ZATCA e-invoices.
if (!defined('SIGMA_DATA')) exit;

const INV_ST = ['draft' => ['مسودة', 'pr'], 'issued' => ['صادرة', 'wr'], 'part' => ['مدفوعة جزئياً', 'wr'], 'paid' => ['مدفوعة', 'ok'], 'void' => ['ملغاة', 'dg']];
const INV_UNIT = ['شهر' => 'month', 'أسبوع' => 'week', 'يوم' => 'day'];

function inv_all() { $a = sigma_json('invoices.json'); uasort($a, fn($x, $y) => strcmp($y['month'] . $y['at'], $x['month'] . $x['at'])); return $a; }
function inv_put($all) { sigma_json_put('invoices.json', $all); }
function inv_of_contract($cid, $all = null) { return array_filter($all ?? inv_all(), fn($i) => $i['cid'] === $cid && $i['state'] !== 'void'); }
function inv_month_ok($m) { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$m) ? (string)$m : ''; }
// an invoice period is a month (YYYY-MM), or a week given by its first day (YYYY-MM-DD) for contracts with an asphalt crew,
// which is paid at least every week (Ahmed, Dec 16 2026)
function inv_week_ok($d) { $d = (string)$d; return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : ''; }
function inv_is_week($p) { return strlen((string)$p) === 10; }
function inv_first_day($p) { return inv_is_week($p) ? $p : $p . '-01'; }
function inv_last_day($p) { return inv_is_week($p) ? date('Y-m-d', strtotime($p . ' +6 days')) : date('Y-m-t', strtotime($p . '-01')); }
function inv_plabel($p) { return inv_is_week($p) ? 'أسبوع ' . $p . ' إلى ' . inv_last_day($p) : 'شهر ' . $p; }
// a contract with an asphalt crew is billed by the week
function inv_weekly($c) { return (bool)qs_crew_lines($c['q'] ?? []); }
// 72 hours after the end of the calendar month, or of the week
function inv_due($m) { return date('Y-m-d', strtotime(inv_last_day($m) . ' +3 days')); }
function inv_paid_sum($inv) { return round(array_sum(array_column($inv['pays'] ?? [], 'amount')) - array_sum(array_column($inv['refunds'] ?? [], 'amount')), 2); }
function inv_is_late($inv, $today = null) { return in_array($inv['state'], ['issued', 'part'], true) && ($today ?? date('Y-m-d')) > $inv['due']; }
function inv_late_days($inv, $today = null) { return inv_is_late($inv, $today) ? (int)round((strtotime($today ?? date('Y-m-d')) - strtotime($inv['due'])) / 86400) : 0; }

// rental window of a contract: first delivery record (or the agreed delivery date) to the last return once every machine is back
function inv_window($c) {
  $outs = []; $ins = [];
  foreach (ho_list($c) as $h) { if ($h['dir'] === 'out') $outs[] = $h['date']; else $ins[] = $h['date']; }
  $from = $outs ? min($outs) : ($c['delivery'] ?? '');
  $to = $ins && ho_all_back($c) ? max($ins) : '';
  return [$from, $to, (bool)$outs];
}
// model of a quote line, from the equipment name inside its label
function inv_line_model($label) { foreach (SIGMA_EQ as $k => $nm) if ($nm !== '' && mb_strpos((string)$label, $nm) !== false) return $k; return ''; }

// draft lines for a contract and a month
// Rental rules agreed with Ahmed on 20 Dec 2026 (pricing proposal, «مع اليات التاجير الي اتكلمنا فيها»), for contracts made from INV_RULES_FROM on;
// older contracts keep the way they were billed when they were signed:
// a month is 26 working days (a short month = monthly × days ÷ 26); in daily rent every day of the rental counts as a full day; hours above the
// standard day (10) are overtime at daily ÷ 10 or monthly ÷ 260 an hour; a Friday worked in monthly rent is an extra day at monthly ÷ 26;
// stoppage counts as working unless Sigma caused it (breakdown hours on the timesheet), which comes off at the same hourly rate;
// the driver's extra half (overtime and Friday) is paid by the renter to the driver directly and is not on the invoice.
const INV_RULES_FROM = '2026-12-20';
function inv_rules_on($c) { return substr((string)($c['at'] ?? ''), 0, 10) >= INV_RULES_FROM; }
function inv_build($c, $m, $tsAll = null, $eqAll = null) {
  $m1 = inv_first_day($m); $m2 = inv_last_day($m); $wk = inv_is_week($m); $dim = $wk ? 7 : (int)date('t', strtotime($m1));
  [$from, $to, $delivered] = inv_window($c);
  $s = max($m1, $from ?: '9999-12-31'); $e = min($m2, $to ?: $m2);
  $days = $from && $s <= $e ? (int)round((strtotime($e) - strtotime($s)) / 86400) + 1 : 0;
  // timesheet of this contract in the month: machine-days and hours per fleet model
  $eqAll = $eqAll ?? fl_eq(); $md = []; $tsum = []; $hd = []; $dn = []; $fr = []; $rules = inv_rules_on($c); $std = function_exists('ts_std') ? ts_std() : 10; $X = [];
  foreach ($tsAll ?? ts_all() as $r) {
    if ($r['date'] < $m1 || $r['date'] > $m2 || ($r['qid'] ?? '') !== $c['qid']) continue;
    $model = $eqAll[$r['eq']]['model'] ?? ''; $md[$model][$r['eq'] . '|' . $r['date']] = 1; $md['*'][$r['eq'] . '|' . $r['date']] = 1;
    if (!empty($r['att'])) foreach ($r['att'] as $ak => $v) if ($v > 0) $md['att:' . $ak][$r['eq'] . '|' . $r['date']] = 1;
    foreach (array_merge([$model, '*'], !empty($r['att']) ? array_map(fn($ak) => 'att:' . $ak, array_keys(array_filter($r['att'], fn($v) => $v > 0))) : []) as $mk) {
      $hd[$mk][$r['eq'] . '|' . $r['date']] = ($hd[$mk][$r['eq'] . '|' . $r['date']] ?? 0) + (float)$r['hrs']; $dn[$mk] = ($dn[$mk] ?? 0) + (float)($r['down'] ?? 0);
      if (date('N', strtotime($r['date'])) == 5) $fr[$mk][$r['eq'] . '|' . $r['date']] = 1; }
    $t = &$tsum[$r['eq']]; $t = $t ?? ['code' => $eqAll[$r['eq']]['code'] ?? '', 'days' => [], 'hrs' => 0, 'n' => 0, 'ok' => 0];
    $t['days'][$r['date']] = 1; $t['hrs'] += $r['hrs']; $t['n']++; if (!empty($r['approved'])) $t['ok']++; unset($t);
  }
  $first = !inv_of_contract($c['id']) || !array_filter(inv_of_contract($c['id']), fn($i) => $i['month'] < $m);
  $L = []; $qsub = 0;
  foreach ($c['q']['items'] ?? [] as $it) {
    if (($it['who'] ?? 'sigma') !== 'sigma') continue; $qsub += qs_line($it);
    if ((float)$it['price'] <= 0) continue;
    $u = INV_UNIT[$it['unit'] ?? ''] ?? 'once'; $qty = max(1, (float)$it['qty']); $units = 0; $basis = '';
    if ($u === 'once') { $units = $first ? (float)$it['units'] : 0; $basis = $first ? 'بند يُحسب مرة واحدة في أول فاتورة' : 'حُسب في فاتورة سابقة'; }
    elseif (!$days) { $basis = $delivered ? 'لا أيام إيجار في هذه الفترة' : 'لم يُسجل محضر تسليم بعد'; }
    elseif ($u === 'month' && $wk) { $units = round($days / 30, 4); $basis = "تقديري: $days يوم ÷ 30"; }
    elseif ($u === 'month' && $rules) { $units = $days >= $dim || $days >= 26 ? 1 : round($days / 26, 4); $basis = $units >= 1 ? 'شهر كامل' : "$days يوم ÷ 26 يوم عمل"; }
    elseif ($u === 'month') { $units = $days >= $dim ? 1 : round($days / $dim, 4); $basis = $days >= $dim ? 'شهر كامل' : "تقديري: $days يوم من $dim"; }
    elseif ($u === 'day' && $rules && in_array($it['k'] ?? '', ['rent', 'op', 'att'], true)) { $units = $days; $basis = "$days يوم إيجار، وكل يوم في مدة الإيجار يُحسب يوماً كاملاً"; }
    elseif ($u === 'week') { $units = round($days / 7, 4); $basis = "$days يوم ÷ 7"; }
    else {
      $k = ($it['k'] ?? '') === 'att' ? 'att:' . (str_contains($it['label'], SIGMA_ATT['bucket']) ? 'bucket' : 'breaker') : (inv_line_model($it['label']) ?: '*');
      if (in_array($it['k'] ?? '', ['housing', 'food'], true)) { $units = $days; $basis = "$days يوم إيجار"; }
      elseif (!empty($md[$k])) { $units = round(count($md[$k]) / $qty, 4); $basis = count($md[$k]) . ' يوم عمل من التايم شيت'; }
      else { $units = $days; $basis = "لا يوجد تايم شيت؛ $days يوم إيجار"; }
    }
    $L[] = ['label' => $it['label'], 'qty' => $qty, 'units' => $units, 'unit' => $it['unit'] ?? '', 'price' => (float)$it['price'], 'k' => $it['k'] ?? '', 'basis' => $basis, 'u' => $u];
    // overtime, Sigma's stoppage and Fridays, from the timesheet of this machine model (rental rules above)
    if ($rules && $days && in_array($u, ['month', 'day'], true) && in_array($it['k'] ?? '', ['rent', 'op', 'att'], true)) {
      $mk = ($it['k'] ?? '') === 'att' ? 'att:' . (str_contains($it['label'], SIGMA_ATT['bucket']) ? 'bucket' : 'breaker') : (inv_line_model($it['label']) ?: '*');
      $hr = (float)$it['price'] / ($u === 'month' ? 260 : 10); $hl = $u === 'month' ? 'الشهري ÷ 260' : 'اليومي ÷ 10';
      $ot = round(ts_ot(array_values($hd[$mk] ?? []), $std) / $qty, 2); $dw = round(($dn[$mk] ?? 0) / $qty, 2); $fd = $u === 'month' ? round(count($fr[$mk] ?? []) / $qty, 4) : 0;
      if ($ot > 0) $X[] = ['label' => 'ساعات إضافية · ' . $it['label'], 'qty' => $qty, 'units' => $ot, 'unit' => 'ساعة', 'price' => round($hr, 4), 'k' => 'ot', 'basis' => "فوق $std ساعة في اليوم من التايم شيت، والساعة = $hl" . (($it['k'] ?? '') === 'rent' ? '. نصف ساعة السائق الإضافية على المستأجر للسائق مباشرة خارج الفاتورة' : ''), 'u' => 'hour'];
      if ($fd > 0) $X[] = ['label' => 'أيام جمعة · ' . $it['label'], 'qty' => $qty, 'units' => $fd, 'unit' => 'يوم', 'price' => round((float)$it['price'] / 26, 4), 'k' => 'fri', 'basis' => 'يوم الجمعة يوم كامل = الشهري ÷ 26' . (($it['k'] ?? '') === 'rent' ? '. نصف يومية السائق على المستأجر للسائق مباشرة خارج الفاتورة' : ''), 'u' => 'day'];
      if ($dw > 0) $X[] = ['label' => 'خصم توقف بسبب سجما · ' . $it['label'], 'qty' => $qty, 'units' => $dw, 'unit' => 'ساعة', 'price' => -round($hr, 4), 'k' => 'down', 'basis' => 'ساعات عطل المعدة من التايم شيت، والساعة = ' . $hl . '. أي توقف آخر يُحسب تشغيلاً', 'u' => 'hour'];
    }
  }
  $L = array_merge($L, $X);
  return ['lines' => $L, 'days' => $days, 'from' => $s, 'to' => $e, 'win' => [$from, $to], 'qsub' => round($qsub, 2), 'ts' => array_values(array_map(fn($t) => ['code' => $t['code'], 'days' => count($t['days']), 'hrs' => round($t['hrs'], 2), 'n' => $t['n'], 'ok' => $t['ok']], $tsum))];
}
// totals: the contract discount is shared in proportion to what this invoice bills
function inv_totals($inv, $q) {
  $sub = 0; foreach ($inv['lines'] as $l) $sub += round($l['qty'] * $l['units'] * $l['price'], 2);
  $qsub = (float)($inv['qsub'] ?? 0); $disc = $qsub > 0 ? round(min((float)($q['discount'] ?? 0), $qsub) * $sub / $qsub, 2) : 0;
  // a line marked novat carries no VAT, and the main admin can set the invoice's VAT rate by hand (Ahmed, 20 Dec 2026: «جزء ... ضريبه او غير ضريبه»)
  $tsub = 0; foreach ($inv['lines'] as $l) if (empty($l['novat'])) $tsub += round($l['qty'] * $l['units'] * $l['price'], 2);
  $pct = isset($inv['vat_pct']) ? (float)$inv['vat_pct'] : (float)($q['vat'] ?? 0);
  $net = round($sub - $disc, 2); $vbase = $sub > 0 ? round($net * $tsub / $sub, 2) : 0; $vat = round($vbase * $pct / 100, 2);
  return ['sub' => round($sub, 2), 'disc' => $disc, 'net' => $net, 'vat_pct' => $pct, 'vat' => $vat, 'total' => round($net + $vat, 2)] + ($tsub < $sub - 0.004 ? ['novat' => round($net - $vbase, 2)] : []);
}
// rental part of an invoice net (equipment, operator, attachment lines), for the commission
function inv_comm_base($inv) {
  $b = 0; foreach ($inv['lines'] as $l) if (in_array($l['k'], ['rent', 'op', 'att'], true)) $b += $l['qty'] * $l['units'] * $l['price'];
  $sub = (float)($inv['T']['sub'] ?? 0); if ($sub > 0 && $inv['T']['disc'] > 0) $b -= $b / $sub * $inv['T']['disc'];
  return round(max(0, $b), 2);
}
function inv_next_no() {
  $all = array_values(sigma_json('invoices.json')); foreach (sigma_json('deleted.json') as $d) foreach ($d['invoices'] ?? [] as $i) if ($i) $all[] = $i; // deleted numbers are not reused
  $n = 0; foreach ($all as $i) if (preg_match('/^INV-' . date('Y') . '-(\d+)$/', $i['no'] ?? '', $mm)) $n = max($n, (int)$mm[1]);
  return 'INV-' . date('Y') . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
}
// after a payment: every machine back and every invoice of the request paid moves it to «تم التحصيل»
function inv_close_check($c, $by) {
  $mine = array_filter(sigma_json('invoices.json'), fn($i) => $i['qid'] === $c['qid'] && $i['state'] !== 'void');
  if ($mine && !array_filter($mine, fn($i) => $i['state'] !== 'paid') && ho_all_back($c) && sigma_status_of($c['qid']) === 'تم التسليم') sigma_status_set($c['qid'], 'تم التحصيل', null, $by, 'سُددت كل الفواتير ورجعت كل المعدات');
}
